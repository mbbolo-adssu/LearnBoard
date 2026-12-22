<?php

namespace App\Support;

use App\Models\AttendanceRecord;
use App\Models\Board;
use App\Models\BoardItem;
use App\Models\Course;
use App\Models\LessonCompletion;
use App\Models\QuizAttempt;
use App\Models\Submission;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * The course planner: the 18-week semester built live from what the course really has. Lessons (by their module's
 * start), activities and quizzes (by due date) and online classes, with attendance summarised per week, plus the
 * instructor's own to-dos (items on the course's planner board).
 *
 * Instructors see class-wide numbers on each card (submitted, to grade, finished, average). A student sees their own
 * status (Done, Submitted, Missing, Due…); a parent sees their child's. Nothing here is typed twice: change an
 * activity's due date and it moves to its new week.
 */
class CoursePlanner
{
    /** Card types, in the order they appear in a week, with their filter label. */
    public const TYPES = ['lesson' => 'Lessons', 'activity' => 'Activities', 'quiz' => 'Quizzes', 'exam' => 'Exams', 'class' => 'Online classes', 'todo' => 'To-dos'];

    private bool $manage;
    private Collection $studentIds;

    public function __construct(private Course $course, private User $viewer, private ?User $student = null)
    {
        $this->manage = $course->isManagedBy($viewer);
        $this->studentIds = $course->students()->pluck('users.id');
    }

    public function managing(): bool
    {
        return $this->manage;
    }

    public function planBoard(): ?Board
    {
        return $this->course->boards()->where('kind', 'course')->where('is_template', false)->orderBy('id')->first();
    }

    /** Week number for a date: 0 before the semester, 1–18, 19 after it; null without a term start or a date. */
    public function weekOf(?\Carbon\CarbonInterface $at): ?int
    {
        $start = $this->course->weekStart(1);
        if (! $at || ! $start) {
            return null;
        }
        if ($at->lt($start)) {
            return 0;
        }

        return min(Course::SEMESTER_WEEKS + 1, intdiv((int) $start->diffInDays($at), 7) + 1);
    }

    /**
     * @return array{weeks: array<int, array>, unscheduled: array, current: ?int, totals: array}
     */
    public function build(): array
    {
        $cards = collect()
            ->concat($this->lessons())
            ->concat($this->activities())
            ->concat($this->quizzes())
            ->concat($this->classes())
            ->concat($this->manage ? $this->todos() : []);

        $units = $this->units();
        $attendance = $this->attendance();
        $current = $this->course->semesterWeek();
        $weeks = [];
        foreach (range(0, Course::SEMESTER_WEEKS + 1) as $n) {
            $list = $cards->where('week', $n)->sortBy([['order', 'asc'], ['when', 'asc']])->values();
            if (($n === 0 || $n > Course::SEMESTER_WEEKS) && $list->isEmpty()) {
                continue;
            }
            $weeks[$n] = [
                'n' => $n,
                'label' => match (true) { $n === 0 => 'Before the semester', $n > Course::SEMESTER_WEEKS => 'After the semester', default => 'Week '.$n },
                'start' => $n >= 1 && $n <= Course::SEMESTER_WEEKS ? $this->course->weekStart($n) : null,
                'end' => $n >= 1 && $n <= Course::SEMESTER_WEEKS ? $this->course->weekEnd($n) : null,
                'unit' => $units[$n] ?? null,
                'exam' => in_array($n, [Course::MIDTERM_EXAM_WEEK, Course::FINAL_EXAM_WEEK], true),
                'attendance' => $attendance[$n] ?? null,
                'cards' => $list->all(),
                'done' => $list->where('counts', true)->where('done', true)->count(),
                'total' => $list->where('counts', true)->count(),
                'attention' => $list->where('attention', true)->count(),
                'when' => $current === null ? 'now' : ($n < $current ? 'past' : ($n === $current ? 'now' : 'next')),
            ];
        }
        $own = $cards->where('counts', true);

        return [
            'weeks' => $weeks,
            'unscheduled' => $cards->whereNull('week')->values()->all(),
            'current' => $current,
            'totals' => [
                'done' => $own->where('done', true)->count(),
                'total' => $own->count(),
                'attention' => $cards->where('attention', true)->count(),
                'byType' => $cards->countBy('type')->all(),
            ],
        ];
    }

    /** Which unit each week belongs to, from the modules' start dates (or "Week n" / "Weeks n–m" in their summary). */
    private function units(): array
    {
        $map = [];
        $mods = $this->course->modules()->get()->map(function ($m) {
            $w = $m->available_from ? $this->weekOf($m->available_from) : null;
            if (! $w && preg_match('/Weeks?\s+(\d+)/', (string) $m->summary, $x)) {
                $w = (int) $x[1];
            }

            return ['title' => $m->title, 'week' => $w];
        })->filter(fn ($m) => $m['week'])->sortBy('week')->values();
        foreach ($mods as $i => $m) {
            $until = ($mods[$i + 1]['week'] ?? Course::SEMESTER_WEEKS + 1) - 1;
            for ($n = $m['week']; $n <= max($m['week'], $until); $n++) {
                $map[$n] ??= $m['title'];
            }
        }

        return $map;
    }

    private function card(array $c): array
    {
        return $c + ['week' => $this->weekOf($c['when'] ?? null), 'order' => array_search($c['type'], array_keys(self::TYPES), true), 'done' => false, 'counts' => true,
            'attention' => false, 'progress' => null, 'tone' => 'muted', 'meta' => null, 'state' => null, 'external' => false, 'id' => null];
    }

    private function due(?Carbon $at): string
    {
        if (! $at) {
            return 'No due date';
        }

        return match (true) {
            $at->isToday() => 'Due today '.$at->format('g:i A'),
            $at->isTomorrow() => 'Due tomorrow '.$at->format('g:i A'),
            $at->isFuture() && $at->lt(now()->addWeek()) => 'Due '.$at->format('D g:i A'),
            default => 'Due '.$at->format('M j'),
        };
    }

    private function lessons(): Collection
    {
        $lessons = $this->course->lessons()->with('module')->get();
        $done = $this->manage
            ? LessonCompletion::whereIn('lesson_id', $lessons->pluck('id'))->whereIn('user_id', $this->studentIds)->selectRaw('lesson_id, count(*) n')->groupBy('lesson_id')->pluck('n', 'lesson_id')
            : ($this->student ? LessonCompletion::where('user_id', $this->student->id)->whereIn('lesson_id', $lessons->pluck('id'))->pluck('lesson_id')->flip() : collect());
        $class = max(1, $this->studentIds->count());

        return $lessons->map(function ($l) use ($done, $class) {
            $m = $l->module;
            $when = $m->available_from ?? (preg_match('/Weeks?\s+(\d+)/', (string) $m->summary, $x) ? $this->course->weekStart((int) $x[1]) : null);
            $open = $m->isAvailable();
            $c = ['type' => 'lesson', 'title' => $l->title, 'url' => route('lessons.show', [$this->course, $l]), 'when' => $when, 'id' => 'l'.$l->id];
            if ($this->manage) {
                $n = (int) ($done[$l->id] ?? 0);

                return $this->card($c + ['meta' => $n.'/'.$this->studentIds->count().' finished', 'progress' => (int) round($n / $class * 100),
                    'state' => $open ? null : 'Opens '.$when?->format('M j'), 'tone' => $open ? 'muted' : 'info', 'done' => ! $open ? false : $n >= $class * 0.8]);
            }
            $finished = isset($done[$l->id]);

            return $this->card($c + ['done' => $finished, 'state' => $finished ? 'Done' : ($open ? 'To read' : 'Opens '.$when?->format('M j')),
                'tone' => $finished ? 'ok' : ($open ? 'warn' : 'muted'), 'url' => $open || $finished ? $c['url'] : null]);
        });
    }

    private function activities(): Collection
    {
        $list = $this->course->assignments()->when(! $this->manage, fn ($q) => $q->where('published', true))->get();
        $subs = Submission::whereIn('assignment_id', $list->pluck('id'))->whereNotNull('submitted_at')
            ->when(! $this->manage, fn ($q) => $q->where('user_id', $this->student?->id ?? 0))
            ->when($this->manage, fn ($q) => $q->whereIn('user_id', $this->studentIds))
            ->get(['id', 'assignment_id', 'user_id', 'graded_at', 'score', 'is_late'])->groupBy('assignment_id');
        $class = $this->studentIds->count();

        return $list->map(function ($a) use ($subs, $class) {
            $s = $subs[$a->id] ?? collect();
            $c = ['type' => 'activity', 'title' => $a->title, 'url' => route('assignments.show', [$this->course, $a]), 'when' => $a->due_at, 'id' => 'a'.$a->id];
            if ($this->manage) {
                $toGrade = $s->whereNull('graded_at')->count();
                $past = $a->due_at?->isPast();

                return $this->card($c + [
                    'meta' => $s->count().'/'.$class.' submitted'.($s->where('is_late', true)->count() ? ' · '.$s->where('is_late', true)->count().' late' : ''),
                    'progress' => $class ? (int) round($s->count() / $class * 100) : 0,
                    'state' => ! $a->published ? 'Draft' : ($toGrade ? $toGrade.' to grade' : ($past && $s->isNotEmpty() ? 'All graded' : $this->due($a->due_at))),
                    'tone' => ! $a->published ? 'info' : ($toGrade ? 'warn' : ($past ? 'ok' : 'muted')),
                    'attention' => $a->published && $toGrade > 0, 'done' => $a->published && $past && $s->isNotEmpty() && ! $toGrade,
                    'url' => $toGrade ? route('assignments.show', [$this->course, $a, 'submission' => $s->whereNull('graded_at')->first()->id]).'#grade' : $c['url'],
                ]);
            }
            $mine = $s->first();

            return $this->card($c + match (true) {
                $mine && $mine->graded_at !== null => ['state' => Ui::score((float) $mine->score).'/'.$a->points, 'tone' => 'ok', 'done' => true],
                (bool) $mine => ['state' => $mine->is_late ? 'Submitted late' : 'Submitted', 'tone' => 'ok', 'done' => true],
                $a->due_at && $a->due_at->isPast() => ['state' => 'Missing', 'tone' => 'bad', 'attention' => true, 'meta' => $a->allow_late ? 'Late work accepted' : 'Closed'],
                default => ['state' => $this->due($a->due_at), 'tone' => $a->due_at && $a->due_at->lt(now()->addDays(3)) ? 'warn' : 'muted', 'attention' => $a->due_at && $a->due_at->lt(now()->addDays(2))],
            });
        });
    }

    private function quizzes(): Collection
    {
        $list = $this->course->quizzes()->when(! $this->manage, fn ($q) => $q->where('published', true))->get();
        $attempts = QuizAttempt::whereIn('quiz_id', $list->pluck('id'))->whereNotNull('submitted_at')
            ->when(! $this->manage, fn ($q) => $q->where('user_id', $this->student?->id ?? 0))
            ->when($this->manage, fn ($q) => $q->whereIn('user_id', $this->studentIds))
            ->get(['quiz_id', 'user_id', 'score', 'max_score'])->groupBy('quiz_id');
        $class = $this->studentIds->count();

        return $list->map(function ($q) use ($attempts, $class) {
            $a = $attempts[$q->id] ?? collect();
            $type = $q->category === 'exam' ? 'exam' : 'quiz';
            $c = ['type' => $type, 'title' => $q->title, 'url' => route('quizzes.show', [$this->course, $q]), 'when' => $q->due_at, 'id' => 'q'.$q->id];
            if ($this->manage) {
                $takers = $a->unique('user_id');
                $avg = $a->isNotEmpty() && $a->sum('max_score') > 0 ? (int) round($a->sum('score') / $a->sum('max_score') * 100) : null;

                return $this->card($c + ['meta' => $takers->count().'/'.$class.' took it'.($avg !== null ? ' · average '.$avg.'%' : ''),
                    'progress' => $class ? (int) round($takers->count() / $class * 100) : 0,
                    'state' => ! $q->published ? 'Draft' : ($q->due_at?->isPast() ? 'Closed' : $this->due($q->due_at)),
                    'tone' => ! $q->published ? 'info' : ($avg !== null && $avg < 75 ? 'warn' : ($q->due_at?->isPast() ? 'ok' : 'muted')),
                    'attention' => $q->published && $avg !== null && $avg < 75, 'done' => $q->published && (bool) $q->due_at?->isPast()]);
            }
            $best = $a->sortByDesc('score')->first();

            return $this->card($c + match (true) {
                (bool) $best => ['state' => Ui::score((float) $best->score).'/'.Ui::score((float) $best->max_score), 'tone' => $best->max_score && $best->score / $best->max_score >= 0.75 ? 'ok' : 'warn', 'done' => true],
                $q->due_at && $q->due_at->isPast() => ['state' => 'Missed', 'tone' => 'bad', 'attention' => true],
                default => ['state' => $this->due($q->due_at), 'tone' => $q->due_at && $q->due_at->lt(now()->addDays(3)) ? 'warn' : 'muted', 'attention' => $q->due_at && $q->due_at->lt(now()->addDays(2))],
            });
        });
    }

    private function classes(): Collection
    {
        return $this->course->liveSessions()->get()->map(function ($l) {
            $live = $l->isJoinable();
            $past = ! $live && $l->endsAt()->isPast();

            return $this->card(['type' => 'class', 'title' => $l->title, 'when' => $l->starts_at, 'id' => 'c'.$l->id,
                'url' => $past ? ($l->recording_url ?: null) : route('live.join', [$this->course, $l]), 'external' => true,
                'meta' => \App\Models\LiveSession::PROVIDERS[$l->provider] ?? 'Online', 'counts' => false,
                'state' => $live ? 'Live now · Join' : ($past ? ($l->recording_url ? 'Watch recording' : 'Held '.$l->starts_at->format('D M j')) : $l->starts_at->format('D M j · g:i A')),
                'tone' => $live ? 'live' : ($past ? 'muted' : 'info'), 'attention' => $live, 'done' => $past]);
        });
    }

    /** The instructor's to-dos: items on the course planner board, placed by due date (or a "Week n" group). */
    private function todos(): Collection
    {
        $board = $this->planBoard();
        if (! $board) {
            return collect();
        }
        $board->load('columns');
        $status = $board->statusColumn();
        $date = $board->dateColumn();
        $person = $board->columns->firstWhere('type', 'person');
        $people = User::whereIn('id', BoardItem::where('board_id', $board->id)->join('board_item_values', 'board_item_values.board_item_id', '=', 'board_items.id')
            ->where('board_column_id', $person?->id ?? 0)->pluck('value'))->pluck('name', 'id');

        return $board->items()->with('values', 'group')->orderBy('position')->get()->map(function (BoardItem $i) use ($status, $date, $person, $people, $board) {
            $st = $i->value($status);
            $due = ($d = $i->value($date)) ? Carbon::parse($d)->setTime(17, 0) : null;
            $week = $due ? $this->weekOf($due) : (preg_match('/^Week\s+(\d+)/', (string) $i->group?->title, $m) ? (int) $m[1] : (str_contains((string) $i->group?->title, 'After') ? Course::SEMESTER_WEEKS + 1 : null));
            $done = $st === 'Done';
            $who = $people[(int) $i->value($person)] ?? null;

            return $this->card(['type' => 'todo', 'title' => $i->title, 'when' => $due, 'id' => 't'.$i->id, 'item' => $i,
                'url' => route('boards.show', [$board, 'item' => $i->id]), 'meta' => trim(($who ? $who : '').($due ? ($who ? ' · ' : '').$due->format('M j') : '')),
                'state' => $st ?: 'To do', 'tone' => $done ? 'ok' : ($st === 'Stuck' ? 'bad' : ($due && $due->isPast() ? 'warn' : 'muted')),
                'done' => $done, 'attention' => ! $done && ($st === 'Stuck' || ($due && $due->isPast())), 'color' => $status?->colorFor($st)])
                + ['week' => $week];
        });
    }

    /** Attendance per week: class rate for instructors; the student's own marks otherwise. */
    private function attendance(): array
    {
        $sessions = $this->course->attendanceSessions()->get(['id', 'held_on', 'section_id']);
        if ($sessions->isEmpty()) {
            return [];
        }
        $records = AttendanceRecord::whereIn('attendance_session_id', $sessions->pluck('id'))
            ->when(! $this->manage, fn ($q) => $q->where('user_id', $this->student?->id ?? 0))
            ->get(['attendance_session_id', 'user_id', 'status'])->groupBy('attendance_session_id');
        $out = [];
        foreach ($sessions->groupBy(fn ($s) => $this->weekOf($s->held_on)) as $week => $list) {
            $recs = $list->flatMap(fn ($s) => $records[$s->id] ?? collect());
            $rate = AttendanceRecord::rate($recs);
            $out[$week] = $this->manage
                ? ['meetings' => $list->count(), 'rate' => $rate, 'label' => $list->count().' '.($list->count() === 1 ? 'meeting' : 'meetings').($rate !== null ? ' · '.$rate.'% present' : '')]
                : ['meetings' => $list->count(), 'rate' => $rate, 'marks' => $recs->pluck('status')->all(),
                    'label' => $recs->isEmpty() ? $list->count().' '.($list->count() === 1 ? 'meeting' : 'meetings') : collect($recs->countBy('status'))->map(fn ($n, $s) => $n.' '.$s)->implode(' · ')];
        }

        return $out;
    }
}
