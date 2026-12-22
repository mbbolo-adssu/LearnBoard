<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\User;
use App\Support\QrCode;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * #55 attendance tracking, with QR check-in: the instructor projects a QR code that changes every 30 seconds,
 * students scan it with their phone camera (or type the 6-letter code) and are marked present or late.
 * Only the check-in time and method are stored: no location, photo or device data (RA 10173, data minimisation).
 */
class AttendanceController extends Controller
{
    /** A scanned code stays usable for this long while the student signs in. */
    private const PASS_MINUTES = 15;

    public function index(Request $request, Course $course)
    {
        $this->authorize('view-course', $course);
        $user = $request->user();
        $manage = $user->can('manage-course', $course);
        $sessions = $course->attendanceSessions()->with('section:id,name')->get();

        $studentIds = $manage ? $course->students()->pluck('users.id') : ($user->isParent() ? $user->children()->pluck('users.id') : collect([$user->id]));
        $students = User::whereIn('id', $studentIds)->orderBy('name')->get();
        $records = AttendanceRecord::whereIn('attendance_session_id', $sessions->pluck('id'))->whereIn('user_id', $studentIds)->get();
        $byStudent = $records->groupBy('user_id');
        $bySession = $records->groupBy('attendance_session_id');
        $sectionOf = $course->enrollments()->where('status', 'active')->pluck('section_id', 'user_id');
        // Which sessions each student was expected at (whole class, or their own section)
        $expectedFor = fn (int $id) => $sessions->filter(fn ($s) => ! $s->section_id || (int) ($sectionOf[$id] ?? 0) === $s->section_id);

        if (! $manage) {
            $open = $user->isStudent() ? $expectedFor($user->id)->filter->isCheckinOpen()->values() : collect();
            $mine = $students->map(fn ($s) => [
                'student' => $s,
                'rate' => AttendanceRecord::rate($byStudent[$s->id] ?? collect()),
                'counts' => ($byStudent[$s->id] ?? collect())->countBy('status'),
                'history' => $expectedFor($s->id)->map(fn ($session) => ['session' => $session, 'record' => ($bySession[$session->id] ?? collect())->firstWhere('user_id', $s->id)]),
            ]);

            return view('attendance.student', compact('course', 'mine', 'open', 'records'));
        }

        $recent = $sessions->take(12)->reverse()->values();
        $rows = $students->map(function ($s) use ($byStudent, $bySession, $recent, $expectedFor) {
            $mine = $byStudent[$s->id] ?? collect();

            return [
                'student' => $s,
                'counts' => $mine->countBy('status'),
                'rate' => AttendanceRecord::rate($mine),
                'dots' => $recent->map(fn ($session) => $expectedFor($s->id)->contains('id', $session->id)
                    ? (($bySession[$session->id] ?? collect())->firstWhere('user_id', $s->id)?->status ?? 'none') : null),
            ];
        });
        $sessionStats = $sessions->mapWithKeys(fn ($s) => [$s->id => [
            'counts' => ($bySession[$s->id] ?? collect())->countBy('status'),
            'expected' => $s->section_id ? $sectionOf->filter(fn ($sec) => (int) $sec === $s->section_id)->count() : $students->count(),
        ]]);
        $rates = $rows->pluck('rate')->filter(fn ($r) => $r !== null);
        $kpi = [
            'held' => $sessions->count(),
            'average' => $rates->isNotEmpty() ? (int) round($rates->avg()) : null,
            'atRisk' => $rates->filter(fn ($r) => $r < AttendanceSession::AT_RISK)->count(),
            'open' => $sessions->first->isCheckinOpen(),
        ];

        return view('attendance.index', compact('course', 'sessions', 'rows', 'recent', 'sessionStats', 'kpi'));
    }

    public function store(Request $request, Course $course)
    {
        $this->authorize('manage-course', $course);
        $data = $request->validate([
            'held_on' => ['required', 'date'],
            'title' => ['nullable', 'string', 'max:120'],
            'section_id' => ['nullable', Rule::exists('sections', 'id')->where('course_id', $course->id)],
            'mode' => ['nullable', Rule::in(['qr', 'manual'])],
            'minutes' => ['nullable', 'integer', 'min:1', 'max:240'],
            'late_after' => ['nullable', 'integer', 'min:0', 'max:240'],
        ]);
        $qr = ($data['mode'] ?? 'manual') === 'qr';
        if ($qr && ! \Illuminate\Support\Carbon::parse($data['held_on'])->isToday()) {
            throw ValidationException::withMessages(['held_on' => 'QR check-in is for today\'s class. Pick today, or mark attendance by hand.']);
        }
        $session = $course->attendanceSessions()->create([
            'held_on' => $data['held_on'], 'title' => $data['title'] ?? null, 'section_id' => $data['section_id'] ?? null,
            'late_after' => $data['late_after'] ?? 15,
        ]);
        if ($qr) {
            $session->openCheckin($data['minutes'] ?? 15);
            AuditLog::record('attendance.checkin_opened', $session);
        }

        return redirect()->route('attendance.edit', [$course, $session]);
    }

    public function edit(Course $course, AttendanceSession $session)
    {
        $this->authorize('manage-course', $course);
        abort_unless($session->course_id === $course->id, 404);
        $students = $session->expectedStudents();
        $records = $session->records()->get()->keyBy('user_id');
        $live = $session->isCheckinOpen() ? $this->livePayload($session, $students, $records) : null;

        return view('attendance.session', compact('course', 'session', 'students', 'records', 'live'));
    }

    public function update(Request $request, Course $course, AttendanceSession $session)
    {
        $this->authorize('manage-course', $course);
        abort_unless($session->course_id === $course->id, 404);
        $data = $request->validate([
            'status' => ['array'],
            'status.*' => [Rule::in(array_keys(AttendanceRecord::STATUSES))],
            'note' => ['array'],
            'note.*' => ['nullable', 'string', 'max:190'],
        ]);
        $allowed = $session->expectedStudents()->pluck('id')->flip();
        $existing = $session->records()->get()->keyBy('user_id');
        foreach ($data['status'] ?? [] as $userId => $status) {
            if (! $allowed->has($userId)) {
                continue;
            }
            $record = $existing[$userId] ?? new AttendanceRecord(['attendance_session_id' => $session->id, 'user_id' => $userId, 'method' => 'manual']);
            $attendedBoth = in_array($status, ['present', 'late'], true) && $record->exists && $record->attended();
            if ($record->exists && $record->status !== $status && ! $attendedBoth) {
                // The instructor overrode the mark: keep the check-in time only if the student still counts as there
                $record->method = 'manual';
                if (! in_array($status, ['present', 'late'], true)) {
                    $record->checked_in_at = null;
                }
            }
            $record->fill(['status' => $status, 'note' => $data['note'][$userId] ?? null])->save();
        }
        AuditLog::record('attendance.saved', $session);

        return redirect()->route('attendance.edit', [$course, $session])->with('status', 'Attendance saved for '.$session->held_on->format('M j').'.');
    }

    public function destroy(Course $course, AttendanceSession $session)
    {
        $this->authorize('manage-course', $course);
        abort_unless($session->course_id === $course->id, 404);
        AuditLog::record('attendance.deleted', $session);
        $session->delete();

        return redirect()->route('attendance.index', $course)->with('status', 'Class meeting removed.');
    }

    /** Open (or extend) QR check-in for today's meeting. */
    public function openCheckin(Request $request, Course $course, AttendanceSession $session)
    {
        $this->authorize('manage-course', $course);
        abort_unless($session->course_id === $course->id, 404);
        $data = $request->validate(['minutes' => ['required', 'integer', 'min:1', 'max:240'], 'late_after' => ['nullable', 'integer', 'min:0', 'max:240']]);
        if (! $session->held_on->isToday()) {
            return back()->withErrors(['checkin' => 'QR check-in only works on the day of the class ('.$session->held_on->format('M j').').']);
        }
        $session->openCheckin($data['minutes'], $data['late_after'] ?? null);
        AuditLog::record('attendance.checkin_opened', $session);

        return redirect()->route('attendance.edit', [$course, $session]);
    }

    public function closeCheckin(Request $request, Course $course, AttendanceSession $session)
    {
        $this->authorize('manage-course', $course);
        abort_unless($session->course_id === $course->id, 404);
        $absent = $session->closeCheckin($request->boolean('mark_absent'));
        AuditLog::record('attendance.checkin_closed', $session);

        return redirect()->route('attendance.edit', [$course, $session])->with('status', 'Check-in closed.'.($absent ? " {$absent} not checked in marked absent." : ''));
    }

    /** Polled by the projector view every few seconds. */
    public function live(Course $course, AttendanceSession $session)
    {
        $this->authorize('manage-course', $course);
        abort_unless($session->course_id === $course->id, 404);
        $students = $session->expectedStudents();

        return response()->json($this->livePayload($session, $students, $session->records()->get()->keyBy('user_id')))->header('Cache-Control', 'no-store');
    }

    /** Scanned QR code: check the code before sign-in, so a slow login does not make it expire. */
    public function scan(Request $request, int $session, string $token)
    {
        $meeting = AttendanceSession::find($session);
        if (! $meeting || ! $meeting->acceptsToken($token)) {
            return response()->view('attendance.scan-expired', ['closed' => $meeting && ! $meeting->isCheckinOpen()], 410);
        }
        $request->session()->put('attendance_pass', ['session' => $meeting->id, 'at' => now()->timestamp]);

        return redirect()->route('attendance.checkin', $meeting->id);
    }

    public function completeCheckin(Request $request, int $session)
    {
        $meeting = AttendanceSession::with('course')->findOrFail($session);
        $user = $request->user();
        $pass = $request->session()->pull('attendance_pass');
        $valid = $pass && $pass['session'] === $meeting->id && now()->timestamp - $pass['at'] <= self::PASS_MINUTES * 60;
        if (! $valid) {
            $record = $meeting->records()->where('user_id', $user->id)->first();
            if (! $record) {
                return redirect()->route('attendance.index', $meeting->course)->withErrors(['code' => 'That check-in link has expired. Scan the code on the screen again, or type the code.']);
            }

            return $this->result($meeting, 'already', $record);
        }
        [$result, $record] = $meeting->checkIn($user, 'qr');

        return $this->result($meeting, $result, $record);
    }

    /** Student types the 6-letter code shown under the QR code. */
    public function checkInWithCode(Request $request, Course $course)
    {
        $this->authorize('view-course', $course);
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        $meeting = $course->attendanceSessions()->whereNotNull('checkin_secret')->where('checkin_closes_at', '>', now())->get()
            ->first(fn ($s) => $s->acceptsCode($data['code']));
        if (! $meeting) {
            return back()->withErrors(['code' => 'That code did not work. It changes every 30 seconds, so type the one on the screen now.'])->withInput();
        }
        [$result, $record] = $meeting->checkIn($request->user(), 'code');

        return $this->result($meeting, $result, $record);
    }

    private function result(AttendanceSession $meeting, string $result, ?AttendanceRecord $record)
    {
        return view('attendance.checked-in', ['session' => $meeting, 'course' => $meeting->course, 'result' => $result, 'record' => $record]);
    }

    private function livePayload(AttendanceSession $session, Collection $students, Collection $records): array
    {
        [, $code] = $session->credentials();
        $url = $session->scanUrl();
        $marked = $records->whereIn("user_id", $students->pluck("id")->all());
        $counts = $marked->countBy('status');
        $names = $students->keyBy('id');
        // First name and last initial only: the screen is seen by the whole room
        $short = function (?User $u) {
            if (! $u) {
                return 'Student';
            }
            [$last, $first] = $u->sheetName();

            return trim(($first ?: $u->firstName()).' '.($last ? mb_substr($last, 0, 1).'.' : ''));
        };

        return [
            'open' => $session->isCheckinOpen(),
            'url' => $url,
            'svg' => QrCode::svg($url, 2, 'QR code for attendance check-in'),
            'code' => $code,
            'window' => AttendanceSession::WINDOW,
            'windowLeft' => $session->secondsLeftInWindow(),
            'closesAt' => $session->checkin_closes_at?->toIso8601String(),
            'closesLeft' => $session->checkin_closes_at ? max(0, now()->diffInSeconds($session->checkin_closes_at, false)) : 0,
            'lateAt' => $session->late_after > 0 && $session->checkin_opened_at ? $session->checkin_opened_at->copy()->addMinutes($session->late_after)->format('g:i A') : null,
            'total' => $students->count(),
            'in' => ($counts['present'] ?? 0) + ($counts['late'] ?? 0),
            'counts' => ['present' => $counts['present'] ?? 0, 'late' => $counts['late'] ?? 0, 'absent' => $counts['absent'] ?? 0, 'excused' => $counts['excused'] ?? 0],
            'recent' => $marked->filter(fn ($r) => $r->checked_in_at && in_array($r->method, ['qr', 'code'], true))->sortByDesc('checked_in_at')->take(8)
                ->map(fn ($r) => ['name' => $short($names[$r->user_id] ?? null), 'time' => $r->checked_in_at->format('g:i'), 'status' => $r->status])->values(),
            'records' => $marked->map(fn ($r) => ['status' => $r->status, 'time' => $r->checked_in_at?->format('g:i A'), 'method' => $r->method])->all(),
        ];
    }
}
