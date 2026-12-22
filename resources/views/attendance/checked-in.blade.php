@use('App\Models\AttendanceRecord')
<x-layouts.app title="Check-in">
    @php($ok = in_array($result, ['checked_in', 'already'], true) && $record)
    @php($late = $ok && $record->status === 'late')
    <section @class(['att-result', 'ok' => $ok && ! $late, 'late' => $late, 'bad' => ! $ok]) role="status">
        <div class="att-result-ico" aria-hidden="true">{{ $ok ? '✓' : '!' }}</div>
        <div class="att-result-course">{{ $course->code }} · {{ $course->title }}</div>
        @if ($result === 'checked_in')
            <h1>{{ $late ? 'Checked in, late' : 'You\'re checked in' }}</h1>
            <p class="att-result-time">{{ AttendanceRecord::STATUSES[$record->status] }} · {{ $record->checked_in_at->format('g:i A') }}</p>
            <p class="muted">{{ $session->label() }}, {{ $session->held_on->format('l, F j') }}</p>
            @if ($late)<p class="small">Check-in opened at {{ $session->checkin_opened_at->format('g:i A') }}. If you had a reason for being late, tell your instructor.</p>@endif
        @elseif ($result === 'already')
            <h1>Already recorded</h1>
            <p class="att-result-time">{{ AttendanceRecord::STATUSES[$record->status] }}@if ($record->checked_in_at) · {{ $record->checked_in_at->format('g:i A') }}@endif</p>
            <p class="muted">{{ $session->label() }}, {{ $session->held_on->format('l, F j') }}</p>
        @else
            <h1>You're not on this class list</h1>
            <p class="muted">This check-in is for students enrolled in {{ $course->code }}{{ $session->section ? ', section '.$session->section->name : '' }}. If you think this is wrong, talk to the instructor.</p>
        @endif
        <a class="btn btn-lg" href="{{ route('attendance.index', $course) }}">My attendance</a>
    </section>
</x-layouts.app>
