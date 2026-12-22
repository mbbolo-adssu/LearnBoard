@use('App\Support\Ui')
{{-- The quiz player: one question at a time with big answer tiles, autosave, flags, a question map and a review screen.
     Without JavaScript every question shows on one page and the form still submits. --}}
@php($total = $questions->count())
@php($saved = $attempt->answers ?? [])
@php($instant = $quiz->feedback === 'instant')
<x-layouts.app :title="$quiz->title">
<div class="qp" data-quiz-player
     data-save-url="{{ $preview ? '' : route('quizzes.answer', [$course, $quiz, $attempt]) }}"
     data-instant="{{ $instant ? 1 : 0 }}" data-preview="{{ $preview ? 1 : 0 }}"
     data-key="lb-quiz-{{ $preview ? 'preview-'.$quiz->id : $attempt->id }}">
    <header class="qp-top">
        <a class="qp-exit" href="{{ route('quizzes.show', [$course, $quiz]) }}" @unless ($preview) data-exit title="Your answers are saved. {{ $attempt->deadline() ? 'The timer keeps running.' : '' }}" @endunless>← <span>{{ $preview ? 'Close preview' : 'Exit' }}</span></a>
        <div class="qp-title"><strong>{{ $quiz->title }}</strong><span>{{ $course->code }} · {{ $total }} {{ \Illuminate\Support\Str::plural('question', $total) }}</span></div>
        @if (! $preview && $attempt->deadline())
            <div class="qp-timer" data-deadline="{{ $attempt->deadline()->toIso8601String() }}" data-started="{{ $attempt->started_at->toIso8601String() }}" data-form="quiz-form" role="timer" aria-live="off" title="Time left">
                <svg viewBox="0 0 36 36" aria-hidden="true"><circle cx="18" cy="18" r="15.5" class="qp-ring-bg"/><circle cx="18" cy="18" r="15.5" class="qp-ring" pathLength="100"/></svg><span>–</span></div>
        @endif
        <button type="button" class="qp-mapbtn" data-map-toggle aria-expanded="false" aria-controls="qp-map"><span aria-hidden="true">▦</span> <span><span data-answered-count>0</span>/{{ $total }}</span></button>
    </header>
    <div class="qp-progress" aria-hidden="true"><span data-progress></span></div>
    @if ($preview)<div class="qp-banner">Preview: this is what students see. Answers are checked here so you can test the key, but nothing is saved.</div>@endif
    @if ($instant && ! $preview)<div class="qp-banner soft">Practice mode: you'll see right away if each answer is correct. Your first answer to each question counts.</div>@endif

    <nav id="qp-map" class="qp-map" aria-label="Questions" hidden>
        @foreach ($questions as $i => $q)<button type="button" data-goto="{{ $i }}" aria-label="Question {{ $i + 1 }}">{{ $i + 1 }}</button>@endforeach
        <button type="button" class="qp-map-review" data-goto="review">Review</button>
    </nav>

    <form id="quiz-form" method="post" action="{{ $preview ? '#' : route('quizzes.submit', [$course, $quiz, $attempt]) }}" @if ($preview) onsubmit="return false" @endif>@csrf
        @foreach ($questions as $i => $q)
            @php($given = $saved[$q->id] ?? null)
            @php($check = $checked[$q->id] ?? null)
            <section class="qp-q" data-q="{{ $q->id }}" data-index="{{ $i }}" data-type="{{ $q->type }}"
                     @if ($preview) data-key-answer="{{ $q->answer }}" @endif
                     @if ($check) data-locked="1" data-correct="{{ $check['correct'] ? 1 : 0 }}" data-answer="{{ $check['answer'] }}" @endif
                     aria-labelledby="qp-p{{ $q->id }}">
                <div class="qp-meta">
                    <span class="qp-num">Question {{ $i + 1 }} <span>of {{ $total }}</span></span>
                    <span class="qp-pts">{{ $q->points }} {{ \Illuminate\Support\Str::plural('pt', $q->points) }}</span>
                    <button type="button" class="qp-flag" data-flag aria-pressed="false" title="Flag to come back to it">⚑ <span>Flag</span></button>
                </div>
                <h2 class="qp-prompt" id="qp-p{{ $q->id }}">{{ Ui::text($q->prompt) }}</h2>
                @if ($q->type === 'short_answer')
                    <div class="qp-short">
                        <label for="a{{ $q->id }}" class="sr-only">Your answer</label>
                        <input id="a{{ $q->id }}" type="text" name="answers[{{ $q->id }}]" value="{{ $given }}" autocomplete="off" placeholder="Type your answer here" maxlength="1000">
                        @if ($instant || $preview)<button type="button" class="btn" data-check>Check</button>@endif
                    </div>
                @else
                    @php($opts = $attempt->optionsFor($q))
                    <div @class(['qp-options', 'two' => count($opts) <= 2 || count($opts) === 4, 'tf' => $q->type === 'true_false']) role="radiogroup" aria-labelledby="qp-p{{ $q->id }}">
                        @foreach ($opts as $j => $o)
                            <label class="qp-opt c{{ $j % 6 }}"><input type="radio" name="answers[{{ $q->id }}]" value="{{ $o }}" @checked($given === $o)>
                                <span class="qp-key" aria-hidden="true">{{ $q->type === 'true_false' ? ($o === 'True' ? '✓' : '✕') : chr(65 + $j) }}</span><span class="qp-text">{{ $o }}</span></label>
                        @endforeach
                    </div>
                @endif
                <div class="qp-feedback" role="status" aria-live="polite"></div>
            </section>
        @endforeach

        <section class="qp-review" data-review aria-labelledby="qp-review-h">
            <div class="qp-review-ico" aria-hidden="true">✓</div>
            <h2 id="qp-review-h">Ready to submit?</h2>
            <p class="muted" data-review-summary>Check your answers before you submit.</p>
            <div class="qp-review-lists">
                <div data-unanswered-box><h3>Not answered</h3><div class="qp-chips" data-unanswered></div></div>
                <div data-flagged-box><h3>Flagged</h3><div class="qp-chips" data-flagged></div></div>
            </div>
            @if ($preview)
                <a class="btn" href="{{ route('quizzes.show', [$course, $quiz]) }}">Close preview</a>
            @else
                <button class="btn btn-lg" data-submit>Submit answers</button>
            @endif
        </section>

        <footer class="qp-foot">
            <button type="button" class="btn btn-secondary" data-prev>← Previous</button>
            <span class="qp-saved" data-saved aria-live="polite"></span>
            <button type="button" class="btn" data-next>Next →</button>
        </footer>
        <noscript><button class="btn">Submit answers</button></noscript>
    </form>
    <p class="qp-keys small muted">Shortcuts: <span class="kbd">A</span>–<span class="kbd">F</span> or <span class="kbd">1</span>–<span class="kbd">6</span> to answer · <span class="kbd">←</span> <span class="kbd">→</span> to move · <span class="kbd">Enter</span> for the next question</p>
</div>
</x-layouts.app>
