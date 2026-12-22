<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\QuizManualScore;
use App\Models\Submission;
use App\Support\ClassRecord;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** The class record: scores by term and component in one sheet, typed in directly and saved as you go. */
class ClassRecordController extends Controller
{
    public function index(Request $request, Course $course)
    {
        $this->authorize('manage-course', $course);
        $course->loadMissing(['instructor', 'term']);

        return view('class-record.index', ClassRecord::build($course) + ['course' => $course]);
    }

    /** Save one score. An empty value clears it. Returns the refreshed row and class figures. */
    public function score(Request $request, Course $course)
    {
        $this->authorize('manage-course', $course);
        abort_if((bool) $course->grades_locked_at, 403, 'Grades for this course are locked.');
        $data = $request->validate(['assignment_id' => ['required_without:quiz_id', 'nullable', 'integer'], 'quiz_id' => ['required_without:assignment_id', 'nullable', 'integer'], 'user_id' => ['required', 'integer'], 'score' => ['nullable', 'numeric', 'min:0']]);
        abort_unless($course->enrollments()->where('user_id', $data['user_id'])->exists(), 404);
        if (! empty($data['quiz_id'])) {
            return $this->quizScore($request, $course, $data);
        }
        $assignment = Assignment::where('course_id', $course->id)->where(fn ($q) => $q->where('published', true)->orWhere('record_only', true))->findOrFail($data['assignment_id']);
        if (($data['score'] ?? null) !== null && (float) $data['score'] > (float) $assignment->points) {
            return response()->json(['ok' => false, 'message' => 'The highest possible score is '.ClassRecord::number((float) $assignment->points).'.'], 422);
        }

        $score = ($data['score'] ?? null) === null ? null : round((float) $data['score'], 2);
        $submission = Submission::where('assignment_id', $assignment->id)->where('user_id', $data['user_id'])->first();
        $old = $submission?->score;
        if ($score === null) {
            if ($submission) {
                $hasWork = $submission->submitted_at || $submission->body || $submission->link || $submission->file_path;
                $hasWork ? $submission->update(['score' => null, 'graded_at' => null, 'graded_by' => null]) : $submission->delete();
            }
        } else {
            // A score typed here is a graded result; a student who never submitted gets a record with the score only
            $submission ??= new Submission(['assignment_id' => $assignment->id, 'user_id' => $data['user_id']]);
            $submission->fill(['score' => $score, 'graded_at' => now(), 'graded_by' => $request->user()->id])->save();
        }
        if ($old !== $score) {
            AuditLog::record('grade.changed', $submission ?? $assignment, ['student_id' => (int) $data['user_id'], 'assignment' => $assignment->title, 'old' => $old, 'new' => $score, 'via' => 'class record']);
        }

        return response()->json(ClassRecord::payload($course, (int) $data['user_id']) + ['value' => ClassRecord::number($score)]);
    }

    /** A score typed by hand for an online quiz; it replaces the best attempt. Clearing it goes back to the attempt. */
    private function quizScore(Request $request, Course $course, array $data)
    {
        $quiz = $course->quizzes()->where('published', true)->with('questions')->findOrFail($data['quiz_id']);
        $max = (float) $quiz->questions->sum('points');
        if (($data['score'] ?? null) !== null && (float) $data['score'] > $max) {
            return response()->json(['ok' => false, 'message' => 'The highest possible score is '.ClassRecord::number($max).'.'], 422);
        }
        $old = QuizManualScore::where('quiz_id', $quiz->id)->where('user_id', $data['user_id'])->first();
        $score = ($data['score'] ?? null) === null ? null : round((float) $data['score'], 2);
        if ($score === null) {
            $old?->delete();
        } else {
            QuizManualScore::updateOrCreate(['quiz_id' => $quiz->id, 'user_id' => $data['user_id']], ['score' => $score, 'entered_by' => $request->user()->id]);
        }
        if (($old ? (float) $old->score : null) !== $score) {
            AuditLog::record('grade.changed', $quiz, ['student_id' => (int) $data['user_id'], 'quiz' => $quiz->title, 'old' => $old?->score, 'new' => $score, 'via' => 'class record']);
        }
        $payload = ClassRecord::payload($course, (int) $data['user_id']);

        return response()->json($payload + ['value' => $payload['v']['i.q'.$quiz->id] ?? '']);
    }

    /** Add a column (quiz, activity, project, exam) that exists only in the class record. */
    public function addColumn(Request $request, Course $course)
    {
        $this->authorize('manage-course', $course);
        abort_if((bool) $course->grades_locked_at, 403, 'Grades for this course are locked.');
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'category' => ['required', Rule::in(array_keys(Assignment::CATEGORIES))],
            'term' => [Rule::requiredIf($course->usesTerms()), 'nullable', Rule::in(array_keys(Course::TERMS))],
            'points' => ['required', 'numeric', 'min:1', 'max:1000'],
        ]);
        $a = $course->assignments()->create([
            'title' => trim($data['title']), 'category' => $data['category'], 'term' => $course->usesTerms() ? $data['term'] : null,
            'points' => (int) round($data['points']), 'published' => false, 'record_only' => true, 'allow_late' => true, 'late_penalty_percent' => 0,
        ]);
        AuditLog::record('classrecord.column_added', $a, ['title' => $a->title, 'category' => $a->category]);

        return response()->json(['ok' => true, 'id' => $a->id]);
    }

    /** Remove a column that was added in the class record (its typed scores go with it). Real assignments and quizzes are never removed here. */
    public function removeColumn(Request $request, Course $course, Assignment $assignment)
    {
        $this->authorize('manage-course', $course);
        abort_if((bool) $course->grades_locked_at, 403, 'Grades for this course are locked.');
        abort_unless($assignment->course_id === $course->id && $assignment->record_only, 404);
        AuditLog::record('classrecord.column_removed', $assignment, ['title' => $assignment->title]);
        $assignment->delete();

        return response()->json(['ok' => true]);
    }

    public function export(Request $request, Course $course)
    {
        $this->authorize('manage-course', $course);
        AuditLog::record('classrecord.exported', $course);

        return response(ClassRecord::toXlsx($course), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.Str::slug($course->code.' '.$course->setting('class_block').' class record').'.xlsx"',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
