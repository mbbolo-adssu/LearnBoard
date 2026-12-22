@use('App\Support\Ui')
<x-layouts.app :title="$lesson->title">
    @include('courses._nav')
    <div class="grid grid-main">
        <article class="card">
            <div class="small muted">{{ $lesson->module->title }}</div>
            <h2 style="font-size:1.4rem">{{ $lesson->title }}</h2>
            @if ($lesson->type === 'video' && $lesson->videoEmbedUrl())
                <div class="video"><iframe src="{{ $lesson->videoEmbedUrl() }}" title="{{ $lesson->title }}" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen loading="lazy" sandbox="allow-scripts allow-same-origin allow-presentation allow-popups"></iframe></div>
            @elseif ($lesson->type === 'video' && $lesson->url)
                <a class="video-link" href="{{ $lesson->url }}" target="_blank" rel="noopener noreferrer"><span class="vl-play" aria-hidden="true">▶</span><span><strong>Open video</strong><span class="small muted">{{ parse_url($lesson->url, PHP_URL_HOST) }}</span></span></a>
            @elseif ($lesson->type === 'embed' && $lesson->embedUrl())
                <div class="video"><iframe src="{{ $lesson->embedUrl() }}" title="{{ $lesson->title }}" allowfullscreen loading="lazy" sandbox="allow-scripts allow-same-origin allow-presentation allow-popups"></iframe></div>
            @endif
            @if ($lesson->body)<div class="lesson-body">{{ Ui::text($lesson->body) }}</div>@endif
            @if ($lesson->url && ! in_array($lesson->type, ['video', 'embed']))
                <p><a class="btn btn-secondary" href="{{ $lesson->url }}" target="_blank" rel="noopener noreferrer">Open link ↗</a></p>
            @endif
            @include('partials.attachments-list', ['attachments' => $lesson->attachments])
            @if ($manage && $lesson->attachments->isEmpty())<p class="small muted">No files yet. <a href="{{ route('lessons.edit', [$course, $lesson]) }}">Add slides, handouts or other files</a>.</p>@endif
            <hr>
            <div class="row between">
                <div>@if ($prev)<a href="{{ route('lessons.show', [$course, $prev]) }}">‹ {{ $prev->title }}</a>@endif</div>
                <div>@if ($next)<a href="{{ route('lessons.show', [$course, $next]) }}">{{ $next->title }} ›</a>@endif</div>
            </div>
        </article>
        <div>
            @if ($course->hasStudent(auth()->user()))
                <div class="card">
                    <form method="post" action="{{ route('lessons.complete', [$course, $lesson]) }}">@csrf<input type="hidden" name="_offline_label" value="{{ $course->code }}: {{ $lesson->title }} ({{ $done ? 'not done' : 'complete' }})">
                        @if ($done)
                            <p>{{ Ui::status('done') }}</p><input type="hidden" name="undo" value="1"><button class="btn btn-ghost btn-sm">Mark as not done</button>
                        @else
                            <button class="btn btn-teal" style="width:100%">Mark lesson complete</button>
                        @endif
                    </form>
                </div>
                <div class="card"><h3>Stuck?</h3><p class="small muted">Ask the course tutor. It answers from this course's lessons.</p><a class="btn btn-secondary btn-sm" href="{{ route('ai.tutor', $course) }}">✦ Ask the tutor</a></div>
            @endif
            @if ($manage)
                <div class="card"><h3>Lesson tools</h3>
                    <div class="actions">
                        <a class="btn btn-sm btn-secondary" href="{{ route('lessons.edit', [$course, $lesson]) }}">Edit</a>
                        <form method="post" action="{{ route('lessons.update', [$course, $lesson]) }}">@csrf @method('put')<input type="hidden" name="direction" value="up"><button class="btn btn-sm btn-ghost">Move up</button></form>
                        <form method="post" action="{{ route('lessons.update', [$course, $lesson]) }}">@csrf @method('put')<input type="hidden" name="direction" value="down"><button class="btn btn-sm btn-ghost">Move down</button></form>
                        <form method="post" action="{{ route('lessons.destroy', [$course, $lesson]) }}" data-confirm="Delete this lesson?">@csrf @method('delete')<button class="btn btn-sm btn-danger">Delete</button></form>
                    </div>
                    <p class="small muted" style="margin:.6rem 0 0">{{ $lesson->completions()->count() }} student(s) completed this lesson.</p></div>
            @endif
        </div>
    </div>
</x-layouts.app>
