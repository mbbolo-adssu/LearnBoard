@use('App\Support\Ui')
@use('App\Support\ClassRecord')
@php
    $termMode = (bool) $termWeights;
    $viewKeys = $termMode ? array_merge(array_keys($views), ['summary']) : array_keys($views);
    $first = $termMode ? 'summary' : array_key_first($views);
    $canEdit = $editable;
    $needsAttention = (int) $stats['attention'];
    $missingCount = $rows->where('missing', '>', 0)->count();
    $profile = \App\Models\Course::GRADE_PROFILES[$course->gradeProfile()]['label'] ?? 'Custom weights';
    $periodName = ['midterm' => 'Midterm Grading Period', 'final' => 'Final Term Grading Period'];
    $pc = fn ($n) => rtrim(rtrim(number_format((float) $n, 1), '0'), '.');
@endphp
<x-layouts.app :title="'Class record · '.$course->code">
    @include('courses._nav')

    <div class="card rc" data-view="{{ $first }}" data-class-record data-course="{{ $course->id }}" data-url="{{ route('class-record.score', $course) }}" data-mark-url="{{ route('gradebook.mark', $course) }}" data-column-url="{{ route('class-record.column', $course) }}" data-default-view="{{ $first }}">
        <div class="rc-top">
            <div>
                <h2>Class record</h2>
                <p class="small muted">{{ $rows->count() }} {{ \Illuminate\Support\Str::plural('student', $rows->count()) }} · {{ $profile }} · {{ $pc(\App\Support\Grades::basePercent()) }}% base grade
                    @if ($locked)· <strong>Locked</strong>: final grades are closed.@endif</p>
            </div>
            <div class="actions">
                <span class="rc-save" data-save-state role="status" aria-live="polite"><i aria-hidden="true"></i><span>{{ $canEdit ? 'All changes saved' : 'Read only' }}</span></span>
                <a class="btn btn-sm btn-secondary" href="{{ route('class-record.export', $course) }}">{{ Ui::icon('download') }} Export</a>
                @if ($canEdit)<a class="btn btn-sm btn-secondary" href="{{ route('class-record.import', $course) }}">Import</a>@endif
                <button type="button" class="btn btn-sm btn-ghost" onclick="window.print()">Print</button>
                @if ($canEdit)<button type="button" class="btn btn-sm" data-rc-add>{{ Ui::icon('plus') }} Add column</button>@endif
                <a class="btn btn-sm btn-ghost" href="{{ route('gradebook.show', $course) }}">Gradebook</a>
            </div>
        </div>

        @if ($rows->isEmpty())
            <div class="empty"><strong>{{ $rows->isEmpty() ? 'No students yet.' : 'No graded work yet.' }}</strong>
                {{ $rows->isEmpty() ? 'Enroll students and they appear here.' : 'Published assignments and quizzes become columns of the class record.' }}
                <div style="margin-top:.7rem" class="row">
                    @if ($rows->isEmpty())<a class="btn btn-sm" href="{{ route('enrollments.index', $course) }}">Open People</a>
                    @else<a class="btn btn-sm" href="{{ route('assignments.create', $course) }}">Add an activity</a><a class="btn btn-sm btn-secondary" href="{{ route('quizzes.index', $course) }}">Quizzes</a>@endif
                </div></div>
        @else
            <div class="rc-bar">
                <div class="seg-tabs" role="tablist" aria-label="Show">
                    @foreach ($viewKeys as $k)
                        <button type="button" role="tab" data-rc-view="{{ $k }}" aria-selected="{{ $k === $first ? 'true' : 'false' }}" @class(['active' => $k === $first])>{{ $k === 'summary' ? 'Semestral summary' : ($periodName[$k] ?? $views[$k]['label']) }}@if ($k !== 'summary' && $termMode)<span>{{ $views[$k]['count'] }}</span>@endif</button>
                    @endforeach
                </div>
                <div class="rc-filters" role="group" aria-label="Filter students">
                    <button type="button" data-rc-filter="all" class="active">All <b>{{ $rows->count() }}</b></button>
                    <button type="button" data-rc-filter="attention">Needs attention <b data-count="attention">{{ $needsAttention }}</b></button>
                    <button type="button" data-rc-filter="missing">Missing scores <b data-count="missing">{{ $missingCount }}</b></button>
                </div>
                <label class="rc-search">{{ Ui::icon('search') }}<span class="sr-only">Find a student</span><input type="search" placeholder="Find a student" data-rc-search autocomplete="off"></label>
            </div>
            @if ($canEdit)
                <p class="rc-help small muted">Click a score and type. <kbd>Enter</kbd> or <kbd>↓</kbd> goes down, <kbd>Tab</kbd> or <kbd>→</kbd> goes across, <kbd>Esc</kbd> undoes. Leave it empty for no score yet. Quiz scores come from the attempts; type over one to set it by hand. <strong>Add column</strong> makes a quiz, activity, project or exam that is only in this record.</p>
            @endif

            @if ($termMode)
                @php($periods = ['midterm' => ['Midterm Grading Period', 'Weeks 1–9'], 'final' => ['Final Term Grading Period', 'Weeks 10–18']])
                <div class="rc-periods">
                    @foreach ($periods as $t => [$pname, $weeks])
                        <div class="rc-period p-{{ $t }}" data-period="{{ $t }}">
                            <div><strong>{{ $pname }}</strong><span>{{ $weeks }} · counts {{ $pc($termWeights[$t]) }}% of the semestral grade</span></div>
                            <div class="rc-period-stats"><b>{{ $views[$t]['count'] }}</b> columns · class average <b data-s="avg.t.{{ $t }}.pct">{{ $stats["avg.t.$t.pct"] }}</b></div>
                        </div>
                    @endforeach
                    <div class="rc-period p-summary" data-period="summary">
                        <div><strong>Semestral summary</strong><span>Midterm {{ $pc($termWeights['midterm']) }}% + Final term {{ $pc($termWeights['final']) }}%, each period graded on its own first</span></div>
                        <div class="rc-period-stats"><b data-s="passed">{{ $stats['passed'] }}</b> passed · class average <b data-s="avg.s.pct">{{ $stats['avg.s.pct'] }}</b></div>
                    </div>
                </div>
            @endif
            <div class="rc-scroll" data-rc-scroll>
                <table class="rc-table" data-view="{{ $first }}" data-rc-table>
                    <thead>
                        <tr class="rc-r1">
                            <th rowspan="3" class="rc-num rc-stick" scope="col">#</th>
                            <th rowspan="3" class="rc-name rc-stick" scope="col">Student</th>
                            @foreach ($views as $t => $view)
                                @foreach ($view['groups'] as $g)
                                    <th colspan="{{ $g['items']->count() + 2 }}" data-v="{{ $t }}" class="rc-grp p-{{ $t }} g-{{ $g['cat'] }}" scope="colgroup">{{ $g['label'] }} <span>{{ $pc($g['weight']) }}%{{ $g['weight'] <= 0 ? ' · not counted' : '' }}</span></th>
                                @endforeach
                                <th colspan="{{ $termMode ? 2 : 4 }}" data-v="{{ $t }}" class="rc-res p-{{ $t }}" scope="colgroup">{{ $termMode ? $view['label'].' result' : 'Result' }}</th>
                            @endforeach
                            @if ($termMode)<th colspan="2" data-v="summary" class="rc-res p-midterm" scope="colgroup">Midterm Grading Period <span>{{ $pc($termWeights['midterm']) }}%</span></th><th colspan="2" data-v="summary" class="rc-res p-final" scope="colgroup">Final Term Grading Period <span>{{ $pc($termWeights['final']) }}%</span></th><th colspan="4" data-v="summary" class="rc-res" scope="colgroup">Semestral grade</th>@endif
                        </tr>
                        <tr class="rc-r2">
                            @foreach ($views as $t => $view)
                                @foreach ($view['groups'] as $g)
                                    @foreach ($g['items'] as $it)
                                        <th data-v="{{ $t }}" class="rc-item g-{{ $g['cat'] }}" scope="col" title="{{ $it['title'] }} · out of {{ ClassRecord::number($it['points']) }}{{ $it['due'] ? ' · due '.$it['due']->format('M j') : '' }}"><a href="{{ $it['url'] }}"><span class="rc-vt">{{ $it['title'] }}</span></a>@if ($it['manual'] && $canEdit)<button type="button" class="rc-del" data-rc-del="{{ route('class-record.column.remove', [$course, $it['id']]) }}" data-title="{{ $it['title'] }}" aria-label="Remove {{ $it['title'] }}" title="Remove this column">×</button>@endif</th>
                                    @endforeach
                                    <th data-v="{{ $t }}" class="rc-sub g-{{ $g['cat'] }}" scope="col">Total</th><th data-v="{{ $t }}" class="rc-sub g-{{ $g['cat'] }}" scope="col">%</th>
                                @endforeach
                                @if ($termMode)
                                    <th rowspan="2" data-v="{{ $t }}" class="rc-resh" scope="col">%</th><th rowspan="2" data-v="{{ $t }}" class="rc-resh rc-gcol" scope="col">Grade</th>
                                @else
                                    <th rowspan="2" data-v="{{ $t }}" class="rc-resh" scope="col">Final %</th><th rowspan="2" data-v="{{ $t }}" class="rc-resh rc-gcol" scope="col">Grade</th><th rowspan="2" data-v="{{ $t }}" class="rc-resh" scope="col">Remarks</th><th rowspan="2" data-v="{{ $t }}" class="rc-resh" scope="col">Mark</th>
                                @endif
                            @endforeach
                            @if ($termMode)
                                @foreach (['Midterm %', 'Midterm grade', 'Final %', 'Final grade', 'Semestral %'] as $h)<th rowspan="2" data-v="summary" class="rc-resh" scope="col">{{ $h }}</th>@endforeach
                                <th rowspan="2" data-v="summary" class="rc-resh rc-gcol" scope="col">Grade</th><th rowspan="2" data-v="summary" class="rc-resh" scope="col">Remarks</th><th rowspan="2" data-v="summary" class="rc-resh" scope="col">Mark</th>
                            @endif
                        </tr>
                        <tr class="rc-r3">
                            @foreach ($views as $t => $view)
                                @foreach ($view['groups'] as $g)
                                    @foreach ($g['items'] as $it)<th data-v="{{ $t }}" class="rc-hps" title="Highest possible score">{{ ClassRecord::number($it['points']) }}</th>@endforeach
                                    <th data-v="{{ $t }}" class="rc-hps">{{ ClassRecord::number($g['hps']) }}</th><th data-v="{{ $t }}" class="rc-hps">100%</th>
                                @endforeach
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $i => $r)
                            @php($v = $r['v'])
                            @php($uid = $r['student']->id)
                            @php([$last, $given, $mi] = $r['student']->sheetName())
                            <tr data-uid="{{ $uid }}" data-state="{{ $r['state'] }}" data-missing="{{ $r['missing'] }}" data-name="{{ mb_strtolower($last.' '.$given.' '.$r['student']->email) }}">
                                <td class="rc-num rc-stick">{{ $i + 1 }}</td>
                                <th class="rc-name rc-stick" scope="row"><a href="{{ route('reports.student', $r['student']) }}">{{ mb_strtoupper($last) }}, {{ $given }}{{ $mi ? ' '.$mi : '' }}</a></th>
                                @foreach ($views as $t => $view)
                                    @foreach ($view['groups'] as $g)
                                        @foreach ($g['items'] as $it)
                                            @if ($it['editable'])
                                                <td data-v="{{ $t }}" class="rc-c g-{{ $g['cat'] }}"><input class="rc-in" type="text" inputmode="decimal" autocomplete="off" spellcheck="false" value="{{ $v['i.'.$it['key']] }}" data-orig="{{ $v['i.'.$it['key']] }}" data-{{ $it['kind'] === 'quiz' ? 'q' : 'a' }}="{{ substr($it['key'], 1) }}" data-u="{{ $uid }}" data-k="i.{{ $it['key'] }}" data-max="{{ $it['points'] }}" @if ($it['kind'] === 'quiz') title="Type a score to replace the quiz attempt. Clear it to use the attempt again." @endif aria-label="{{ $r['student']->name }}, {{ $it['title'] }}, out of {{ ClassRecord::number($it['points']) }}"></td>
                                            @else
                                                <td data-v="{{ $t }}" class="rc-c rc-ro g-{{ $g['cat'] }}" ><span data-k="i.{{ $it['key'] }}" data-dash>{{ $v['i.'.$it['key']] !== '' ? $v['i.'.$it['key']] : '–' }}</span></td>
                                            @endif
                                        @endforeach
                                        <td data-v="{{ $t }}" data-k="c.{{ $t }}.{{ $g['cat'] }}.t" class="rc-t g-{{ $g['cat'] }}">{{ $v["c.$t.{$g['cat']}.t"] }}</td><td data-v="{{ $t }}" data-k="c.{{ $t }}.{{ $g['cat'] }}.p" class="rc-p g-{{ $g['cat'] }}">{{ $v["c.$t.{$g['cat']}.p"] }}</td>
                                    @endforeach
                                    @if ($termMode)
                                        <td data-v="{{ $t }}" class="rc-p rc-r" data-k="t.{{ $t }}.pct">{{ $v["t.$t.pct"] }}</td><td data-v="{{ $t }}" class="rc-gr rc-gcol" data-k="t.{{ $t }}.g">{{ $v["t.$t.g"] }}</td>
                                    @else
                                        <td data-v="{{ $t }}" class="rc-p rc-r" data-k="s.pct">{{ $v['s.pct'] }}</td><td data-v="{{ $t }}" class="rc-gr rc-gcol" data-k="s.g" title="{{ $v['s.rating'] }}">{{ $v['s.g'] }}</td>
                                        <td data-v="{{ $t }}" class="rc-rem" data-k="s.remarks">{{ $v['s.remarks'] }}</td>
                                        <td data-v="{{ $t }}" class="rc-mk">@include('class-record._mark', ['r' => $r, 'canEdit' => $canEdit])</td>
                                    @endif
                                @endforeach
                                @if ($termMode)
                                    <td data-v="summary" class="rc-p" data-k="t.midterm.pct">{{ $v['t.midterm.pct'] }}</td><td data-v="summary" class="rc-gr" data-k="t.midterm.g">{{ $v['t.midterm.g'] }}</td>
                                    <td data-v="summary" class="rc-p" data-k="t.final.pct">{{ $v['t.final.pct'] }}</td><td data-v="summary" class="rc-gr" data-k="t.final.g">{{ $v['t.final.g'] }}</td>
                                    <td data-v="summary" class="rc-p rc-r" data-k="s.pct">{{ $v['s.pct'] }}</td><td data-v="summary" class="rc-gr rc-gcol" data-k="s.g" title="{{ $v['s.rating'] }}">{{ $v['s.g'] }}</td>
                                    <td data-v="summary" class="rc-rem" data-k="s.remarks">{{ $v['s.remarks'] }}</td><td data-v="summary" class="rc-mk">@include('class-record._mark', ['r' => $r, 'canEdit' => $canEdit])</td>
                                @endif
                            </tr>
                        @endforeach
                        <tr class="rc-empty-row" hidden><td colspan="60">No student matches.</td></tr>
                    </tbody>
                    <tfoot>
                        <tr class="rc-foot">
                            <th class="rc-stick rc-name" colspan="2" scope="row">Class average</th>
                            @foreach ($views as $t => $view)
                                @foreach ($view['groups'] as $g)
                                    @foreach ($g['items'] as $it)<td data-v="{{ $t }}" data-s="avg.{{ $it['key'] }}">{{ $stats['avg.'.$it['key']] }}</td>@endforeach
                                    <td data-v="{{ $t }}"></td><td data-v="{{ $t }}" data-s="avg.c.{{ $t }}.{{ $g['cat'] }}.p">{{ $stats["avg.c.$t.{$g['cat']}.p"] }}</td>
                                @endforeach
                                @if ($termMode)
                                    <td data-v="{{ $t }}" data-s="avg.t.{{ $t }}.pct">{{ $stats["avg.t.$t.pct"] }}</td><td data-v="{{ $t }}"></td>
                                @else
                                    <td data-v="{{ $t }}" data-s="avg.s.pct">{{ $stats['avg.s.pct'] }}</td><td data-v="{{ $t }}"></td><td data-v="{{ $t }}" colspan="2" class="rc-pass"><span data-s="passed">{{ $stats['passed'] }}</span> passed</td>
                                @endif
                            @endforeach
                            @if ($termMode)
                                <td data-v="summary" data-s="avg.t.midterm.pct">{{ $stats['avg.t.midterm.pct'] }}</td><td data-v="summary"></td><td data-v="summary" data-s="avg.t.final.pct">{{ $stats['avg.t.final.pct'] }}</td><td data-v="summary"></td>
                                <td data-v="summary" data-s="avg.s.pct">{{ $stats['avg.s.pct'] }}</td><td data-v="summary"></td><td data-v="summary" colspan="2" class="rc-pass"><span data-s="passed">{{ $stats['passed'] }}</span> passed</td>
                            @endif
                        </tr>
                        <tr class="rc-foot rc-foot2">
                            <th class="rc-stick rc-name" colspan="2" scope="row">Scores recorded</th>
                            @foreach ($views as $t => $view)
                                @foreach ($view['groups'] as $g)
                                    @foreach ($g['items'] as $it)<td data-v="{{ $t }}" data-s="n.{{ $it['key'] }}">{{ $stats['n.'.$it['key']] }}</td>@endforeach
                                    <td data-v="{{ $t }}"></td><td data-v="{{ $t }}"></td>
                                @endforeach
                                <td data-v="{{ $t }}" colspan="{{ $termMode ? 2 : 4 }}"></td>
                            @endforeach
                            @if ($termMode)<td data-v="summary" colspan="8"></td>@endif
                        </tr>
                    </tfoot>
                </table>
            </div>
            <div class="rc-legend small muted">
                <span><i class="lg lg-ok"></i> Passed</span><span><i class="lg lg-cond"></i> 4.00 Conditional</span><span><i class="lg lg-fail"></i> 5.00 Failed</span><span><i class="lg lg-mark"></i> INC / IP / DRP</span>
                <span>Component % is the share of points earned on the work scored so far. The grade follows the college's 50% base grade and grading system.</span>
            </div>
        @endif
    </div>
    @if ($canEdit)
        <dialog class="rc-dialog" data-rc-dialog>
            <form method="dialog" data-rc-form>
                <h3>Add a column</h3>
                <p class="small muted">It appears in this class record only. Students don't see it, and you type the scores in.</p>
                <div class="field"><label for="rc-title">Title</label><input id="rc-title" name="title" type="text" maxlength="120" required placeholder="e.g. Quiz 5: Networks"></div>
                <div class="field"><label for="rc-cat">Counts as</label><select id="rc-cat" name="category">@foreach (\App\Models\Assignment::CATEGORIES as $k => $label)<option value="{{ $k }}" @selected($k === 'quiz')>{{ $label }}</option>@endforeach</select></div>
                @if ($termMode)<div class="field"><label for="rc-term">Grading period</label><select id="rc-term" name="term">@foreach ($periodName as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select></div>@endif
                <div class="field"><label for="rc-pts">Highest possible score</label><input id="rc-pts" name="points" type="number" min="1" max="1000" step="1" value="20" required></div>
                <p class="small" style="color:#A32A1A" data-rc-form-error hidden></p>
                <div class="row" style="justify-content:flex-end;gap:.5rem"><button type="button" class="btn btn-ghost" data-rc-cancel>Cancel</button><button type="submit" class="btn">Add column</button></div>
            </form>
        </dialog>
    @endif
    <script src="{{ asset('js/class-record.js') }}?v=3" defer></script>
</x-layouts.app>
