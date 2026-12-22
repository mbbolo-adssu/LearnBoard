<x-layouts.app :title="'Discussion · '.$course->code">
    @include('courses._nav')
    <div class="grid grid-main">
        <div class="card">
            <h2>Threads</h2>
            @forelse ($threads as $t)
                @if ($loop->first)<ul class="list">@endif
                <li><div>@if ($t->pinned)<span class="badge badge-coral">Pinned</span> @endif<a href="{{ route('discussions.show', [$course, $t]) }}"><strong>{{ $t->title }}</strong></a>
                    <div class="small muted">{{ $t->author->name }} · {{ $t->updated_at->diffForHumans() }}</div></div><span class="small muted nowrap">{{ $t->posts_count }} {{ \Illuminate\Support\Str::plural('reply', $t->posts_count) }}</span></li>
                @if ($loop->last)</ul>@endif
            @empty
                <div class="empty"><strong>No threads yet.</strong>Start the conversation.</div>
            @endforelse
            {{ $threads->links() }}
        </div>
        @unless (auth()->user()->isParent())
            <form class="card" method="post" action="{{ route('discussions.store', $course) }}">@csrf
                <h3>New thread</h3>
                <div class="field"><label for="t_title">Title</label><input id="t_title" type="text" name="title" required maxlength="200"></div>
                <div class="field"><label for="t_body">Message</label><textarea id="t_body" name="body" required></textarea><div class="hint">Type @ and a name to mention someone, e.g. @Ana Cruz</div></div>
                <button class="btn">Post</button>
            </form>
        @endunless
    </div>
</x-layouts.app>
