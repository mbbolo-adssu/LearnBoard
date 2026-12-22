<?php

namespace App\Support;

use App\Models\Assignment;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Board;
use App\Models\BoardColumn;
use App\Models\BoardItemValue;
use App\Models\Course;
use App\Models\LessonCompletion;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Support\Collection;

/** Signals shared by dashboards and reports: at-risk students (#80), attendance, missing work, board health. */
class Insights
{
    /**
     * Every student in the course with grade, progress, absences and the reasons they may need help.
     *
     * @return Collection<int, array{student: User, percent: ?float, progress: int, absences: int, missing: int, risk: array, last: mixed}>
     */
    public static function courseStudents(Course $course): Collection
    {
        $book = Grades::forCourse($course);
        $lessonIds = $course->lessons()->pluck('id');
        $sessionIds = AttendanceSession::where('course_id', $course->id)->pluck('id');
        $absences = AttendanceRecord::whereIn('attendance_session_id', $sessionIds)->where('status', 'absent')->selectRaw('user_id, count(*) n')->groupBy('user_id')->pluck('n', 'user_id');
        $completions = LessonCompletion::whereIn('lesson_id', $lessonIds)->selectRaw('user_id, count(*) n')->groupBy('user_id')->pluck('n', 'user_id');
        $lastSubmit = Submission::whereHas('assignment', fn ($q) => $q->where('course_id', $course->id))->selectRaw('user_id, max(submitted_at) last')->groupBy('user_id')->pluck('last', 'user_id');
        $pastDue = Assignment::where('course_id', $course->id)->where('published', true)->where('due_at', '<', now())->pluck('id');
        $submittedPastDue = Submission::whereIn('assignment_id', $pastDue)->whereNotNull('submitted_at')->selectRaw('user_id, count(*) n')->groupBy('user_id')->pluck('n', 'user_id');

        return $book['rows']->map(function ($r) use ($lessonIds, $completions, $absences, $lastSubmit, $pastDue, $submittedPastDue) {
            $id = $r['student']->id;
            $progress = $lessonIds->count() ? (int) round(($completions[$id] ?? 0) / $lessonIds->count() * 100) : 0;
            $missing = max(0, $pastDue->count() - ($submittedPastDue[$id] ?? 0));
            $reasons = array_values(array_filter([
                $r['percent'] !== null && ! Grades::passes($r['percent']) ? 'grade below passing ('.$r['percent'].'%)' : null,
                $missing >= 2 ? $missing.' missing assignments' : null,
                $lessonIds->count() >= 3 && $progress < 25 ? 'low lesson progress' : null,
                ($absences[$id] ?? 0) >= 3 ? ($absences[$id]).' absences' : null,
                ! isset($lastSubmit[$id]) || now()->diffInDays($lastSubmit[$id]) > 14 ? 'no submissions in 14 days' : null,
            ]));

            return $r + ['progress' => $progress, 'absences' => $absences[$id] ?? 0, 'missing' => $missing, 'risk' => $reasons, 'last' => $lastSubmit[$id] ?? null];
        });
    }

    /** Share of sessions attended (present, late or excused), or null when no attendance was taken. */
    public static function attendanceRate(Course $course, User $student): ?int
    {
        $records = AttendanceRecord::whereIn('attendance_session_id', AttendanceSession::where('course_id', $course->id)->pluck('id'))
            ->where('user_id', $student->id)->pluck('status');

        return $records->isEmpty() ? null : (int) round($records->filter(fn ($s) => $s !== 'absent')->count() / $records->count() * 100);
    }

    /** Published assignments in these courses that are past due and the student has not submitted. */
    public static function missingWork(User $student, Collection $courseIds): Collection
    {
        $submitted = Submission::where('user_id', $student->id)->whereNotNull('submitted_at')->pluck('assignment_id');

        return Assignment::whereIn('course_id', $courseIds)->where('published', true)->where('due_at', '<', now())
            ->whereNotIn('id', $submitted)->with('course:id,code')->orderByDesc('due_at')->get();
    }

    /**
     * Status counts per board, for the stacked bars on dashboards.
     *
     * @return Collection<int, array{board: Board, total: int, segments: array<int, array{label: string, n: int, color: string}>, stuck: int}>
     */
    public static function boardHealth(Collection $boards): Collection
    {
        $statusColumns = BoardColumn::whereIn('board_id', $boards->pluck('id'))->where('type', 'status')->get()->keyBy('board_id');
        $counts = BoardItemValue::whereIn('board_column_id', $statusColumns->pluck('id'))->whereHas('item')->whereNotNull('value')
            ->selectRaw('board_column_id, value, count(*) n')->groupBy('board_column_id', 'value')->get()->groupBy('board_column_id');
        $order = collect(BoardColumn::DEFAULT_LABELS)->pluck('label')->flip();

        return $boards->map(function (Board $board) use ($statusColumns, $counts, $order) {
            $col = $statusColumns->get($board->id);
            $rows = $col ? ($counts->get($col->id) ?? collect()) : collect();
            $segments = $rows->sortBy(fn ($r) => $order[$r->value] ?? 99)->map(fn ($r) => ['label' => $r->value, 'n' => (int) $r->n, 'color' => $col->colorFor($r->value)])->values()->all();

            return ['board' => $board, 'total' => array_sum(array_column($segments, 'n')), 'segments' => $segments, 'stuck' => (int) ($rows->firstWhere('value', 'Stuck')->n ?? 0)];
        })->filter(fn ($h) => $h['total'] > 0)->values();
    }
}
