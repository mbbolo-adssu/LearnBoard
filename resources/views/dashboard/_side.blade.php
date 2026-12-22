@use('App\Support\Ui')
{{-- Shared right-hand column: online classes, my board items, board health, announcements --}}
@if ($live->isNotEmpty())
    <section class="card">
        <div class="card-head"><h2>Online classes</h2><a class="small" href="{{ route('calendar') }}">Calendar</a></div>
        <ul class="list">
            @foreach ($live as $l)
                <li><div><strong>{{ $l->title }}</strong><div class="small muted">{{ $l->course->code }} · {{ $l->starts_at->isToday() ? 'Today' : ($l->starts_at->isTomorrow() ? 'Tomorrow' : $l->starts_at->format('D, M j')) }}, {{ $l->starts_at->format('g:i A') }}</div></div>
                    @if ($l->isJoinable())<a class="btn btn-sm btn-coral" href="{{ route('live.join', [$l->course_id, $l]) }}" target="_blank" rel="noopener">Join now</a>@elseif ($l->starts_at->isFuture() && $l->starts_at->lt(now()->addHours(12)))<span class="small nowrap" style="font-weight:600">{{ $l->starts_at->diffForHumans(null, false, false, 1) }}</span>@endif</li>
            @endforeach
        </ul>
    </section>
@endif

@if (! empty($myItems) && $myItems->isNotEmpty())
    <section class="card">
        <div class="card-head"><h2>My board items</h2><a class="small" href="{{ route('boards.index') }}">Boards</a></div>
        <ul class="list side-list">
            @foreach ($myItems as $r)
                <li @class(['is-done' => $r['done']])><div><a href="{{ route('boards.show', ['board' => $r['item']->board_id, 'item' => $r['item']->id]) }}"><strong>{{ $r['item']->title }}</strong></a>
                    <div class="small muted">{{ $r['item']->board->name }}@if ($r['due'] && ! $r['done']) · {{ Ui::due($r['due']) }}@endif</div></div>
                    @if ($r['status']){{ Ui::pill($r['status'], $r['color']) }}@endif</li>
            @endforeach
        </ul>
    </section>
@endif

@if (! empty($boardHealth) && $boardHealth->isNotEmpty())
    <section class="card">
        <div class="card-head"><h2>Board progress</h2><a class="small" href="{{ route('boards.index') }}">All boards</a></div>
        @foreach ($boardHealth as $h)
            @php($done = collect($h['segments'])->firstWhere('label', 'Done')['n'] ?? 0)
            <div class="health">
                <div class="row between"><a href="{{ route('boards.show', $h['board']) }}"><strong>{{ $h['board']->name }}</strong></a>
                    <span class="small muted">{{ $done }}/{{ $h['total'] }} done</span></div>
                <div class="seg-bar" role="img" aria-label="{{ collect($h['segments'])->map(fn ($s) => $s['n'].' '.$s['label'])->implode(', ') }}">
                    @foreach ($h['segments'] as $s)<span style="flex:{{ $s['n'] }};background:{{ $s['color'] }}" title="{{ $s['label'] }}: {{ $s['n'] }}"></span>@endforeach
                </div>
                @if ($h['stuck'])<div class="small" style="color:#B42318;margin-top:.25rem">{{ $h['stuck'] }} stuck</div>@endif
            </div>
        @endforeach
        <div class="legend small muted">@foreach (\App\Models\BoardColumn::DEFAULT_LABELS as $l)<span><i style="background:{{ $l['color'] }}"></i>{{ $l['label'] }}</span>@endforeach</div>
    </section>
@endif

<section class="card">
    <div class="card-head"><h2>Announcements</h2><a class="small" href="{{ route('announcements.index') }}">All</a></div>
    @forelse ($announcements as $a)
        <a class="ann ann-link @if (isset($unreadAnnouncements[$a->id])) is-unread @endif @if ($a->priority === 'important') is-important @endif" href="{{ route('announcements.show', $a) }}">
            <div class="row between" style="flex-wrap:nowrap;align-items:baseline;gap:.5rem"><strong>@if ($a->pinned_at)<span class="ann-pin-ic" title="Pinned">{{ Ui::icon('pin') }}</span>@endif{{ $a->title }}</strong>@if (isset($unreadAnnouncements[$a->id]))<span class="badge">New</span>@elseif ($a->priority === 'important')<span class="badge badge-red">Important</span>@endif</div>
            <div class="small muted">{{ $a->course?->code ?? 'School-wide' }} · {{ $a->postedAt()->diffForHumans() }} @if ($a->ai_generated){{ Ui::ai() }}@endif</div>
            <p class="small clamp-2">{{ $a->body }}</p>
        </a>
    @empty
        <p class="muted small">No announcements.</p>
    @endforelse
</section>
