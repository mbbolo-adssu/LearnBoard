@use('App\Support\Ui')
<x-layouts.app :title="$a->title">
    <nav class="crumbs small" aria-label="Breadcrumb"><a href="{{ route('announcements.index') }}">← Announcements</a>@if ($a->course) · <a href="{{ route('courses.show', $a->course) }}">{{ $a->course->code }}</a>@endif</nav>
    <div class="ann-layout has-compose">
        <div class="ann-feed">
            @include('announcements._card', ['a' => $a, 'new' => $wasNew, 'stat' => null])
        </div>
        <aside class="ann-side">
            @if ($manage)
                <div class="card">
                    @if ($a->isScheduled())
                        <h3>{{ Ui::icon('clock') }} Scheduled</h3>
                        <p class="small">Posts on <b>{{ $a->publish_at->format('l, F j \a\t g:i A') }}</b> ({{ $a->publish_at->diffForHumans() }}). {{ $a->audienceCount() }} {{ \Illuminate\Support\Str::plural('person', $a->audienceCount()) }} will be notified then.</p>
                    @else
                        @php($s = $stats[$a->id] ?? ['seen' => 0, 'of' => 1])
                        @php($pct = (int) round($s['seen'] / $s['of'] * 100))
                        <h3>Who has seen it</h3>
                        <div class="ann-ring" style="--p: {{ min(100, $pct) }}" role="img" aria-label="{{ $pct }}% have seen it"><b>{{ $s['seen'] }}</b><span>of {{ $s['of'] }}</span></div>
                        <p class="small muted center" style="margin:.3rem 0 .8rem">Notified {{ ($a->notified_at ?? $a->postedAt())->diffForHumans() }}</p>
                        @if ($notSeen->isNotEmpty())
                            <details class="ann-notseen"><summary class="small"><b>{{ $notSeen->count() }}</b> {{ $notSeen->count() === 1 ? 'student hasn’t' : 'students haven’t' }} seen it yet</summary>
                                <ul class="small">@foreach ($notSeen as $u)<li>{{ $u->name }}</li>@endforeach</ul></details>
                        @elseif ($a->course_id)
                            <p class="small" style="margin:0">{{ Ui::icon('check') }} Every student has seen it.</p>
                        @endif
                    @endif
                    <div class="ann-side-actions">
                        <a class="btn btn-sm btn-secondary" href="{{ route('announcements.edit', $a) }}">{{ Ui::icon('pencil') }} Edit</a>
                        <form method="post" action="{{ route('announcements.pin', $a) }}">@csrf @method('patch')<button class="btn btn-sm btn-secondary">{{ Ui::icon('pin') }} {{ $a->pinned_at ? 'Unpin' : 'Pin' }}</button></form>
                    </div>
                </div>
            @endif
            @if ($more->isNotEmpty())
                <div class="card">
                    <h3>More from {{ $a->course?->code ?? 'the school' }}</h3>
                    <ul class="ann-mini">
                        @foreach ($more as $m)
                            <li><a href="{{ route('announcements.show', $m) }}">{{ $m->title }}</a><span class="small muted">{{ $m->postedAt()->diffForHumans() }}</span></li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </aside>
    </div>
</x-layouts.app>
