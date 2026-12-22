<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Board;
use App\Models\Course;
use App\Models\CourseEvaluation;
use App\Models\Program;
use App\Models\Term;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CourseController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $status = $request->query('status', 'active');
        $courses = $user->visibleCourses()
            ->when(in_array($status, ['active', 'archived'], true), fn ($q) => $q->where('status', $status))
            ->when($request->query('term'), fn ($q, $t) => $q->where('term_id', $t))
            ->when($request->query('q'), fn ($q, $s) => $q->where(fn ($w) => $w->where('title', 'like', '%'.addcslashes($s, '%_\\').'%')->orWhere('code', 'like', '%'.addcslashes($s, '%_\\').'%')))
            ->with('instructor:id,name', 'term:id,name', 'program:id,code')->withCount(['enrollments' => fn ($q) => $q->where('status', 'active')])
            ->orderBy('code')->paginate(24)->withQueryString();

        return view('courses.index', ['courses' => $courses, 'terms' => Term::orderByDesc('starts_on')->get(), 'status' => $status]);
    }

    public function create(Request $request)
    {
        abort_unless($request->user()->isStaff(), 403);

        return view('courses.form', $this->formData(new Course(['term_id' => Term::current()?->id])));
    }

    public function store(Request $request)
    {
        abort_unless($request->user()->isStaff(), 403);
        $data = $this->validated($request);
        if (! $request->user()->isAdmin()) {
            $data['instructor_id'] = $request->user()->id;
        }
        $course = DB::transaction(function () use ($data, $request) {
            $course = Course::create($data);
            $this->createCourseBoard($course, $request->user());

            return $course;
        });
        AuditLog::record('course.created', $course);

        return redirect()->route('courses.show', $course)->with('status', 'Course created. Add your first module.');
    }

    public function show(Request $request, Course $course)
    {
        $this->authorize('view-course', $course);
        $user = $request->user();
        $course->load(['modules.lessons' => fn ($q) => $q->withCount('attachments'), 'instructor:id,name,email', 'term', 'program']);
        $completed = $user->isStudent()
            ? \App\Models\LessonCompletion::where('user_id', $user->id)->whereIn('lesson_id', $course->modules->flatMap->lessons->pluck('id'))->pluck('lesson_id')->flip()
            : collect();
        $canEvaluate = $user->isStudent() && $course->hasStudent($user) && ! CourseEvaluation::where('course_id', $course->id)->where('respondent_hash', CourseEvaluation::hashFor($user, $course))->exists();

        return view('courses.show', [
            'course' => $course,
            'manage' => $user->can('manage-course', $course),
            'completed' => $completed,
            'progress' => $user->isStudent() ? $course->progressFor($user) : null,
            'announcements' => $course->announcements()->reorder()->where(fn ($q) => $q->whereNull('publish_at')->orWhere('publish_at', '<=', now()))
                ->with('author:id,name')->orderByRaw('pinned_at is null')->orderByDesc('pinned_at')->orderByDesc('publish_at')->limit(5)->get(),
            'unreadAnnouncements' => \App\Models\Announcement::where('course_id', $course->id)->unreadBy($request->user())->pluck('id')->flip(),
            'live' => $course->liveSessions()->where('starts_at', '>=', now()->subDays(14))->get(),
            'canEvaluate' => $canEvaluate,
        ]);
    }

    public function edit(Course $course)
    {
        $this->authorize('manage-course', $course);

        return view('courses.form', $this->formData($course));
    }

    public function update(Request $request, Course $course)
    {
        $this->authorize('manage-course', $course);
        $data = $this->validated($request, $course);
        if (! $request->user()->isAdmin()) {
            unset($data['instructor_id']);
        }
        if ($request->boolean('new_code')) {
            $data['enrollment_code'] = Course::newEnrollmentCode();
        }
        $course->update($data);
        AuditLog::record('course.updated', $course);

        return redirect()->route('courses.show', $course)->with('status', 'Course saved.');
    }

    /** #38 reuse a course in a new term: content, assignments, quizzes and boards; no students or grades. */
    public function clone(Request $request, Course $course)
    {
        $this->authorize('manage-course', $course);
        $data = $request->validate(['term_id' => ['nullable', 'exists:terms,id']]);
        $copy = DB::transaction(function () use ($course, $data, $request) {
            $copy = $course->replicate(['enrollment_code', 'grades_locked_at', 'deleted_at']);
            $copy->fill(['term_id' => $data['term_id'] ?? $course->term_id, 'status' => 'active', 'title' => $course->title, 'enrollment_code' => Course::newEnrollmentCode()])->save();
            foreach ($course->modules()->with('lessons.attachments')->get() as $module) {
                $newModule = $copy->modules()->create($module->only('title', 'summary', 'position'));
                foreach ($module->lessons as $lesson) {
                    \App\Support\Attachments::copy($lesson, $newModule->lessons()->create($lesson->only('title', 'type', 'body', 'url', 'position')));
                }
            }
            foreach ($course->assignments()->with('attachments')->get() as $a) {
                \App\Support\Attachments::copy($a, $copy->assignments()->create($a->only('title', 'instructions', 'category', 'term', 'points', 'allow_late', 'late_penalty_percent') + ['published' => false]));
            }
            foreach ($course->quizzes()->with('questions', 'attachments')->get() as $q) {
                $newQuiz = $copy->quizzes()->create($q->only('title', 'description', 'category', 'term', 'time_limit_minutes', 'max_attempts', 'shuffle_questions') + ['published' => false]);
                \App\Support\Attachments::copy($q, $newQuiz);
                foreach ($q->questions as $question) {
                    $newQuiz->questions()->create($question->only('type', 'prompt', 'options', 'answer', 'points', 'position', 'ai_generated'));
                }
            }
            foreach ($course->boards()->where('is_template', false)->get() as $board) {
                $board->duplicate(['course_id' => $copy->id, 'owner_id' => $request->user()->id], withItems: true);
            }

            return $copy;
        });
        AuditLog::record('course.cloned', $copy, ['from' => $course->id]);

        return redirect()->route('courses.edit', $copy)->with('status', 'Course copied. Check the details, then publish its assignments and quizzes.');
    }

    public function archive(Course $course)
    {
        $this->authorize('manage-course', $course);
        $course->update(['status' => $course->status === 'archived' ? 'active' : 'archived']);
        AuditLog::record('course.'.$course->status, $course);

        return back()->with('status', $course->status === 'archived' ? 'Course archived.' : 'Course restored.');
    }

    public function destroy(Request $request, Course $course)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $course->delete();
        AuditLog::record('course.deleted', $course);

        return redirect()->route('courses.index')->with('status', 'Course moved to the trash. An administrator can restore it.');
    }

    /** #154 anonymous course evaluation: the stored hash cannot be traced back to the student. */
    public function evaluate(Request $request, Course $course)
    {
        abort_unless($course->hasStudent($request->user()), 403);
        $data = $request->validate([
            'course_rating' => ['required', 'integer', 'between:1,5'],
            'instructor_rating' => ['required', 'integer', 'between:1,5'],
            'comments' => ['nullable', 'string', 'max:3000'],
        ]);
        CourseEvaluation::firstOrCreate(
            ['course_id' => $course->id, 'respondent_hash' => CourseEvaluation::hashFor($request->user(), $course)],
            $data
        );

        return back()->with('status', 'Thanks. Your feedback is anonymous.');
    }

    private function validated(Request $request, ?Course $course = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:20000'],
            'program_id' => ['nullable', 'exists:programs,id'],
            'term_id' => ['nullable', 'exists:terms,id'],
            'instructor_id' => ['nullable', Rule::exists('users', 'id')->where('role', 'instructor')],
            'ai_enabled' => ['nullable', 'boolean'],
            'self_enroll' => ['nullable', 'boolean'],
        ]);
        $data['settings'] = array_merge($course?->settings ?? [], [
            'ai_enabled' => $request->boolean('ai_enabled'),
            'self_enroll' => $request->boolean('self_enroll'),
        ] + ($course ? [] : ['grading_profile' => 'non_lab', 'grading_mode' => 'term'])); // new courses start on the college's grading criteria
        unset($data['ai_enabled'], $data['self_enroll']);

        return $data;
    }

    private function formData(Course $course): array
    {
        return [
            'course' => $course,
            'programs' => Program::orderBy('code')->get(),
            'terms' => Term::orderByDesc('starts_on')->get(),
            'instructors' => User::where('role', 'instructor')->where('status', 'active')->orderBy('name')->get(),
        ];
    }

    /** Every course gets a planner board: it holds the instructor's to-dos shown on the course planner. */
    public function createCourseBoard(Course $course, User $user): Board
    {
        $board = Board::create(['kind' => 'course', 'name' => $course->code.' course plan', 'course_id' => $course->id, 'owner_id' => $course->instructor_id ?? $user->id, 'visibility' => 'course', 'description' => 'Weekly plan for '.$course->title]);
        $board->columns()->createMany([
            ['title' => 'Status', 'type' => 'status', 'position' => 1],
            ['title' => 'Owner', 'type' => 'person', 'position' => 2],
            ['title' => 'Due date', 'type' => 'date', 'position' => 3],
            ['title' => 'Notes', 'type' => 'text', 'position' => 4],
        ]);
        foreach (['Week 1', 'Week 2', 'Week 3'] as $i => $title) {
            $board->groups()->create(['title' => $title, 'position' => $i, 'color' => ['#0B5D1E', '#C8961A', '#3A8D4B'][$i]]);
        }

        return $board;
    }
}
