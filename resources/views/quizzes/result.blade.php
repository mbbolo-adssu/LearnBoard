@use('App\Support\Ui')
{{-- A submitted attempt: score ring, counts, time, and the answer review (when the quiz shows answers). --}}
@php($pct = (float) ($attempt->percent() ?? 0))
@php($pass = \App\Support\Grades::rawPassingPercent())
@php($tier = $pct >= 90 ? 'top' : ($pct >= $pass ? 'pass' : 'low'))
@php($answers = $attempt->answers ?? [])
<x-layouts.app :title="$quiz->title.' · result'">
    @include('courses._nav')
    <div class="qr">
        <section @class(['qr-hero', $tier])>
            @if ($tier === 'top')<div class="qr-confetti" aria-hidden="true">@for ($i = 0; $i < 18; $i++)<i style="--i:{{ $i }}"></i>@endfor</div>@endif
            <div class="qz-ring xl" style="--p:{{ $pct }}" role="img" aria-label="Score {{ $pct }} percent"><b>{{ rtrim(rtrim(number_format($pct, 1), '0'), '.') }}<small>%</small></b></div>
            <div class="qr-text">
                <div class="qr-eyebrow">{{ $quiz->title }}@if ($manage) · {{ $attempt->user->name }}@endif</div>
                <h2>{{ $manage ? Ui::score($attempt->score).' / '.Ui::score($attempt->max_score).' points' : ['top' => 'Outstanding work!', 'pass' => 'Nice, you passed!', 'low' => 'Keep going. You can do this.'][$tier] }}</h2>
                <p class="muted">@unless ($manage){{ Ui::score($attempt->score) }} of {{ Ui::score($attempt->max_score) }} points · @endunless submitted {{ $attempt->submitted_at->format('D, M j · g:i A') }}</p>
                <div class="qr-stats">
                    <span class="ok"><b>{{ $counts['correct'] }}</b> correct</span>
                    <span class="bad"><b>{{ $counts['wrong'] }}</b> wrong</span>
                    @if ($counts['blank'])<span class="blank"><b>{{ $counts['blank'] }}</b> blank</span>@endif
                    @if ($attempt->duration())<span class="time"><b>{{ $attempt->duration() }}</b> time</span>@endif
                </div>
                <div class="actions">
                    <a class="btn btn-secondary" href="{{ route('quizzes.show', [$course, $quiz]) }}">Back to quiz</a>
                    @if ($canRetry)<form method="post" action="{{ route('quizzes.start', [$course, $quiz]) }}">@csrf<button class="btn">Try again</button></form>@endif
                </div>
            </div>
        </section>

        @if ($reveal)
            <h3 class="qr-h">Review your answers</h3>
            <div class="qr-filter seg" role="tablist" aria-label="Show">
                <button type="button" class="active" data-qr-filter="all">All {{ $questions->count() }}</button>
                <button type="button" data-qr-filter="wrong">Wrong or blank {{ $counts['wrong'] + $counts['blank'] }}</button>
                <button type="button" data-qr-filter="ok">Correct {{ $counts['correct'] }}</button>
            </div>
            @foreach ($questions as $i => $q)
                @php($given = $answers[$q->id] ?? null)
                @php($ok = $q->isCorrect($given))
                <article @class(['qr-q', 'ok' => $ok, 'bad' => ! $ok && filled($given), 'blank' => blank($given)]) data-state="{{ $ok ? 'ok' : 'wrong' }}">
                    <div class="qr-q-head"><span class="qr-badge" aria-hidden="true">{{ $ok ? '✓' : (blank($given) ? '–' : '✕') }}</span>
                        <strong>{{ $i + 1 }}. {{ $q->prompt }}</strong><span class="qr-pts">{{ $ok ? $q->points : 0 }}/{{ $q->points }} pt</span></div>
                    @if ($q->type === 'short_answer')
                        <div class="qr-short"><div><span>Your answer</span><b @class(['is-wrong' => ! $ok])>{{ filled($given) ? $given : 'No answer' }}</b></div>
                            @unless ($ok)<div><span>Accepted</span><b class="is-right">{{ $q->answerLabel() }}</b></div>@endunless</div>
                    @else
                        <ul class="qr-opts">
                            @foreach ($attempt->optionsFor($q) as $o)
                                <li @class(['is-right' => $o === $q->answer, 'is-picked' => $o === $given, 'is-wrong' => $o === $given && ! $ok])>
                                    <span>{{ $o }}</span>@if ($o === $given)<em>{{ $manage ? 'Their answer' : 'Your answer' }}</em>@elseif ($o === $q->answer)<em>Correct answer</em>@endif</li>
                            @endforeach
                        </ul>
                    @endif
                </article>
            @endforeach
        @else
            <div class="card qr-hidden"><strong>Answers are hidden for now.</strong>
                <p class="muted" style="margin:0">Your teacher shows the correct answers {{ $quiz->due_at ? 'after the quiz closes on '.$quiz->due_at->format('M j, g:i A') : 'once you have used all your attempts' }}.</p></div>
        @endif
    </div>
</x-layouts.app>
