<?php

namespace App\Support;

use App\Models\Assignment;
use App\Models\BoardColumn;
use App\Models\BoardItem;
use App\Models\BoardItemValue;
use App\Models\Course;
use App\Models\LiveSession;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Due dates, exams, online classes and board dates for one user, used by the calendar page and the iCal feed (#68, #70).
 *
 * Each event: type (assignment | quiz | exam | live | board), title, course (code or board name), course_id, at, end,
 * all_day, url, uid, plus for the calendar page a status (done | graded | missing | late | null) and a short meta line:
 * a student's own state ("Submitted", "Score 18/20", "Missing") or, for the course's instructors, "12 to grade".
 */
class CalendarEvents
{
    public const TYPES = ['assignment' => 'Assignments', 'quiz' => 'Quizzes', 'exam' => 'Exams', 'live' => 'Online classes', 'board' => 'Board items'];

    public static function for(User $user, Carbon $from, Carbon $to): Collection
    {
        $courses = $user->visibleCourses()->where('status', 'active')->get();
        $courseIds = $courses->pluck('id');
        $managed = $courses->filter(fn (Course $c) => $c->isManagedBy($user))->pluck('id')->flip();
        $events = collect();

        $assignments = Assignment::whereIn('course_id', $courseIds)->where('published', true)->whereBetween('due_at', [$from, $to])->with('course:id,code')->get();
        $mine = Submission::whereIn('assignment_id', $assignments->pluck('id'))->where('user_id', $user->id)->whereNotNull('submitted_at')
            ->get(['assignment_id', 'graded_at', 'score', 'is_late'])->keyBy('assignment_id');
        $toGrade = Submission::whereIn('assignment_id', $assignments->filter(fn ($a) => isset($managed[$a->course_id]))->pluck('id'))
            ->whereNotNull('submitted_at')->whereNull('graded_at')->selectRaw('assignment_id, count(*) n')->groupBy('assignment_id')->pluck('n', 'assignment_id');
        foreach ($assignments as $a) {
            [$status, $meta] = isset($managed[$a->course_id])
                ? [null, ($n = (int) ($toGrade[$a->id] ?? 0)) ? $n.' to grade' : null]
                : self::studentState($mine[$a->id] ?? null, $a->due_at, (float) $a->points);
            $events->push(['type' => 'assignment', 'title' => $a->title, 'course' => $a->course->code, 'course_id' => $a->course_id, 'at' => $a->due_at, 'end' => null,
                'url' => route('assignments.show', [$a->course_id, $a->id]), 'uid' => 'a'.$a->id, 'status' => $status, 'meta' => $meta]);
        }

        $quizzes = Quiz::whereIn('course_id', $courseIds)->where('published', true)->whereBetween('due_at', [$from, $to])->with('course:id,code')->get();
        $attempts = QuizAttempt::whereIn('quiz_id', $quizzes->pluck('id'))->where('user_id', $user->id)->whereNotNull('submitted_at')
            ->orderByDesc('score')->get(['quiz_id', 'score', 'max_score'])->unique('quiz_id')->keyBy('quiz_id');
        foreach ($quizzes as $q) {
            $att = $attempts[$q->id] ?? null;
            [$status, $meta] = match (true) {
                isset($managed[$q->course_id]) => [null, null],
                (bool) $att => ['graded', 'Score '.Ui::score((float) $att->score).'/'.Ui::score((float) $att->max_score)],
                $q->due_at->isPast() => ['missing', 'Missed'],
                default => [null, null],
            };
            $events->push(['type' => $q->category === 'exam' ? 'exam' : 'quiz', 'title' => $q->title, 'course' => $q->course->code, 'course_id' => $q->course_id, 'at' => $q->due_at, 'end' => null,
                'url' => route('quizzes.show', [$q->course_id, $q->id]), 'uid' => 'q'.$q->id, 'status' => $status, 'meta' => $meta]);
        }

        foreach (LiveSession::whereIn('course_id', $courseIds)->whereBetween('starts_at', [$from, $to])->with('course:id,code')->get() as $l) {
            $events->push(['type' => 'live', 'title' => $l->title, 'course' => $l->course->code, 'course_id' => $l->course_id, 'at' => $l->starts_at, 'end' => $l->endsAt(),
                'url' => route('live.join', [$l->course_id, $l->id]), 'uid' => 'l'.$l->id, 'status' => null,
                'meta' => \App\Models\LiveSession::PROVIDERS[$l->provider] ?? null]);
        }

        // Board items assigned to this user that have a date
        $assigned = BoardItemValue::where('value', (string) $user->id)
            ->whereIn('board_column_id', BoardColumn::where('type', 'person')->pluck('id'))->pluck('board_item_id');
        if ($assigned->isNotEmpty()) {
            $dated = BoardItemValue::whereIn('board_item_id', $assigned)->whereIn('board_column_id', BoardColumn::where('type', 'date')->pluck('id'))
                ->whereBetween('value', [$from->toDateString(), $to->toDateString()])->get();
            $items = BoardItem::with('board:id,name,course_id', 'values')->whereIn('id', $dated->pluck('board_item_id'))->get()->keyBy('id');
            foreach ($dated as $v) {
                $item = $items[$v->board_item_id] ?? null;
                if (! $item || ! $item->board) {
                    continue;
                }
                $status = $item->board->statusColumn();
                $done = $status && $item->value($status) === 'Done';
                $events->push(['type' => 'board', 'title' => $item->title, 'course' => $item->board->name, 'course_id' => $item->board->course_id, 'at' => Carbon::parse($v->value), 'end' => null,
                    'url' => route('boards.show', ['board' => $item->board_id, 'item' => $item->id]), 'uid' => 'b'.$item->id, 'all_day' => true,
                    'status' => $done ? 'done' : null, 'meta' => $status ? ($item->value($status) ?: null) : null]);
            }
        }

        return $events->map(fn ($e) => $e + ['all_day' => false])->sortBy('at')->values();
    }

    /** @return array{0: ?string, 1: ?string} a student's status and meta line for an assignment */
    private static function studentState(?Submission $s, ?Carbon $due, float $points): array
    {
        return match (true) {
            $s && $s->graded_at !== null => ['graded', 'Score '.Ui::score((float) $s->score).'/'.Ui::score($points)],
            (bool) $s => ['done', $s->is_late ? 'Submitted late' : 'Submitted'],
            $due && $due->isPast() => ['missing', 'Missing'],
            default => [null, null],
        };
    }
}
