@use('App\Support\Ui')
<x-layouts.app :title="$thread->title">
    @include('courses._nav')
    <div style="max-width:860px">
        <article class="card">
            <div class="card-head"><h2>{{ $thread->title }}</h2>
                <div class="actions">
                    @can('manage-course', $course)<form method="post" action="{{ route('discussions.pin', [$course, $thread]) }}">@csrf<button class="btn btn-sm btn-ghost">{{ $thread->pinned ? 'Unpin' : 'Pin' }}</button></form>@endcan
                    @if (auth()->user()->can('manage-course', $course) || $thread->user_id === auth()->id())
                        <form method="post" action="{{ route('discussions.destroy', [$course, $thread]) }}" data-confirm="Delete this thread?">@csrf @method('delete')<button class="btn btn-sm btn-ghost">Delete</button></form>
                    @endif
                </div></div>
            <div class="row small muted" style="margin-bottom:.6rem">{{ Ui::avatar($thread->author, 'sm') }} {{ $thread->author->name }} · {{ $thread->created_at->format('M j, g:i A') }}</div>
            <div>{{ Ui::text($thread->body) }}</div>
        </article>
        @foreach ($posts as $post)
            <div class="update" style="background:var(--white)">
                <div class="who">{{ Ui::avatar($post->author, 'sm') }}<strong>{{ $post->author->name }}</strong>@if ($post->author->isStaff())<span class="badge">{{ $post->author->roleLabel() }}</span>@endif<span class="muted">· {{ $post->created_at->diffForHumans() }}</span></div>
                <div>{{ Ui::text($post->body) }}</div>
                @foreach ($replies[$post->id] ?? [] as $reply)
                    <div class="update" style="margin:.6rem 0 0 1.5rem;background:var(--cloud)">
                        <div class="who">{{ Ui::avatar($reply->author, 'sm') }}<strong>{{ $reply->author->name }}</strong><span class="muted">· {{ $reply->created_at->diffForHumans() }}</span></div>
                        <div>{{ Ui::text($reply->body) }}</div></div>
                @endforeach
                @unless (auth()->user()->isParent())
                    <details style="margin-top:.4rem"><summary class="small" style="cursor:pointer">Reply</summary>
                        <form method="post" action="{{ route('discussions.reply', [$course, $thread]) }}" style="margin-top:.4rem">@csrf<input type="hidden" name="parent_id" value="{{ $post->id }}">
                            <label class="sr-only" for="r{{ $post->id }}">Reply</label><textarea id="r{{ $post->id }}" name="body" rows="2" required></textarea><button class="btn btn-sm" style="margin-top:.4rem">Reply</button></form></details>
                @endunless
            </div>
        @endforeach
        @unless (auth()->user()->isParent())
            <form class="card" method="post" action="{{ route('discussions.reply', [$course, $thread]) }}">@csrf
                <label for="reply">Add to the discussion</label><textarea id="reply" name="body" required></textarea>
                <button class="btn" style="margin-top:.6rem">Post reply</button></form>
        @endunless
    </div>
</x-layouts.app>
