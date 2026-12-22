@use('App\Support\Ui')
<x-layouts.app :title="$quiz->title">
    @include('courses._nav')
    @php($points = $quiz->questions->sum('points'))
    <div class="qz-title">
        <div>
            <div class="qz-kind">{{ \App\Models\Quiz::CATEGORIES[$quiz->category] ?? 'Quiz' }}@if ($quiz->term) · {{ \App\Models\Course::TERMS[$quiz->term] }}@endif
                @if ($manage)<span @class(['qz-state', ! $quiz->published ? 'draft' : ($quiz->isOpen() ? 'open' : 'closed')])>{{ ! $quiz->published ? 'Draft' : ($quiz->isOpen() ? 'Open' : 'Closed') }}</span>@endif</div>
            <h2>{{ $quiz->title }}</h2>
        </div>
        @if ($manage)
            <div class="actions">
                @if ($quiz->questions->isNotEmpty())<a class="btn btn-secondary" href="{{ route('quizzes.preview', [$course, $quiz]) }}">▶ Preview</a>@endif
                <form method="post" action="{{ route('quizzes.update', [$course, $quiz]) }}">@csrf @method('put')<input type="hidden" name="publish" value="{{ $quiz->published ? 0 : 1 }}">
                    <button class="btn {{ $quiz->published ? 'btn-secondary' : '' }}">{{ $quiz->published ? 'Unpublish' : 'Publish and notify' }}</button></form>
                <details class="dd"><summary class="icon-btn" aria-label="More">{{ Ui::icon('dots') }}</summary>
                    <div class="dd-panel user-menu" style="width:200px"><form method="post" action="{{ route('quizzes.destroy', [$course, $quiz]) }}" data-confirm="Move this quiz to the trash?">@csrf @method('delete')<button class="danger-item">Delete quiz</button></form></div></details>
            </div>
        @endif
    </div>
    @error('quiz')<div class="flash flash-err">{{ $message }}</div>@enderror

    @if ($manage)
        @php($an = $analytics)
        <nav class="qz-tabs" data-qz-tabs aria-label="Quiz sections">
            <a href="#questions" data-tab="questions">Questions <span class="count-pill">{{ $quiz->questions->count() }}</span></a>
            <a href="#results" data-tab="results">Results <span class="count-pill">{{ $an['students'] }}</span></a>
            <a href="#settings" data-tab="settings">Settings</a>
        </nav>

        {{-- Questions --}}
        <section class="qz-panel" id="questions" data-panel="questions">
            <div class="grid grid-main">
                <div>
                    <div class="qz-summary small muted">{{ $quiz->questions->count() }} {{ \Illuminate\Support\Str::plural('question', $quiz->questions->count()) }} · {{ $points }} points · {{ $quiz->time_limit_minutes ? $quiz->time_limit_minutes.' minutes' : 'untimed' }} · {{ $quiz->max_attempts }} {{ \Illuminate\Support\Str::plural('attempt', $quiz->max_attempts) }}</div>
                    @forelse ($quiz->questions as $q)
                        <article class="qz-q" id="q{{ $q->id }}">
                            <div class="qz-q-head">
                                <span class="qz-q-num">{{ $loop->iteration }}</span>
                                <span class="badge badge-gray">{{ \App\Models\QuizQuestion::TYPES[$q->type] }}</span>
                                <span class="badge">{{ $q->points }} pt</span>
                                @if ($q->ai_generated){{ Ui::ai() }}@endif
                                <span class="grow"></span>
                                @unless ($loop->first)<form method="post" action="{{ route('quizzes.questions.update', [$course, $quiz, $q]) }}">@csrf @method('put')<input type="hidden" name="direction" value="up"><button class="icon-btn sm" aria-label="Move up">↑</button></form>@endunless
                                @unless ($loop->last)<form method="post" action="{{ route('quizzes.questions.update', [$course, $quiz, $q]) }}">@csrf @method('put')<input type="hidden" name="direction" value="down"><button class="icon-btn sm" aria-label="Move down">↓</button></form>@endunless
                                <form method="post" action="{{ route('quizzes.questions.destroy', [$course, $quiz, $q]) }}" data-confirm="Remove this question?">@csrf @method('delete')<button class="icon-btn sm" aria-label="Remove question" title="Remove">✕</button></form>
                            </div>
                            <p class="qz-q-prompt">{{ $q->prompt }}</p>
                            @if ($q->options)
                                <div class="qz-q-opts">@foreach ($q->options as $j => $o)<span @class(['is-right' => $o === $q->answer])><b>{{ $q->type === 'true_false' ? '' : chr(65 + $j) }}</b>{{ $o }}</span>@endforeach</div>
                            @else
                                <div class="qz-q-opts"><span class="is-right"><b>✓</b>{{ $q->answerLabel() }}</span></div>
                            @endif
                            <details class="qz-q-edit"><summary>Edit question</summary>@include('quizzes._builder', ['question' => $q])</details>
                        </article>
                    @empty
                        <div class="card empty"><strong>No questions yet.</strong>Add the first one with the builder{{ $aiReady && $lessons->isNotEmpty() ? ', or draft some with AI from your lessons' : '' }}.</div>
                    @endforelse
                </div>
                <div class="qz-side">
                    <div class="card"><h3>Add a question</h3>@include('quizzes._builder', ['question' => null])</div>
                    @if ($aiReady && $lessons->isNotEmpty())
                        <form class="card" method="post" action="{{ route('ai.quiz', [$course, $quiz]) }}">@csrf
                            <h3>✦ Draft questions with AI</h3>
                            <p class="small muted">AI writes questions and answer keys from the lessons you pick. The quiz goes back to draft so you can review every question first.</p>
                            @error('ai')<div class="error">{{ $message }}</div>@enderror
                            <div class="field"><label for="ai_l">Lessons</label><select id="ai_l" name="lesson_ids[]" multiple size="5" required>@foreach ($lessons as $l)<option value="{{ $l->id }}">{{ $l->title }}</option>@endforeach</select></div>
                            <div class="field"><label for="ai_n">How many</label><input id="ai_n" type="number" name="count" value="5" min="1" max="20"></div>
                            <div class="field"><span style="font-weight:600;font-size:.9rem">Types</span>
                                <label class="check"><input type="checkbox" name="types[]" value="multiple_choice" checked> Multiple choice</label>
                                <label class="check"><input type="checkbox" name="types[]" value="true_false"> True / false</label>
                                <label class="check"><input type="checkbox" name="types[]" value="short_answer"> Short answer</label></div>
                            <button class="btn btn-secondary">Draft questions</button>
                        </form>
                    @endif
                </div>
            </div>
        </section>

        {{-- Results --}}
        <section class="qz-panel" id="results" data-panel="results">
            @if ($an['students'] === 0)
                <div class="card empty"><strong>No results yet.</strong>{{ $quiz->published ? 'Results appear here as students submit.' : 'Publish the quiz so students can take it.' }}</div>
            @else
                <div class="kpis">
                    <div class="kpi"><span class="kpi-n">{{ $an['students'] }}<small class="muted" style="font-size:.9rem">/{{ $an['enrolled'] }}</small></span><span class="kpi-l">Students took it</span><span class="kpi-h">{{ $an['enrolled'] ? round($an['students'] / $an['enrolled'] * 100) : 0 }}% of the class</span></div>
                    <div class="kpi"><span class="kpi-n">{{ $an['avg'] }}%</span><span class="kpi-l">Class average</span><span class="kpi-h">Median {{ $an['median'] }}% · best attempt each</span></div>
                    <div @class(['kpi', 'good' => $an['passRate'] >= 75, 'warn' => $an['passRate'] < 75 && $an['passRate'] >= 50, 'bad' => $an['passRate'] < 50])><span class="kpi-n">{{ $an['passRate'] }}%</span><span class="kpi-l">Passed</span><span class="kpi-h">Scored {{ rtrim(rtrim(number_format($an['pass'], 1), '0'), '.') }}% or more</span></div>
                    <div class="kpi"><span class="kpi-n">{{ round($an['high']) }}<small class="muted" style="font-size:.9rem">–{{ round($an['low']) }}</small></span><span class="kpi-l">Highest – lowest %</span><span class="kpi-h">@if ($an['avgTime'])Average time {{ $an['avgTime'] }}@endif</span></div>
                </div>
                <div class="grid grid-main">
                    <div>
                        <div class="card"><div class="card-head"><h3>How each question went</h3><span class="small muted">% who got it right</span></div>
                            @foreach ($an['questions'] as $i => $row)
                                @php($c = $row['correct'] ?? 0)
                                <div class="qa-row">
                                    <span class="qz-q-num">{{ $i + 1 }}</span>
                                    <div class="grow"><div class="qa-prompt">{{ \Illuminate\Support\Str::limit($row['question']->prompt, 110) }}</div>
                                        <div class="qa-bar"><span style="width:{{ $c }}%" @class(['low' => $c < 50, 'mid' => $c >= 50 && $c < 75])></span></div>
                                        @if ($row['commonWrong'])<div class="small muted">Most common wrong answer: “{{ \Illuminate\Support\Str::limit($row['commonWrong'][0], 60) }}” ({{ $row['commonWrong'][1] }})</div>@endif</div>
                                    <b @class(['qa-pct', 'low' => $c < 50, 'mid' => $c >= 50 && $c < 75])>{{ $c }}%</b>
                                </div>
                            @endforeach
                        </div>
                        <div class="card"><h3>Students</h3>
                            <div class="table-wrap"><table class="table"><thead><tr><th>Student</th><th>Submitted</th><th>Time</th><th class="num">Score</th><th class="num">%</th><th></th></tr></thead><tbody>
                                @foreach ($attempts as $a)
                                    <tr><td>{{ $a->user->name }}</td><td class="small">{{ $a->submitted_at->format('M j, g:i A') }}</td><td class="small">{{ $a->duration() ?? '–' }}</td>
                                        <td class="num">{{ Ui::score($a->score) }}/{{ Ui::score($a->max_score) }}</td><td @class(['num', 'grade-fail' => ! \App\Support\Grades::passesRaw($a->percent())])><strong>{{ $a->percent() }}%</strong></td>
                                        <td class="right"><a class="btn btn-sm btn-ghost" href="{{ route('quizzes.attempt', [$course, $quiz, $a]) }}">View</a></td></tr>
                                @endforeach
                            </tbody></table></div>
                        </div>
                    </div>
                    <div>
                        <div class="card"><h3>Score spread</h3>
                            @php($maxBand = max(1, collect($an['bands'])->max('count')))
                            <div class="qa-bands">@foreach ($an['bands'] as $b)
                                <div class="qa-band"><span @class(['qa-band-bar', 'fail' => $b['fail']]) style="height:{{ round($b['count'] / $maxBand * 100) }}%"><b>{{ $b['count'] }}</b></span><span class="small muted">{{ $b['label'] }}</span></div>
                            @endforeach</div>
                            <p class="small muted" style="margin:.6rem 0 0">Red bars are below the {{ rtrim(rtrim(number_format($an['pass'], 1), '0'), '.') }}% passing mark.</p>
                        </div>
                        @if ($an['hardest']->isNotEmpty())
                            <div class="card"><h3>Re-teach these</h3><p class="small muted">The questions the class found hardest.</p>
                                @foreach ($an['hardest'] as $h)
                                    <div class="qa-hard"><b @class(['qa-pct', 'low' => $h['correct'] < 50, 'mid' => $h['correct'] >= 50 && $h['correct'] < 75])>{{ $h['correct'] }}%</b><span>{{ \Illuminate\Support\Str::limit($h['question']->prompt, 90) }}</span></div>
                                @endforeach</div>
                        @endif
                    </div>
                </div>
            @endif
        </section>

        {{-- Settings --}}
        <section class="qz-panel" id="settings" data-panel="settings">
            <form class="card" method="post" enctype="multipart/form-data" action="{{ route('quizzes.update', [$course, $quiz]) }}" style="max-width:860px">@csrf @method('put')
                <div class="field"><label for="s_title">Title</label><input id="s_title" type="text" name="title" value="{{ $quiz->title }}" required></div>
                <div class="field"><label for="s_desc">Instructions for students</label><textarea id="s_desc" name="description" rows="3">{{ $quiz->description }}</textarea></div>
                <div class="form-row">
                    <div class="field"><label for="s_tl">Time limit (minutes)</label><input id="s_tl" type="number" name="time_limit_minutes" value="{{ $quiz->time_limit_minutes }}" min="1" max="600" placeholder="No limit"></div>
                    <div class="field"><label for="s_ma">Attempts allowed</label><input id="s_ma" type="number" name="max_attempts" value="{{ $quiz->max_attempts }}" min="1" max="20"></div>
                    <div class="field"><label for="s_due">Closes</label><input id="s_due" type="datetime-local" name="due_at" min="{{ \App\Support\Deadline::min($quiz->due_at) }}" data-min-now="{{ $quiz->due_at?->isPast() ? 0 : 1 }}" value="{{ $quiz->due_at?->format('Y-m-d\TH:i') }}"></div>
                </div>
                <div class="form-row">
                    <div class="field"><label for="s_cat">Counts as</label><select id="s_cat" name="category">@foreach (\App\Models\Quiz::CATEGORIES as $k => $v)<option value="{{ $k }}" @selected($quiz->category === $k)>{{ $v }}</option>@endforeach</select></div>
                    @include('partials.term-select', ['id' => 's_term', 'value' => $quiz->term])
                    <div class="field"><label for="s_fb">Show correct answers</label><select id="s_fb" name="feedback">@foreach (\App\Models\Quiz::FEEDBACK as $k => $v)<option value="{{ $k }}" @selected($quiz->feedback === $k)>{{ $v }}</option>@endforeach</select>
                        <div class="hint">For exams with retakes, “only after the quiz closes” keeps answers from spreading.</div></div>
                </div>
                <div class="row" style="margin-bottom:1rem"><label class="check"><input type="checkbox" name="shuffle_questions" value="1" @checked($quiz->shuffle_questions)> Shuffle question order for each student</label>
                    <label class="check"><input type="checkbox" name="shuffle_options" value="1" @checked($quiz->shuffle_options)> Shuffle choices for each student</label></div>
                @include('partials.attachments-field', ['model' => $quiz, 'library' => $library ?? collect()])
                <button class="btn">Save settings</button>
            </form>
        </section>
    @else
        {{-- Student start page --}}
        @php($done = $myAttempts->whereNotNull('submitted_at'))
        @php($open = $myAttempts->firstWhere('submitted_at', null))
        @php($used = $myAttempts->count())
        @php($best = $done->sortByDesc('score')->first())
        @php($canStart = $used < $quiz->max_attempts && $quiz->isOpen())
        <div class="grid grid-main">
            <div>
                <section class="card qz-start">
                    @if ($quiz->description)<div class="qz-start-desc">{{ Ui::text($quiz->description) }}</div>@endif
                    <div class="qz-stats">
                        <div><b>{{ $quiz->questions->count() }}</b><span>Questions</span></div>
                        <div><b>{{ $points }}</b><span>Points</span></div>
                        <div><b>{{ $quiz->time_limit_minutes ? $quiz->time_limit_minutes.'′' : '∞' }}</b><span>{{ $quiz->time_limit_minutes ? 'Minutes' : 'No time limit' }}</span></div>
                        <div><b>{{ max(0, $quiz->max_attempts - $used) }}</b><span>{{ \Illuminate\Support\Str::plural('Attempt', max(0, $quiz->max_attempts - $used)) }} left</span></div>
                    </div>
                    @if ($quiz->due_at)<p class="qz-closes">Closes {{ Ui::due($quiz->due_at, $done->isNotEmpty()) }}</p>@endif
                    <ul class="qz-rules">
                        <li>One question at a time. Jump around with the question map and flag ones to come back to.</li>
                        <li>Your answers save as you go, so a lost connection won't lose them.</li>
                        @if ($quiz->time_limit_minutes)<li>The {{ $quiz->time_limit_minutes }}-minute timer starts when you press Start and keeps running if you leave. At zero your saved answers are submitted.</li>@endif
                        @if ($quiz->feedback === 'instant')<li>Practice mode: you'll see if each answer is right straight away.</li>@endif
                        @if ($quiz->feedback === 'after_close')<li>Correct answers are shown after the quiz closes.</li>@endif
                    </ul>
                    @include('partials.attachments-list', ['attachments' => $quiz->attachments])
                    @if (auth()->user()->isStudent())
                        <div class="qz-start-cta">
                            @if ($open)
                                <form method="post" action="{{ route('quizzes.start', [$course, $quiz]) }}">@csrf<button class="btn btn-lg">Continue your attempt →</button></form>
                            @elseif ($canStart)
                                <form method="post" action="{{ route('quizzes.start', [$course, $quiz]) }}" data-confirm="{{ $quiz->time_limit_minutes ? 'The '.$quiz->time_limit_minutes.'-minute timer starts now. Ready?' : 'Start the quiz?' }}">@csrf
                                    <button class="btn btn-lg">{{ $used ? 'Try again' : 'Start quiz' }} →</button></form>
                            @else
                                <p class="muted" style="margin:0">{{ $used >= $quiz->max_attempts ? 'You have used all your attempts.' : 'This quiz is closed.' }}</p>
                            @endif
                        </div>
                    @endif
                </section>
            </div>
            <div>
                <div class="card qz-best">
                    <h3>Your results</h3>
                    @if ($best)
                        <div class="qz-best-top"><span class="qz-ring lg" style="--p:{{ $best->percent() }}"><b>{{ round($best->percent()) }}<small>%</small></b></span>
                            <div><div class="small muted">Best score</div><strong>{{ Ui::score($best->score) }} / {{ Ui::score($best->max_score) }}</strong></div></div>
                        @foreach ($done as $a)
                            <a class="qz-att" href="{{ route('quizzes.attempt', [$course, $quiz, $a]) }}"><span>Attempt {{ $used - $loop->index - ($open ? 1 : 0) }}<small>{{ $a->submitted_at->format('M j, g:i A') }}</small></span>
                                <span class="qz-att-bar"><i style="width:{{ $a->percent() }}%"></i></span><b>{{ round($a->percent()) }}%</b></a>
                        @endforeach
                    @else
                        <p class="small muted">No attempts yet. Your score shows here after you submit.</p>
                    @endif
                </div>
            </div>
        </div>
    @endif
</x-layouts.app>
