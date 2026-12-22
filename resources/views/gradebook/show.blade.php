@use('App\Support\Ui')
@use('App\Support\Grades')
<x-layouts.app :title="'Grades · '.$course->code">
    @include('courses._nav')
    @if ($course->grades_locked_at)<div class="flash flash-ok">Final grades were locked on {{ $course->grades_locked_at->format('M j, Y') }}.</div>@endif
    <div class="card">
        <div class="card-head"><h2>Gradebook</h2>
            <div class="actions">
                @if ($manage)<a class="btn btn-sm btn-secondary" href="{{ route('class-record.show', $course) }}">Class record</a><a class="btn btn-sm" href="{{ route('grade-sheet.show', $course) }}">Grade sheet</a><a class="btn btn-sm btn-secondary" href="{{ route('gradebook.export', $course) }}">Export CSV</a>@endif
                <button type="button" class="btn btn-sm btn-ghost" onclick="window.print()">Print / PDF</button>
                @if (auth()->user()->isAdmin())
                    <form method="post" action="{{ route('gradebook.lock', $course) }}" data-confirm="{{ $course->grades_locked_at ? 'Unlock grades?' : 'Lock final grades? Instructors will no longer be able to change them.' }}">@csrf<button class="btn btn-sm {{ $course->grades_locked_at ? 'btn-secondary' : 'btn-coral' }}">{{ $course->grades_locked_at ? 'Unlock grades' : 'Lock final grades' }}</button></form>
                @endif
            </div></div>
        @if ($columns->isEmpty())
            <div class="empty"><strong>No graded work yet.</strong>Published assignments and quizzes show up here.</div>
        @else
            <div class="table-wrap"><table class="table table-grade table-sticky">
                <thead><tr><th>Student</th>
                    @foreach ($columns as $c)<th class="num" title="{{ $c['title'] }}"><span class="t">{{ $c['title'] }}</span><span class="c">@if ($termWeights){{ $c['term'] === 'midterm' ? 'Mid' : 'Fin' }} · @endif{{ \App\Models\Course::GRADE_CATEGORIES[$c['category']] ?? ucfirst($c['category']) }} · /{{ Ui::score($c['points']) }}</span></th>@endforeach
                    @if ($termWeights)<th class="num">Midterm</th><th class="num">Final term</th>@endif
                    <th class="num">{{ $termWeights ? 'Semestral' : 'Final' }}</th><th>Grade</th>@if ($manage && ! $course->grades_locked_at)<th>Mark</th>@endif</tr></thead>
                <tbody>
                @forelse ($rows as $r)
                    <tr><td class="nowrap">@if ($manage)<a href="{{ route('reports.student', $r['student']) }}">{{ $r['student']->name }}</a>@else{{ $r['student']->name }}@endif</td>
                        @foreach ($columns as $c)<td class="num">{{ Ui::score($r['scores'][$c['key']] ?? null) }}</td>@endforeach
                        @if ($termWeights)@foreach (['midterm', 'final'] as $t)<td class="num">{{ $r['terms'][$t] !== null ? $r['terms'][$t].'%' : '–' }}</td>@endforeach @endif
                        @php($fail = $r['percent'] !== null && ! Grades::passes($r['percent']))
                        <td class="num"><strong @class(['grade-fail' => $fail])>{{ $r['percent'] !== null ? $r['percent'].'%' : '–' }}</strong></td><td class="nowrap"><strong @class(['grade-fail' => in_array($r['remarks'], ['Failed', 'Conditional'], true)])>{{ $r['grade'] }}</strong>@if ($r['rating'])<div class="small muted">{{ $r['rating'] }}</div>@endif</td>
                        @if ($manage && ! $course->grades_locked_at)
                            <td>@if ($r['mark'] === 'DRP')<span class="small muted">Dropped</span>@else<form method="post" action="{{ route('gradebook.mark', $course) }}" class="mark-form">@csrf @method('put')<input type="hidden" name="user_id" value="{{ $r['student']->id }}"><select name="mark" aria-label="Mark for {{ $r['student']->name }}" onchange="this.form.submit()"><option value="">–</option>@foreach (['INC' => 'INC', 'IP' => 'IP'] as $code => $label)<option value="{{ $code }}" @selected($r['mark'] === $code)>{{ $label }}</option>@endforeach</select><noscript><button class="btn btn-sm btn-ghost">Save</button></noscript></form>@endif</td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="{{ $columns->count() + ($termWeights ? 5 : 3) + ($manage && ! $course->grades_locked_at ? 1 : 0) }}" class="muted">No students enrolled.</td></tr>
                @endforelse
                </tbody></table></div>
            <p class="small muted" style="margin:.8rem 0 0">@if ($termWeights)Each term uses the category weights below; the semestral grade is Midterm {{ $termWeights['midterm'] ?? 0 }}% + Final term {{ $termWeights['final'] ?? 0 }}%. @else Final grade uses the category weights below. @endif Only graded work counts. Quizzes use the best attempt. Grades follow the college's 50% base grade and grading system (see the table below). Use <strong>Mark</strong> for INC (incomplete) or IP (in progress); dropping a student shows DRP.</p>
        @endif
    </div>
    <div class="grid grid-2">
        <div class="card"><h3>Grading system</h3>
            @php($cats = \App\Models\Course::GRADE_CATEGORIES)
            @if ($manage && ! $course->grades_locked_at)
                <form method="post" action="{{ route('gradebook.weights', $course) }}">@csrf @method('put')
                    <div class="field"><label for="grading_mode">Grading periods</label>
                        <select id="grading_mode" name="grading_mode" data-toggle-target="#term-fields" data-toggle-value="term">
                            <option value="simple" @selected(! $termWeights)>One grade for the whole course</option>
                            <option value="term" @selected((bool) $termWeights)>Midterm and final term (semestral grade)</option>
                        </select></div>
                    <div id="term-fields" class="form-row" @if (! $termWeights) hidden @endif>
                        @foreach (\App\Models\Course::TERMS as $t => $label)<div class="field"><label for="tw_{{ $t }}">{{ $label }} %</label><input id="tw_{{ $t }}" type="number" name="term_weights[{{ $t }}]" value="{{ ($termWeights ?? ['midterm' => 40, 'final' => 60])[$t] ?? 0 }}" min="0" max="100" step="0.5"></div>@endforeach
                        <div class="field"><label for="midterm_ends_on">Midterm ends on</label><input id="midterm_ends_on" type="date" name="midterm_ends_on" value="{{ $course->setting('midterm_ends_on') }}"><div class="hint">Work with no term set is placed by its due date. Blank: the end of week 9 (midterm exam week) of the 18-week semester.</div></div>
                    </div>
                    @php($profile = $course->gradeProfile())
                    <div class="field"><label for="grading_profile">Grading criteria</label>
                        <select id="grading_profile" name="grading_profile" data-toggle-target="#custom-weights" data-toggle-value="custom">
                            @foreach (\App\Models\Course::GRADE_PROFILES as $k => $p)<option value="{{ $k }}" @selected($profile === $k)>{{ $p['label'] }}</option>@endforeach
                            <option value="custom" @selected($profile === 'custom')>Custom weights</option>
                        </select>
                        <div class="hint">@foreach (\App\Models\Course::GRADE_PROFILES as $p)<strong>{{ $p['label'] }}:</strong> {{ $p['hint'] }}<br>@endforeach Each term follows the criteria; the semestral grade is Midterm 40% + Final term 60%.</div></div>
                    <div id="custom-weights" @if ($profile !== 'custom') hidden @endif>
                        <p class="small muted" style="margin:.2rem 0 .5rem">Category weights{{ $termWeights ? ' within each term' : '' }}. A weight of 0 leaves that category out.</p>
                        <div class="form-row">@foreach ($cats as $k => $label)<div class="field"><label for="w_{{ $k }}">{{ $label }} %</label><input id="w_{{ $k }}" type="number" name="weights[{{ $k }}]" value="{{ $weights[$k] ?? 0 }}" min="0" max="100" step="0.5"></div>@endforeach</div>
                    </div>
                    <button class="btn btn-sm btn-secondary">Save grading system</button></form>
            @else
                @if ($termWeights)<p>@foreach (\App\Models\Course::TERMS as $t => $label){{ $label }} {{ $termWeights[$t] ?? 0 }}%@if (! $loop->last) · @endif @endforeach</p>@endif
                <p><strong>{{ \App\Models\Course::GRADE_PROFILES[$course->gradeProfile()]['label'] ?? 'Custom weights' }}</strong></p>
                <p>@foreach ($weights as $k => $w)@if ($w > 0){{ $cats[$k] ?? ucfirst($k) }} {{ $w }}% · @endif @endforeach</p>
            @endif
        </div>
        <div class="card"><h3>Grading scale</h3>@include('gradebook._scale')</div>
    </div>
</x-layouts.app>
