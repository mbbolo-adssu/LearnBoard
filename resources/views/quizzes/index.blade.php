@use('App\Support\Ui')
<x-layouts.app :title="'Quizzes · '.$course->code">
    @include('courses._nav')
    @php($termOf = fn ($q) => $q->term ?? ($q->due_at ? $course->termOf(null, $q->due_at) : null))
    @php($groups = $course->usesTerms() ? collect([
        ['Midterm', $quizzes->filter(fn ($q) => $termOf($q) === 'midterm')],
        ['Final term', $quizzes->filter(fn ($q) => $termOf($q) === 'final')],
        ['No term yet', $quizzes->filter(fn ($q) => $termOf($q) === null)],
    ]) : collect([['Quizzes and exams', $quizzes]]))

    <div class="qz-head">
        <div><h2>Quizzes and exams</h2>
            <p class="muted small" style="margin:0">{{ $quizzes->count() }} {{ \Illuminate\Support\Str::plural('assessment', $quizzes->count()) }}@if ($manage) · {{ $quizzes->where('published', false)->count() }} {{ "draft" }}@endif</p></div>
        @if ($manage)<button type="button" class="btn" data-toggle-new aria-expanded="{{ $errors->any() ? 'true' : 'false' }}" aria-controls="new-quiz">+ New quiz</button>@endif
    </div>

    @if ($manage)
        <form id="new-quiz" class="card qz-new" method="post" action="{{ route('quizzes.store', $course) }}" @unless ($errors->any()) hidden @endunless>@csrf
            <div class="card-head"><h3>New quiz</h3><button type="button" class="btn btn-sm btn-ghost" data-toggle-new>Cancel</button></div>
            <div class="form-row">
                <div class="field" style="grid-column:span 2"><label for="title">Title</label><input id="title" type="text" name="title" value="{{ old('title') }}" required placeholder="Quiz 3: Networks and the Internet"></div>
                <div class="field"><label for="qcat">Counts as</label><select id="qcat" name="category">@foreach (\App\Models\Quiz::CATEGORIES as $k => $v)<option value="{{ $k }}" @selected(old('category', 'quiz') === $k)>{{ $v }}</option>@endforeach</select></div>
                @include('partials.term-select', ['id' => 'qterm', 'value' => old('term')])
            </div>
            <div class="form-row">
                <div class="field"><label for="tl">Time limit (minutes)</label><input id="tl" type="number" name="time_limit_minutes" min="1" max="600" value="{{ old('time_limit_minutes') }}" placeholder="No limit"></div>
                <div class="field"><label for="ma">Attempts allowed</label><input id="ma" type="number" name="max_attempts" value="{{ old('max_attempts', 1) }}" min="1" max="20" required></div>
                <div class="field"><label for="due">Closes</label><input id="due" type="datetime-local" name="due_at" value="{{ old('due_at') }}" min="{{ \App\Support\Deadline::min() }}" data-min-now="1"></div>
                <div class="field"><label for="fb">Show answers</label><select id="fb" name="feedback">@foreach (\App\Models\Quiz::FEEDBACK as $k => $v)<option value="{{ $k }}" @selected(old('feedback', 'after_submit') === $k)>{{ $v }}</option>@endforeach</select></div>
            </div>
            <div class="row" style="margin-bottom:1rem"><label class="check"><input type="checkbox" name="shuffle_questions" value="1"> Shuffle question order</label><label class="check"><input type="checkbox" name="shuffle_options" value="1"> Shuffle choices</label></div>
            <button class="btn">Create and add questions</button>
        </form>
    @endif

    @if ($quizzes->isEmpty())
        <div class="card empty qz-empty"><div class="qz-empty-ico" aria-hidden="true">?</div><strong>No quizzes yet.</strong>{{ $manage ? 'Create one with “New quiz”, then add questions or draft them with AI.' : 'Your instructor has not posted any quizzes.' }}</div>
    @endif

    @foreach ($groups as [$label, $list])
        @continue($list->isEmpty())
        @if ($groups->count() > 1)<h3 class="qz-group">{{ $label }} <span class="count-pill">{{ $list->count() }}</span></h3>@endif
        <div class="qz-grid">
            @foreach ($list as $q)
                @php($b = $best[$q->id] ?? null)
                @php($pct = $b?->percent())
                @php($left = $q->max_attempts - ($used[$q->id] ?? 0))
                @php($state = ! $q->published ? 'draft' : ($q->isOpen() ? 'open' : 'closed'))
                <article @class(['qz-card', 'is-exam' => $q->category === 'exam', 'is-draft' => $state === 'draft'])>
                    <div class="qz-card-top">
                        <span class="qz-kind">{{ \App\Models\Quiz::CATEGORIES[$q->category] ?? 'Quiz' }}@if ($q->term) · {{ \App\Models\Course::TERMS[$q->term] }}@endif</span>
                        @if ($manage)
                            <span @class(['qz-state', $state])>{{ ['draft' => 'Draft', 'open' => 'Open', 'closed' => 'Closed'][$state] }}</span>
                        @elseif ($pct !== null)
                            <span class="qz-ring sm" style="--p:{{ $pct }}" title="Your best: {{ $pct }}%"><b>{{ round($pct) }}</b></span>
                        @endif
                    </div>
                    <h4><a class="stretch" href="{{ route('quizzes.show', [$course, $q]) }}">{{ $q->title }}</a></h4>
                    <div class="qz-facts">
                        <span>{{ $q->questions_count }} {{ \Illuminate\Support\Str::plural('question', $q->questions_count) }}</span>
                        <span>{{ $q->time_limit_minutes ? $q->time_limit_minutes.' min' : 'Untimed' }}</span>
                        <span>{{ (int) $q->questions_sum_points }} pts</span>
                    </div>
                    <div class="qz-due">@if ($q->due_at){{ Ui::due($q->due_at, $pct !== null) }}@else<span class="muted small">No closing date</span>@endif</div>
                    <div class="qz-foot">
                        @if ($manage)
                            @php($s = $stats[$q->id] ?? null)
                            <span class="small muted">{{ $s['students'] ?? 0 }}/{{ $enrolled }} took it @if ($s) · avg <strong>{{ $s['avg'] }}%</strong>@endif</span>
                        @elseif ($pct !== null)
                            <span class="small">Best <strong>{{ Ui::score($b->score) }}/{{ Ui::score($b->max_score) }}</strong></span>
                            @if ($q->isOpen() && $left > 0)<span class="qz-cta">Retake →</span>@endif
                        @elseif ($q->isOpen())
                            <span class="small muted">{{ $left }} {{ \Illuminate\Support\Str::plural('attempt', $left) }} left</span><span class="qz-cta">Start →</span>
                        @else
                            <span class="small muted">Closed · not taken</span>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
    @endforeach
</x-layouts.app>
