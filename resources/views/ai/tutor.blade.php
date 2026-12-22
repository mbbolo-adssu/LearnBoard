@use('App\Support\Ui')
<x-layouts.app :title="'Tutor · '.$course->code">
    @include('courses._nav')
    <div class="grid grid-main">
        <div class="card">
            <div class="card-head"><h2>✦ Course tutor</h2>
                @if ($history)<form method="post" action="{{ route('ai.reset', $course) }}">@csrf @method('delete')<button class="btn btn-sm btn-ghost">New conversation</button></form>@endif</div>
            @if ($needsConsent)
                <div class="empty"><strong>The tutor needs your consent first.</strong>Your questions are sent to an AI provider outside the Philippines, with emails and phone numbers removed.
                    @if (auth()->user()->is_minor) Because you are under 18, your parent or guardian can turn this on from their Privacy center.
                    @else <a href="{{ route('privacy.center') }}">Turn on AI features in your Privacy center</a>. @endif</div>
            @elseif (! $available)
                <div class="empty"><strong>The tutor is off for this course.</strong>An administrator or your instructor can turn AI features on.</div>
            @else
                <div class="chat" aria-live="polite">
                    @forelse ($history as $m)
                        <div class="msg {{ $m['role'] }}">@if ($m['role'] === 'assistant')<div style="margin-bottom:.3rem">{{ Ui::ai() }}</div>@endif{{ Ui::text($m['content']) }}</div>
                    @empty
                        <div class="empty"><strong>Ask anything about this course.</strong>The tutor answers from this course's lessons and assignment briefs. It explains and gives hints; it won't do graded work for you.</div>
                    @endforelse
                </div>
                <form method="post" action="{{ route('ai.ask', $course) }}" style="margin-top:1rem">@csrf
                    <label for="question" class="sr-only">Your question</label>
                    <textarea id="question" name="question" rows="3" required maxlength="2000" placeholder="e.g. Can you explain the difference between merge sort and quicksort?">{{ old('question') }}</textarea>
                    <div class="row between" style="margin-top:.5rem"><span class="small muted">AI can make mistakes. Check important answers with your instructor.</span><button class="btn">Ask</button></div>
                </form>
            @endif
        </div>
        <div class="card"><h3>How it works</h3>
            <ul class="small" style="padding-left:1.1rem">
                <li>Answers come only from this course's materials.</li>
                <li>Emails and phone numbers are removed before anything is sent to the AI service.</li>
                <li>Questions are logged so the school can review AI use.</li>
                <li>The AI provider does not train on this data.</li>
            </ul></div>
    </div>
</x-layouts.app>
