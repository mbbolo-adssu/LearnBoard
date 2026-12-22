@use('App\Support\Ui')
{{-- One event in the day panel, agenda and "coming up" lists. $e from CalendarEvents; $showDate adds the day. --}}
@php
    $icons = ['assignment' => 'pencil', 'quiz' => 'question', 'exam' => 'flag', 'live' => 'video', 'board' => 'board'];
    $kinds = ['assignment' => 'Activity', 'quiz' => 'Quiz', 'exam' => 'Exam', 'live' => 'Online class', 'board' => 'Board item'];
    $when = $e['all_day'] ? 'All day' : ($e['type'] === 'live' ? $e['at']->format('g:i A').($e['end'] ? '–'.$e['end']->format('g:i A') : '') : 'Due '.$e['at']->format('g:i A'));
@endphp
<a class="cal-item t-{{ $e['type'] }} @if ($e['status']) s-{{ $e['status'] }} @endif" href="{{ $e['url'] }}" data-type="{{ $e['type'] }}" data-course="{{ $e['course_id'] ?? '' }}">
    <span class="cal-item-ic" aria-hidden="true">{{ Ui::icon($icons[$e['type']] ?? 'calendar') }}</span>
    <span class="cal-item-body">
        <span class="cal-item-top"><span class="cal-kind">{{ $kinds[$e['type']] ?? 'Event' }}</span> · {{ $e['course'] }}</span>
        <strong>{{ $e['title'] }}</strong>
        <span class="cal-item-when">@if (! empty($showDate)){{ $e['at']->isToday() ? 'Today' : ($e['at']->isTomorrow() ? 'Tomorrow' : $e['at']->format('D, M j')) }} · @endif{{ $when }}</span>
    </span>
    @if ($e['meta'])
        <span class="cal-pill {{ $e['status'] ? 'p-'.$e['status'] : (str_ends_with((string) $e['meta'], 'to grade') ? 'p-grade' : '') }}">@if ($e['status'] === 'done' || $e['status'] === 'graded')✓ @elseif ($e['status'] === 'missing')! @endif{{ $e['meta'] }}</span>
    @endif
</a>
