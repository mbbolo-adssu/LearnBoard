@use('App\Support\Ui')
{{-- One announcement in the list. $a, $new (unread before this visit), $stat (seen counts, for those who manage it). --}}
@php($manage = $a->canManage(auth()->user()))
@php($long = mb_strlen($a->body) > 420 || substr_count($a->body, "\n") > 6)
<article @class(['ann-card', 'is-new' => $new, 'is-important' => $a->isImportant(), 'is-pinned' => $a->pinned_at, 'is-scheduled' => $a->isScheduled()]) id="a-{{ $a->id }}">
    <header class="ann-head">
        {{ Ui::avatar($a->author) }}
        <div class="ann-who">
            <span><strong>{{ $a->author?->name ?? 'Former user' }}</strong>@if ($a->author) <span class="muted">· {{ $a->author->roleLabel() }}</span>@endif</span>
            <span class="small muted">
                @if ($a->course)<a class="ann-course" href="{{ route('courses.show', $a->course) }}">{{ $a->course->code }}</a>@else<span class="ann-course school">School-wide</span>@endif
                · @if ($a->isScheduled())<span class="ann-sched">{{ Ui::icon('clock') }} Posts {{ $a->publish_at->format('D, M j · g:i A') }}</span>@else<time datetime="{{ $a->postedAt()->toIso8601String() }}" title="{{ $a->postedAt()->format('l, F j, Y g:i A') }}">{{ $a->postedAt()->diffForHumans() }}</time>@endif
                @if ($a->edited_at)<span title="Edited {{ $a->edited_at->format('M j, g:i A') }}"> · edited</span>@endif
            </span>
        </div>
        @if ($manage)
            <details class="dd ann-menu">
                <summary class="icon-btn" aria-label="Options for {{ $a->title }}">{{ Ui::icon('dots') }}</summary>
                <div class="dd-menu">
                    <a href="{{ route('announcements.edit', $a) }}">{{ Ui::icon('pencil') }} Edit</a>
                    <form method="post" action="{{ route('announcements.pin', $a) }}">@csrf @method('patch')<button>{{ Ui::icon('pin') }} {{ $a->pinned_at ? 'Unpin' : 'Pin to top' }}</button></form>
                    <form method="post" action="{{ route('announcements.destroy', $a) }}" data-confirm="Delete “{{ $a->title }}”? Students will no longer see it.">@csrf @method('delete')<button class="danger">{{ Ui::icon('trash') }} Delete</button></form>
                </div>
            </details>
        @endif
    </header>

    <div class="ann-flags">
        @if ($new)<span class="ann-flag f-new">New</span>@endif
        @if ($a->pinned_at)<span class="ann-flag f-pin">{{ Ui::icon('pin') }} Pinned</span>@endif
        @if ($a->isImportant())<span class="ann-flag f-imp">{{ Ui::icon('alert') }} Important</span>@endif
        @if ($a->isScheduled())<span class="ann-flag f-sched">{{ Ui::icon('clock') }} Scheduled</span>@endif
        @if ($a->ai_generated){{ Ui::ai() }}@endif
    </div>

    <h2 class="ann-title"><a href="{{ route('announcements.show', $a) }}">{{ $a->title }}</a></h2>
    <div @class(['ann-body', 'is-clamped' => $long]) @if ($long) data-ann-clamp @endif>{{ Ui::text($a->body) }}</div>
    @if ($long)<a class="ann-more" href="{{ route('announcements.show', $a) }}" data-ann-more>Read more</a>@endif

    @if ($a->attachments->isNotEmpty())
        <div class="ann-files">
            @foreach ($a->attachments as $f)
                <span class="ann-file"><span class="file-ico k-{{ $f->kind() }}" aria-hidden="true">{{ strtoupper(\Illuminate\Support\Str::limit($f->ext(), 4, '')) ?: 'FILE' }}</span><a href="{{ $f->url() }}">{{ $f->name }}</a>
                    @include('partials.preview-button', ['type' => 'attachment', 'id' => $f->id, 'name' => $f->name])</span>
            @endforeach
        </div>
    @endif

    @if ($stat)
        <footer class="ann-foot">
            @php($pct = (int) round($stat['seen'] / $stat['of'] * 100))
            <span class="ann-seen" title="People who opened the Announcements page or this announcement">{{ Ui::icon('eye') }} Seen by <b>{{ $stat['seen'] }}</b> of {{ $stat['of'] }}</span>
            <span class="ann-seen-bar" role="img" aria-label="{{ $pct }}% have seen it"><i style="width:{{ min(100, $pct) }}%"></i></span>
            <a class="small" href="{{ route('announcements.show', $a) }}">Details</a>
        </footer>
    @endif
</article>
