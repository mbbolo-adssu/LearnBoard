<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Submission;
use App\Support\Notify;
use App\Support\Attachments;
use App\Support\Uploads;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** #41 assignments, #42 submissions, #43 late rules, #52 feedback. */
class AssignmentController extends Controller
{
    public function index(Request $request, Course $course)
    {
        $this->authorize('view-course', $course);
        $manage = $request->user()->can('manage-course', $course);
        $assignments = $course->assignments()->when(! $manage, fn ($q) => $q->where('published', true))
            ->withCount(['submissions as submitted_count' => fn ($q) => $q->whereNotNull('submitted_at'), 'submissions as graded_count' => fn ($q) => $q->whereNotNull('graded_at')])
            ->orderByRaw('due_at is null, due_at')->get();
        $mine = Submission::where('user_id', $request->user()->id)->whereIn('assignment_id', $assignments->pluck('id'))->get()->keyBy('assignment_id');

        return view('assignments.index', compact('course', 'assignments', 'manage', 'mine'));
    }

    public function create(Course $course)
    {
        $this->authorize('manage-course', $course);

        return view('assignments.form', ['library' => Attachments::library($course), 'course' => $course, 'assignment' => new Assignment(['points' => 100, 'allow_late' => true, 'published' => true, 'category' => 'assignment'])]);
    }

    public function store(Request $request, Course $course)
    {
        $this->authorize('manage-course', $course);
        $assignment = $course->assignments()->create($this->validated($request));
        Attachments::sync($assignment, $request, $course, 'assignments/'.$course->id);
        if ($assignment->published) {
            Notify::send($course->students()->get(), 'New assignment: '.$assignment->title, $course->code.($assignment->due_at ? ' · due '.$assignment->due_at->format('M j, g:i A') : ''), route('assignments.show', [$course, $assignment]), 'due');
        }

        return redirect()->route('assignments.show', [$course, $assignment])->with('status', 'Assignment saved.');
    }

    public function show(Request $request, Course $course, Assignment $assignment)
    {
        $this->authorize('view-course', $course);
        abort_unless($assignment->course_id === $course->id, 404);
        $user = $request->user();
        $manage = $user->can('manage-course', $course);
        abort_if(! $manage && ! $assignment->published, 404);

        $data = compact('course', 'assignment', 'manage');
        if ($manage) {
            $subs = $assignment->submissions()->get()->keyBy('user_id');
            $data['roster'] = $course->students()->get()->map(fn ($s) => ['student' => $s, 'submission' => $subs->get($s->id)]);
            $data['selected'] = $request->query('submission') ? $assignment->submissions()->with('user')->find($request->query('submission')) : null;
        } else {
            $data['submission'] = $assignment->submissionFor($user);
        }

        return view('assignments.show', $data);
    }

    public function edit(Course $course, Assignment $assignment)
    {
        $this->authorize('manage-course', $course);
        abort_unless($assignment->course_id === $course->id, 404);

        return view('assignments.form', compact('course', 'assignment') + ['library' => Attachments::library($course)]);
    }

    public function update(Request $request, Course $course, Assignment $assignment)
    {
        $this->authorize('manage-course', $course);
        abort_unless($assignment->course_id === $course->id, 404);
        $assignment->update($this->validated($request, $assignment->due_at));
        Attachments::sync($assignment, $request, $course, 'assignments/'.$course->id);

        return redirect()->route('assignments.show', [$course, $assignment])->with('status', 'Assignment saved.');
    }

    public function destroy(Course $course, Assignment $assignment)
    {
        $this->authorize('manage-course', $course);
        abort_unless($assignment->course_id === $course->id, 404);
        $assignment->delete();
        AuditLog::record('assignment.deleted', $assignment);

        return redirect()->route('assignments.index', $course)->with('status', 'Assignment moved to the trash.');
    }

    public function submit(Request $request, Course $course, Assignment $assignment)
    {
        $user = $request->user();
        abort_unless($course->hasStudent($user) && $assignment->course_id === $course->id && $assignment->published, 403);
        if ($course->grades_locked_at) {
            return back()->withErrors(['body' => 'Grades for this course are final. Submissions are closed.']);
        }
        if ($assignment->isPastDue() && ! $assignment->allow_late) {
            return back()->withErrors(['body' => 'The due date has passed and late work is not accepted.']);
        }
        $existing = $assignment->submissionFor($user);
        if ($existing?->graded_at) {
            return back()->withErrors(['body' => 'This work is already graded. Ask your instructor to reopen it.']);
        }
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:100000'],
            'link' => ['nullable', 'url:https,http', 'max:2000'],
            'file' => Uploads::rule(),
            'offline_saved_at' => ['nullable', 'date', 'before_or_equal:'.now()->addMinutes(5)->toIso8601String(), 'after:'.now()->subDays(30)->toIso8601String()],
        ], ['offline_saved_at.date' => 'The time this was saved on your device looks wrong. Check the date on your phone and submit again.', 'offline_saved_at.before_or_equal' => 'The time this was saved on your device looks wrong. Check the date on your phone and submit again.', 'offline_saved_at.after' => 'The time this was saved on your device looks wrong. Check the date on your phone and submit again.']);
        $data['offline_saved_at'] = isset($data['offline_saved_at']) ? \Illuminate\Support\Carbon::parse($data['offline_saved_at'])->setTimezone(config('app.timezone')) : null;
        if (! $request->filled('body') && ! $request->filled('link') && ! $request->hasFile('file') && ! $existing?->file_path) {
            return back()->withErrors(['body' => 'Add text, a link or a file before you submit.']);
        }
        if ($request->hasFile('file')) {
            [$data['file_path'], $data['file_name']] = Uploads::store($request->file('file'), 'submissions/'.$assignment->id);
        }
        unset($data['file']);
        $submission = Submission::updateOrCreate(
            ['assignment_id' => $assignment->id, 'user_id' => $user->id],
            $data + ['submitted_at' => now(), 'is_late' => $assignment->isPastDue()]
        );
        if ($course->instructor) {
            Notify::send($course->instructor, $user->name.' submitted '.$assignment->title, $course->code, route('assignments.show', [$course, $assignment, 'submission' => $submission->id]), 'due');
        }

        return back()->with('status', 'Submitted. You can update it until it is graded.');
    }

    /** #114 humans post grades: AI suggestions never reach here without an instructor submitting this form. */
    public function grade(Request $request, Course $course, Assignment $assignment, Submission $submission)
    {
        $this->authorize('manage-course', $course);
        abort_unless($submission->assignment_id === $assignment->id && $assignment->course_id === $course->id, 404);
        if ($course->grades_locked_at) {
            return back()->withErrors(['score' => 'Grades for this course are locked.']);
        }
        $data = $request->validate([
            'score' => ['nullable', 'numeric', 'min:0', 'max:'.$assignment->points],
            'feedback' => ['nullable', 'string', 'max:20000'],
            'reopen' => ['nullable', 'boolean'],
        ]);
        $old = $submission->score;
        if ($request->boolean('reopen')) {
            $submission->update(['graded_at' => null, 'graded_by' => null]);
            AuditLog::record('grade.reopened', $submission);

            return back()->with('status', 'Submission reopened for the student.');
        }
        $submission->update([
            'score' => $data['score'] ?? null,
            'feedback' => $data['feedback'] ?? null,
            'graded_at' => ($data['score'] ?? null) !== null ? now() : null,
            'graded_by' => $request->user()->id,
        ]);
        AuditLog::record('grade.changed', $submission, ['student_id' => $submission->user_id, 'assignment' => $assignment->title, 'old' => $old, 'new' => $submission->score]);
        if ($submission->graded_at) {
            Notify::send($submission->user, 'Graded: '.$assignment->title, 'You scored '.rtrim(rtrim(number_format($submission->score, 2), '0'), '.').' / '.$assignment->points.'.', route('assignments.show', [$course, $assignment]), 'grade');
        }

        return back()->with('status', 'Grade saved.');
    }

    private function validated(Request $request, ?\Carbon\Carbon $currentDue = null): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'instructions' => ['nullable', 'string', 'max:100000'],
            'category' => ['required', Rule::in(array_keys(Assignment::CATEGORIES))],
            'term' => ['nullable', Rule::in(array_keys(\App\Models\Course::TERMS))],
            'due_at' => ['nullable', 'date', \App\Support\Deadline::rule($currentDue)],
            'points' => ['required', 'integer', 'min:1', 'max:1000'],
            'late_penalty_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
        ] + Attachments::rules());
        $data['allow_late'] = $request->boolean('allow_late');
        $data['published'] = $request->boolean('published');
        $data['late_penalty_percent'] = (int) ($data['late_penalty_percent'] ?? 0);
        $data = \Illuminate\Support\Arr::except($data, Attachments::FIELDS);

        return $data;
    }
}
