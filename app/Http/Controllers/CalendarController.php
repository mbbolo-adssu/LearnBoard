<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Term;
use App\Models\User;
use App\Support\CalendarEvents;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class CalendarController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $month = $this->month((string) $request->query('month', ''));
        $view = $request->query('view') === 'agenda' ? 'agenda' : 'month';
        $start = $month->copy()->startOfWeek(Carbon::SUNDAY);
        $end = $month->copy()->endOfMonth()->endOfWeek(Carbon::SATURDAY)->endOfDay();
        $events = CalendarEvents::for($user, $start, $end);
        $byDay = $events->groupBy(fn ($e) => $e['at']->toDateString());

        // The day shown in the side panel: ?day=, else today if it is in this month, else the month's first day with something on it
        $day = rescue(fn () => Carbon::createFromFormat('Y-m-d', (string) $request->query('day'))->startOfDay(), null, false);
        if (! $day || ! $day->isSameMonth($month)) {
            $day = now()->isSameMonth($month) ? now()->startOfDay()
                : ($events->first(fn ($e) => $e['at']->isSameMonth($month))['at'] ?? $month)->copy()->startOfDay();
        }

        // Semester week numbers beside each row, from the term the row falls in
        $terms = Term::whereNotNull('starts_on')->get();
        $weekLabel = function (Carbon $sunday) use ($terms) {
            $monday = $sunday->copy()->addDay();
            $term = $terms->first(fn ($t) => $monday->betweenIncluded($t->starts_on->copy()->startOfWeek(Carbon::SUNDAY), ($t->ends_on ?? $t->starts_on->copy()->addWeeks(Course::SEMESTER_WEEKS))->copy()->endOfDay()));
            if (! $term) {
                return null;
            }
            $n = intdiv((int) $term->starts_on->copy()->startOfWeek(Carbon::MONDAY)->diffInDays($monday), 7) + 1;

            return $n >= 1 && $n <= Course::SEMESTER_WEEKS ? ['n' => $n, 'exam' => in_array($n, [Course::MIDTERM_EXAM_WEEK, Course::FINAL_EXAM_WEEK], true)] : null;
        };

        $inMonth = $events->filter(fn ($e) => $e['at']->isSameMonth($month));
        $courses = $inMonth->pluck('course', 'course_id')->filter()->unique()->sort();

        if (! $user->calendar_token) {
            $user->forceFill(['calendar_token' => Str::random(40)])->save();
        }

        return view('calendar.index', [
            'month' => $month, 'start' => $start, 'end' => $end, 'view' => $view, 'day' => $day,
            'byDay' => $byDay, 'inMonth' => $inMonth, 'weekLabel' => $weekLabel, 'courses' => $courses,
            'summary' => [
                'due' => $inMonth->whereIn('type', ['assignment', 'quiz', 'exam'])->count(),
                'exams' => $inMonth->where('type', 'exam')->count(),
                'classes' => $inMonth->where('type', 'live')->count(),
                'missing' => $inMonth->where('status', 'missing')->count(),
                'grade' => $inMonth->sum(fn ($e) => preg_match('/^(\d+) to grade$/', (string) $e['meta'], $m) ? (int) $m[1] : 0),
            ],
            'upcoming' => CalendarEvents::for($user, now(), now()->addDays(7)->endOfDay())->filter(fn ($e) => $e['at']->gte(now()->startOfDay()))->take(6),
            'feedUrl' => route('calendar.ics', $user->calendar_token),
        ]);
    }

    /** New private feed link; the old one stops working. */
    public function resetFeed(Request $request)
    {
        $request->user()->forceFill(['calendar_token' => Str::random(40)])->save();
        AuditLog::record('calendar.feed_reset', $request->user());

        return back()->with('status', 'New calendar link made. The old link no longer works; update it in your calendar app.');
    }

    /** Private iCal feed for Google Calendar, Outlook or Apple Calendar (#70). */
    public function ics(string $token)
    {
        $user = User::where('calendar_token', $token)->where('status', 'active')->firstOrFail();
        $events = CalendarEvents::for($user, now()->subMonths(1), now()->addMonths(6));
        $esc = fn (string $s) => str_replace(["\\", ';', ',', "\n"], ['\\\\', '\;', '\,', '\n'], $s);
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//LearnBoard//EN', 'X-WR-CALNAME:LearnBoard'];
        foreach ($events as $e) {
            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:'.$e['uid'].'@'.parse_url(config('app.url'), PHP_URL_HOST);
            $lines[] = 'DTSTAMP:'.now()->utc()->format('Ymd\THis\Z');
            if (! empty($e['all_day'])) {
                $lines[] = 'DTSTART;VALUE=DATE:'.$e['at']->format('Ymd');
            } else {
                $lines[] = 'DTSTART:'.$e['at']->copy()->utc()->format('Ymd\THis\Z');
                $lines[] = 'DTEND:'.($e['end'] ?? $e['at']->copy()->addMinutes(30))->copy()->utc()->format('Ymd\THis\Z');
            }
            $lines[] = 'SUMMARY:'.$esc('['.$e['course'].'] '.$e['title']);
            $lines[] = 'URL:'.$e['url'];
            $lines[] = 'END:VEVENT';
        }
        $lines[] = 'END:VCALENDAR';

        return response(implode("\r\n", $lines), 200, ['Content-Type' => 'text/calendar; charset=utf-8']);
    }

    private function month(string $value): Carbon
    {
        $m = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) ? Carbon::createFromFormat('Y-m-d', $value.'-01') : null;

        return ($m && $m->year >= 2000 && $m->year <= 2100 ? $m : now())->copy()->startOfMonth();
    }
}
