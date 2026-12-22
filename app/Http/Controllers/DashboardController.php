<?php

namespace App\Http\Controllers;

use App\Models\AiRequest;
use App\Models\Announcement;
use App\Models\Assignment;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AuditLog;
use App\Models\Board;
use App\Models\BoardColumn;
use App\Models\BoardItem;
use App\Models\BoardItemValue;
use App\Models\BreachIncident;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonCompletion;
use App\Models\LiveSession;
use App\Models\PrivacyRequest;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Setting;
use App\Models\Submission;
use App\Models\User;
use App\Support\Grades;
use App\Support\Insights;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Role-based home dashboards (#71) with board-driven widgets (#72).
 * Each role sees what needs doing first, then context.
 */
class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $courses = $user->visibleCourses()->where('status', 'active')->with('instructor:id,name,email', 'term:id,name')->orderBy('code')->get();
        $courseIds = $courses->pluck('id');

        $data = [
            'user' => $user,
            'courses' => $courses,
            'announcements' => Announcement::visibleTo($user)->where(fn ($q) => $q->whereNull('publish_at')->orWhere('publish_at', '<=', now()))
                ->with('course:id,code')->orderByRaw('pinned_at is null')->orderByDesc('pinned_at')->orderByDesc('publish_at')->limit(4)->get(),
            'unreadAnnouncements' => Announcement::visibleTo($user)->unreadBy($user)->pluck('id')->flip(),
            'live' => LiveSession::whereIn('course_id', $courseIds)->where('starts_at', '>=', now()->subHours(2))->where('starts_at', '<=', now()->addDays(7))
                ->with('course:id,code')->orderBy('starts_at')->limit(4)->get(),
        ];

        $data += match (true) {
            $user->isAdmin() => $this->admin($user),
            $user->isInstructor() => $this->instructor($user),
            $user->isParent() => $this->parent($user),
            default => $this->student($user, $courses),
        };

        $data['rightNow'] = $this->rightNow($user, $courses, $data);
        $data['week'] = isset($data['dueDates']) ? $this->weekStrip($data['dueDates']) : null;

        if (! $user->isParent()) {
            $boards = self::boardsFor($user)->latest('updated_at')->limit(12)->get();
            $data['boardHealth'] = Insights::boardHealth($boards)->take(4);
            $data['myItems'] = $this->myItems($user, $boards);
        }

        return view('dashboard.index', $data);
    }

    private function student(User $user, Collection $courses): array
    {
        $courseIds = $courses->pluck('id');
        $submitted = Submission::where('user_id', $user->id)->whereNotNull('submitted_at')->pluck('assignment_id');
        $attempted = QuizAttempt::where('user_id', $user->id)->whereNotNull('submitted_at')->pluck('quiz_id');

        $assignments = Assignment::whereIn('course_id', $courseIds)->where('published', true)->whereNotIn('id', $submitted)
            ->where(fn ($q) => $q->whereNull('due_at')->orWhere('due_at', '>=', now()->subDays(30)))->with('course:id,code')->get()
            ->map(fn ($a) => ['type' => 'Assignment', 'title' => $a->title, 'course' => $a->course->code, 'due' => $a->due_at,
                'url' => route('assignments.show', [$a->course_id, $a]), 'overdue' => $a->isPastDue(), 'canSubmit' => ! $a->isPastDue() || $a->allow_late]);
        $quizzes = Quiz::whereIn('course_id', $courseIds)->where('published', true)->whereNotIn('id', $attempted)
            ->where(fn ($q) => $q->whereNull('due_at')->orWhere('due_at', '>=', now()))->with('course:id,code')->get()
            ->map(fn ($q) => ['type' => 'Quiz', 'title' => $q->title, 'course' => $q->course->code, 'due' => $q->due_at,
                'url' => route('quizzes.show', [$q->course_id, $q]), 'overdue' => false, 'canSubmit' => true]);
        // Overdue first, then soonest due, then work with no due date
        $work = $assignments->concat($quizzes)->sortBy(fn ($w) => [$w['overdue'] ? 0 : 1, $w['due'] ? $w['due']->timestamp : PHP_INT_MAX])->values();

        $completed = LessonCompletion::where('user_id', $user->id)->pluck('lesson_id')->flip();
        $courseRows = $courses->map(function (Course $c) use ($user, $completed) {
            $modules = $c->modules()->with('lessons:id,module_id,title')->get();
            $lessons = $modules->flatMap->lessons;
            $open = $modules->filter->isAvailable()->flatMap->lessons;
            $done = $lessons->filter(fn ($l) => isset($completed[$l->id]))->count();
            $result = Grades::forCourse($c, collect([$user]))['rows']->first();
            $grade = $result['percent'] ?? null;

            return ['mark' => $result['grade'] ?? '–', 'course' => $c, 'progress' => $lessons->count() ? (int) round($done / $lessons->count() * 100) : 0, 'grade' => $grade,
                'next' => $open->first(fn ($l) => ! isset($completed[$l->id])), 'lessons' => $lessons->count(), 'done' => $done];
        });
        $grades = $courseRows->pluck('grade')->filter(fn ($g) => $g !== null);
        $dueWeek = $work->filter(fn ($w) => $w['due'] && ! $w['overdue'] && $w['due']->lte(now()->addDays(7)))->count();
        $overdue = $work->where('overdue', true)->count();

        return [
            'work' => $work->take(8),
            'dueDates' => $work->pluck('due')->filter(),
            'resume' => $courseRows->first(fn ($r) => $r['next']),
            'courseRows' => $courseRows,
            'recentGrades' => Submission::where('user_id', $user->id)->whereNotNull('graded_at')->with('assignment.course:id,code')->latest('graded_at')->limit(4)->get(),
            'kpis' => [
                ['label' => 'Due this week', 'value' => $dueWeek, 'url' => route('calendar'), 'tone' => $dueWeek ? 'warn' : ''],
                ['label' => 'Overdue', 'value' => $overdue, 'url' => '#next-up', 'tone' => $overdue ? 'bad' : 'good'],
                ['label' => 'Average grade', 'value' => $grades->isEmpty() ? '–' : round($grades->avg(), 1).'%', 'url' => route('reports.student', $user),
                    'hint' => $grades->isEmpty() ? 'No graded work yet' : Grades::letter($grades->avg()), 'tone' => $grades->isNotEmpty() && ! Grades::passes($grades->avg()) ? 'bad' : ''],
                ['label' => 'Lessons done', 'value' => $courseRows->sum('done').'/'.$courseRows->sum('lessons'), 'url' => route('courses.index')],
            ],
            'summary' => $this->sentence([
                $overdue ? $this->plural($overdue, 'overdue item').' to catch up on' : null,
                $dueWeek ? $this->plural($dueWeek, 'thing').' due this week' : null,
            ], 'You’re all caught up. Nice work.'),
        ];
    }

    private function instructor(User $user): array
    {
        $courses = $user->teachingCourses()->where('status', 'active')->orderBy('code')->get();
        $ids = $courses->pluck('id');
        $queue = $this->gradingQueue($ids);
        $students = $courses->mapWithKeys(fn (Course $c) => [$c->id => Insights::courseStudents($c)]);
        $atRisk = $students->flatMap(fn ($rows, $cid) => $rows->filter(fn ($r) => $r['risk'])->map(fn ($r) => $r + ['course' => $courses->firstWhere('id', $cid)]))
            ->sortByDesc(fn ($r) => count($r['risk']))->values();
        $toGradeByCourse = $queue->groupBy(fn ($q) => $q['assignment']->course_id)->map(fn ($g) => $g->sum('count'));

        $thisWeek = Assignment::whereIn('course_id', $ids)->where('published', true)->whereBetween('due_at', [now(), now()->addDays(7)])
            ->withCount(['submissions as submitted_count' => fn ($q) => $q->whereNotNull('submitted_at')])->with('course:id,code')->orderBy('due_at')->get();
        $enrolled = Enrollment::whereIn('course_id', $ids)->where('status', 'active')->selectRaw('course_id, count(*) n')->groupBy('course_id')->pluck('n', 'course_id');
        $toGrade = $queue->sum('count');
        $liveWeek = LiveSession::whereIn('course_id', $ids)->whereBetween('starts_at', [now(), now()->addDays(7)])->count();

        return [
            'queue' => $queue->take(6),
            'dueDates' => Assignment::whereIn('course_id', $ids)->where('published', true)->whereBetween('due_at', [now()->startOfWeek(), now()->endOfWeek()])->pluck('due_at')
                ->concat(Quiz::whereIn('course_id', $ids)->where('published', true)->whereBetween('due_at', [now()->startOfWeek(), now()->endOfWeek()])->pluck('due_at')),
            'toGrade' => $toGrade,
            'atRisk' => $atRisk,
            'thisWeek' => $thisWeek,
            'enrolled' => $enrolled,
            'teaching' => $courses->map(fn (Course $c) => [
                'course' => $c,
                'students' => $enrolled[$c->id] ?? 0,
                'toGrade' => $toGradeByCourse[$c->id] ?? 0,
                'average' => ($g = $students[$c->id]->pluck('percent')->filter(fn ($p) => $p !== null))->isEmpty() ? null : round($g->avg(), 1),
                'atRisk' => $students[$c->id]->filter(fn ($r) => $r['risk'])->count(),
            ]),
            'kpis' => [
                ['label' => 'Waiting to be graded', 'value' => $toGrade, 'url' => '#grading', 'tone' => $toGrade ? 'warn' : 'good',
                    'hint' => ($oldest = $queue->min('oldest')) ? 'Oldest '.$oldest->diffForHumans(null, true).' ago' : 'All caught up'],
                ['label' => 'Students who may need help', 'value' => $atRisk->count(), 'url' => '#at-risk', 'tone' => $atRisk->count() ? 'bad' : 'good'],
                ['label' => 'Due this week', 'value' => $thisWeek->count(), 'url' => route('calendar')],
                ['label' => 'Online classes this week', 'value' => $liveWeek, 'url' => route('calendar')],
            ],
            'summary' => $this->sentence([
                $toGrade ? $this->plural($toGrade, 'submission').' to grade' : null,
                $atRisk->count() ? $this->plural($atRisk->count(), 'student').' who may need help' : null,
            ], 'Nothing is waiting on you right now.'),
        ];
    }

    private function admin(User $user): array
    {
        $month = now()->startOfMonth();
        $alerts = collect();
        $add = fn (string $level, string $text, string $url, string $action) => $alerts->push(compact('level', 'text', 'url', 'action'));

        $openRequests = PrivacyRequest::whereIn('status', ['open', 'in_progress'])->get();
        if (($late = $openRequests->filter->isOverdue()->count()) > 0) {
            $add('bad', $this->plural($late, 'data privacy request').' past the reply date', route('admin.privacy'), 'Review');
        } elseif ($openRequests->count()) {
            $add('warn', $this->plural($openRequests->count(), 'open data privacy request'), route('admin.privacy'), 'Review');
        }
        foreach (BreachIncident::where('status', '!=', 'closed')->get() as $incident) {
            $add($incident->notificationOverdue() ? 'bad' : 'warn', 'Breach incident open: '.$incident->title.($incident->notificationOverdue() ? ' (72-hour notice overdue)' : ''), route('admin.privacy.incidents.show', $incident), 'Open');
        }
        if ($n = Course::where('status', 'active')->whereNull('instructor_id')->count()) {
            $add('warn', $this->plural($n, 'active course').' without an instructor', route('courses.index'), 'Assign');
        }
        if ($n = User::where('status', 'active')->whereNull('last_login_at')->where('created_at', '<', now()->subDays(7))->count()) {
            $add('info', $this->plural($n, 'account').' never signed in (invited over a week ago)', route('admin.users.index'), 'View');
        }
        if ($n = AuditLog::where('action', 'login.failed')->where('created_at', '>=', now()->subDay())->count()) {
            $add($n >= 20 ? 'bad' : 'info', $this->plural($n, 'failed sign-in').' in the last 24 hours', route('admin.audit', ['action' => 'login.failed']), 'Check');
        }
        $aiSpend = (float) AiRequest::where('created_at', '>=', $month)->sum('cost_usd');
        $aiBudget = (float) Setting::get('ai.monthly_budget_usd', '0');
        if ($aiBudget > 0 && $aiSpend >= $aiBudget * .8) {
            $add($aiSpend >= $aiBudget ? 'bad' : 'warn', 'AI spend is at '.round($aiSpend / $aiBudget * 100).'% of the monthly budget', route('admin.ai.usage'), 'View');
        }
        if ($user->isSuperAdmin()) {
            $settings = route('admin.settings');
            if (in_array(config('mail.default'), ['log', 'array'], true)) {
                $add('warn', 'Emails are not being sent (mail is set to “'.config('mail.default').'”). Invites, password resets and verification links will not arrive.', $settings, 'How to fix');
            }
            $notRequired = array_diff(['super_admin', 'admin', 'instructor'], User::twoFactorRoles());
            if ($notRequired) {
                $add('warn', 'Two-step verification is not required for '.implode(', ', array_map(fn ($r) => User::ROLES[$r], $notRequired)), $settings, 'Review');
            }
            if (Setting::get('ai.enabled', '0') === '1' && ! (Setting::get('ai.api_key') ?: config('learnboard.ai.api_key'))) {
                $add('warn', 'AI is turned on but no API key is saved', $settings, 'Add key');
            }
            if (! Setting::get('privacy.dpo_email')) {
                $add('warn', 'The Data Protection Officer’s email is missing from the privacy notice', $settings, 'Add');
            }
        }

        $courses = Course::where('status', 'active')->with('instructor:id,name')->withCount(['enrollments as students' => fn ($q) => $q->where('status', 'active')])->get();
        $backlog = Submission::whereNotNull('submitted_at')->whereNull('graded_at')->join('assignments', 'assignments.id', '=', 'submissions.assignment_id')
            ->selectRaw('assignments.course_id, count(*) n')->groupBy('assignments.course_id')->pluck('n', 'course_id');
        $newStudents = User::where('role', 'student')->where('created_at', '>=', $month)->count();
        $newEnrollments = Enrollment::where('created_at', '>=', $month)->count();
        $levelOrder = ['bad' => 0, 'warn' => 1, 'info' => 2];

        return [
            'alerts' => $alerts->sortBy(fn ($a) => $levelOrder[$a['level']])->values(),
            'courseTable' => $courses->map(fn ($c) => ['course' => $c, 'students' => $c->students, 'backlog' => $backlog[$c->id] ?? 0])
                ->sortByDesc('backlog')->values(),
            'activity' => AuditLog::with('user:id,name')->whereNotIn('action', ['login', 'logout', 'privacy.export'])->latest('created_at')->limit(7)->get(),
            'signIns' => AuditLog::where('action', 'login')->where('created_at', '>=', now()->startOfDay())->distinct()->count('user_id'),
            'ai' => ['enabled' => Setting::get('ai.enabled', '0') === '1', 'spend' => $aiSpend, 'budget' => $aiBudget,
                'requests' => AiRequest::where('created_at', '>=', $month)->count()],
            'kpis' => [
                ['label' => 'Active students', 'value' => number_format(User::where('role', 'student')->where('status', 'active')->count()), 'url' => route('admin.users.index', ['role' => 'student']), 'hint' => $newStudents ? '+'.$newStudents.' this month' : 'No new students this month'],
                ['label' => 'Instructors', 'value' => number_format(User::where('role', 'instructor')->where('status', 'active')->count()), 'url' => route('admin.users.index', ['role' => 'instructor'])],
                ['label' => 'Active courses', 'value' => number_format($courses->count()), 'url' => route('courses.index')],
                ['label' => 'Enrollments', 'value' => number_format(Enrollment::where('status', 'active')->count()), 'url' => route('reports.enrollment'), 'hint' => $newEnrollments ? '+'.$newEnrollments.' this month' : null],
            ],
            'summary' => $alerts->isEmpty() ? 'Everything looks healthy. No items need your attention.'
                : $this->plural($alerts->count(), 'item').' need'.($alerts->count() === 1 ? 's' : '').' your attention.',
        ];
    }

    private function parent(User $user): array
    {
        $children = $user->children()->get()->map(function (User $child) {
            $courses = $child->enrolledCourses()->where('courses.status', 'active')->with('instructor:id,name,email')->get();
            $rows = $courses->map(function (Course $c) use ($child) {
                $result = Grades::forCourse($c, collect([$child]))['rows']->first();

                return [
                    'course' => $c,
                    'progress' => $c->progressFor($child),
                    'grade' => $result['percent'] ?? null,
                    'mark' => $result['grade'] ?? '–',
                    'attendance' => Insights::attendanceRate($c, $child),
                ];
            });
            $missing = Insights::missingWork($child, $courses->pluck('id'));
            $submitted = Submission::where('user_id', $child->id)->whereNotNull('submitted_at')->pluck('assignment_id');
            $upcoming = Assignment::whereIn('course_id', $courses->pluck('id'))->where('published', true)->whereBetween('due_at', [now(), now()->addDays(14)])
                ->with('course:id,code')->orderBy('due_at')->limit(5)->get()->map(fn ($a) => ['assignment' => $a, 'submitted' => $submitted->contains($a->id)]);
            $grades = $rows->pluck('grade')->filter(fn ($g) => $g !== null);
            $attendance = $rows->pluck('attendance')->filter(fn ($a) => $a !== null);
            $alerts = collect()
                ->concat($missing->take(3)->map(fn ($a) => 'Missing: '.$a->title.' ('.$a->course->code.', was due '.$a->due_at->format('M j').')'))
                ->concat($rows->filter(fn ($r) => $r['grade'] !== null && ! Grades::passes($r['grade']))->map(fn ($r) => 'Failing '.$r['course']->code.' at '.$r['grade'].'%'))
                ->concat($rows->filter(fn ($r) => $r['attendance'] !== null && $r['attendance'] < 80)->map(fn ($r) => 'Attendance in '.$r['course']->code.' is '.$r['attendance'].'%'));

            return [
                'child' => $child, 'rows' => $rows, 'upcoming' => $upcoming, 'alerts' => $alerts, 'missing' => $missing->count(),
                'grade' => $grades->isEmpty() ? null : round($grades->avg(), 1),
                'attendance' => $attendance->isEmpty() ? null : (int) round($attendance->avg()),
                'instructors' => $courses->pluck('instructor')->filter()->unique('id')->values(),
            ];
        });
        $flagged = $children->filter(fn ($c) => $c['alerts']->isNotEmpty())->count();

        return [
            'children' => $children,
            'summary' => $children->isEmpty() ? 'No student accounts are linked to you yet.'
                : ($flagged ? $this->plural($flagged, 'child', 'children').' with something to look at.' : 'No concerns right now. Everything is on track.'),
        ];
    }

    /** Ungraded submissions grouped by assignment, oldest first. */
    private function gradingQueue(Collection $courseIds): Collection
    {
        return Submission::whereNotNull('submitted_at')->whereNull('graded_at')->whereHas('assignment', fn ($q) => $q->whereIn('course_id', $courseIds))
            ->with('assignment.course:id,code')->get()->groupBy('assignment_id')
            ->map(fn ($subs) => ['assignment' => $subs->first()->assignment, 'count' => $subs->count(), 'late' => $subs->where('is_late', true)->count(),
                'oldest' => $subs->min('submitted_at'), 'first' => $subs->sortBy('submitted_at')->first()])
            ->sortBy('oldest')->values();
    }

    private function myItems(User $user, Collection $boards): Collection
    {
        $personColumnIds = BoardColumn::where('type', 'person')->whereIn('board_id', $boards->pluck('id'))->pluck('id');
        $ids = BoardItemValue::whereIn('board_column_id', $personColumnIds)->where('value', (string) $user->id)->pluck('board_item_id');

        return BoardItem::whereIn('id', $ids)->with('board.columns', 'values')->get()
            ->map(function (BoardItem $item) {
                $sc = $item->board->statusColumn();
                $dc = $item->board->dateColumn();
                $status = $sc ? $item->value($sc) : null;
                $due = $dc && $item->value($dc) ? \Illuminate\Support\Carbon::parse($item->value($dc)) : null;

                return ['item' => $item, 'status' => $status, 'color' => $sc?->colorFor($status), 'due' => $due, 'done' => $status === 'Done'];
            })
            ->sortBy(fn ($r) => [$r['done'] ? 1 : 0, $r['due']?->timestamp ?? PHP_INT_MAX])->values()->take(6);
    }

    /** Things to act on this minute: open attendance check-ins, online classes about to start, quizzes closing soon. */
    private function rightNow(User $user, Collection $courses, array $data): Collection
    {
        $items = collect();
        $ids = $courses->pluck('id');
        $open = AttendanceSession::whereIn('course_id', $ids)->whereNotNull('checkin_secret')->where('checkin_closes_at', '>', now())->with('course')->get();
        if ($user->isStudent()) {
            $section = Enrollment::where('user_id', $user->id)->whereIn('course_id', $ids)->pluck('section_id', 'course_id');
            $marked = AttendanceRecord::whereIn('attendance_session_id', $open->pluck('id'))->where('user_id', $user->id)->where('status', '!=', 'absent')->pluck('attendance_session_id');
            foreach ($open as $s) {
                if ((! $s->section_id || (int) ($section[$s->course_id] ?? 0) === $s->section_id) && ! $marked->contains($s->id)) {
                    $items->push(['kind' => 'checkin', 'label' => 'Attendance check-in is open', 'title' => $s->course->code.' · '.$s->label(),
                        'meta' => 'Closes '.$s->checkin_closes_at->format('g:i A'), 'url' => route('attendance.index', $s->course_id), 'cta' => 'Check in']);
                }
            }
        } elseif ($user->isStaff()) {
            foreach ($open->filter(fn ($s) => $s->course && $user->can('manage-course', $s->course)) as $s) {
                $in = $s->records()->whereIn('status', ['present', 'late'])->count();
                $items->push(['kind' => 'checkin', 'label' => 'Check-in open', 'title' => $s->course->code.' · '.$s->label(),
                    'meta' => $in.' checked in · closes '.$s->checkin_closes_at->format('g:i A'), 'url' => route('attendance.edit', [$s->course_id, $s]), 'cta' => 'Show QR code']);
            }
        }
        foreach ($data['live'] ?? [] as $l) {
            if ($l->isJoinable() || ($l->starts_at->isFuture() && $l->starts_at->lte(now()->addHour()))) {
                $items->push(['kind' => 'live', 'label' => $l->isJoinable() ? 'Online class is live' : 'Online class '.$l->starts_at->diffForHumans(), 'title' => $l->course->code.' · '.$l->title,
                    'meta' => $l->starts_at->format('g:i A'), 'url' => route('live.join', [$l->course_id, $l]), 'cta' => 'Join', 'external' => true]);
            }
        }
        foreach (collect($data['work'] ?? [])->where('type', 'Quiz') as $w) {
            if ($w['due'] && $w['due']->isFuture() && $w['due']->lte(now()->addDay())) {
                $items->push(['kind' => 'quiz', 'label' => 'Quiz closes '.$w['due']->diffForHumans(), 'title' => $w['course'].' · '.$w['title'], 'meta' => $w['due']->format('D g:i A'), 'url' => $w['url'], 'cta' => 'Start']);
            }
        }

        return $items->take(4);
    }

    /** Mon–Sun of this week with how many things are due each day. */
    private function weekStrip(Collection $dates): array
    {
        $start = now()->startOfWeek();
        $count = $dates->filter(fn ($d) => $d->between($start, $start->copy()->endOfWeek()))->countBy(fn ($d) => $d->toDateString());

        return collect(range(0, 6))->map(fn ($i) => ($d = $start->copy()->addDays($i)) ? ['date' => $d, 'count' => $count[$d->toDateString()] ?? 0, 'today' => $d->isToday(), 'past' => $d->lt(today())] : null)->all();
    }

    private function plural(int $n, string $word, ?string $plural = null): string
    {
        return $n.' '.($n === 1 ? $word : ($plural ?? $word.'s'));
    }

    /** "You have A and B." from the parts that apply, or the fallback when none do. */
    private function sentence(array $parts, string $fallback): string
    {
        $parts = array_values(array_filter($parts));

        return match (count($parts)) {
            0 => $fallback,
            1 => 'You have '.$parts[0].'.',
            default => 'You have '.implode(', ', array_slice($parts, 0, -1)).' and '.end($parts).'.',
        };
    }

    public function search(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $user = $request->user();
        $results = ['courses' => collect(), 'lessons' => collect(), 'boards' => collect(), 'people' => collect()];
        if (mb_strlen($q) >= 2) {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $courseIds = $user->visibleCourses()->pluck('id');
            $results['courses'] = Course::whereIn('id', $courseIds)->where(fn ($w) => $w->whereLike('title', $like)->orWhereLike('code', $like))->limit(10)->get();
            $results['lessons'] = Lesson::whereHas('module', fn ($m) => $m->whereIn('course_id', $courseIds))
                ->where(fn ($w) => $w->whereLike('title', $like)->orWhereLike('body', $like))->with('module.course:id,code')->limit(15)->get();
            $results['boards'] = $this->boardsFor($user)->whereLike('name', $like)->limit(10)->get();
            if ($user->isStaff()) {
                $results['people'] = User::where(fn ($w) => $w->whereLike('name', $like)->orWhereLike('email', $like))->limit(10)->get();
            }
        }

        return view('dashboard.search', compact('q', 'results'));
    }

    /** Boards a user can see, as a query. */
    public static function boardsFor(User $user)
    {
        $query = Board::query()->where('is_template', false);
        if ($user->isAdmin()) {
            return $query;
        }
        $courseIds = $user->visibleCourses()->pluck('id');

        return $query->where(fn ($q) => $q->where('owner_id', $user->id)
            ->orWhere('visibility', 'everyone')
            ->orWhere(fn ($c) => $c->where('visibility', 'course')->whereIn('course_id', $courseIds)));
    }
}
