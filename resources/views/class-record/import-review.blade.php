@use('App\Support\ClassRecord')
@php
    $c = $plan['counts'];
    $matchedCols = collect($plan['columns'])->whereNotNull('match')->count();
    $changes = collect($plan['rows'])->filter(fn ($r) => $r['user'])->flatMap(fn ($r) => collect($r['cells'])->filter(fn ($x, $i) => $plan['columns'][$i]['match'] && ! $x['problem'] && $x['status'] !== 'same')->map(fn ($x, $i) => ['name' => $r['name'], 'col' => $plan['columns'][$i]['title']] + $x))->values();
    $problems = collect($plan['rows'])->filter(fn ($r) => $r['user'])->flatMap(fn ($r) => collect($r['cells'])->filter(fn ($x) => $x['problem'])->map(fn ($x, $i) => ['name' => $r['name'], 'col' => $plan['columns'][$i]['title'], 'row' => $r['row']] + $x))->values();
    $unmatched = collect($plan['rows'])->filter(fn ($r) => ! $r['user']);
    $newCols = collect($plan['columns'])->filter(fn ($x) => ! $x['match'] && $x['count'] > 0);
    $nothing = $c['add'] + $c['change'] === 0 && $newCols->isEmpty();
@endphp
<x-layouts.app :title="'Check import · '.$course->code">
    @include('courses._nav')
    <div class="page-head"><div><h1>Check the import</h1><p class="muted">{{ $upload['file'] }} · nothing is saved until you press <strong>Apply</strong>.</p></div></div>

    <div class="stat-row">
        <div class="card stat"><div class="n">{{ $c['students'] }}</div><div class="l">students matched</div></div>
        <div class="card stat"><div class="n">{{ $c['add'] }}</div><div class="l">new scores</div></div>
        <div class="card stat"><div class="n">{{ $c['change'] }}</div><div class="l">scores changed</div></div>
        <div class="card stat"><div class="n">{{ $c['same'] }}</div><div class="l">already the same</div></div>
        <div class="card stat"><div class="n">{{ $newCols->count() }}</div><div class="l">new columns</div></div>
    </div>

    <form method="post" action="{{ route('class-record.import.confirm', [$course, $token]) }}">@csrf
        <div class="card">
            <h3>Columns</h3>
            <div class="table-wrap"><table class="table">
                <thead><tr><th>Column in the file</th><th>In the class record</th><th>Scores</th></tr></thead>
                <tbody>
                @foreach ($plan['columns'] as $i => $col)
                    <tr>
                        <td>{{ $col['title'] }}@if ($col['points'])<span class="small muted"> · out of {{ ClassRecord::number($col['points']) }}</span>@endif</td>
                        @if ($col['match'])
                            <td><span class="badge badge-green">Matches</span> {{ $col['match']['title'] }} <span class="small muted">· out of {{ ClassRecord::number((float) $col['match']['points']) }}@if ($col['points'] && abs($col['points'] - $col['match']['points']) > 0.005), the file says {{ ClassRecord::number($col['points']) }}@endif</span></td>
                        @elseif ($col['count'] > 0)
                            <td>
                                <label class="row" style="gap:.4rem"><input type="checkbox" name="create[{{ $i }}]" value="1" checked> <strong>Add as a new column</strong></label>
                                <div class="row" style="gap:.5rem;margin-top:.4rem;flex-wrap:wrap">
                                    <select name="cat[{{ $i }}]" aria-label="Counts as" style="width:auto">@foreach ($categories as $k => $label)<option value="{{ $k }}" @selected($k === ($col['cat'] ?? 'assignment'))>{{ $label }}</option>@endforeach</select>
                                    @if ($termMode)<select name="term[{{ $i }}]" aria-label="Grading period" style="width:auto"><option value="midterm" @selected(($col['term'] ?? 'final') === 'midterm')>Midterm Grading Period</option><option value="final" @selected(($col['term'] ?? 'final') === 'final')>Final Term Grading Period</option></select>@endif
                                    <label class="small row" style="gap:.3rem">Out of <input type="number" name="points[{{ $i }}]" min="1" max="1000" value="{{ $col['points'] ? (int) round($col['points']) : '' }}" required style="width:5rem"></label>
                                </div>
                            </td>
                        @else
                            <td class="muted">No scores in this column. Skipped.</td>
                        @endif
                        <td>{{ $col['count'] }}</td>
                    </tr>
                @endforeach
                </tbody></table></div>
        </div>

        @if ($problems->isNotEmpty())
            <div class="card"><h3>{{ $problems->count() }} {{ \Illuminate\Support\Str::plural('score', $problems->count()) }} that will be skipped</h3>
                <ul class="small">@foreach ($problems->take(25) as $p)<li>Row {{ $p['row'] }}, <strong>{{ $p['name'] }}</strong>, {{ $p['col'] }}: {{ $p['raw'] }} {{ $p['problem'] }}</li>@endforeach
                    @if ($problems->count() > 25)<li class="muted">…and {{ $problems->count() - 25 }} more.</li>@endif</ul></div>
        @endif

        @if ($unmatched->isNotEmpty())
            <div class="card"><h3>{{ $unmatched->count() }} {{ \Illuminate\Support\Str::plural('row', $unmatched->count()) }} not matched to a student</h3>
                <p class="small muted">These are left out. To add students to the course, use <a href="{{ route('class-lists.create', ['course' => $course->id]) }}">Import class list</a> first.</p>
                <ul class="small">@foreach ($unmatched->take(25) as $r)<li>Row {{ $r['row'] }}: <strong>{{ $r['name'] }}</strong>, {{ $r['reason'] }}</li>@endforeach
                    @if ($unmatched->count() > 25)<li class="muted">…and {{ $unmatched->count() - 25 }} more.</li>@endif</ul></div>
        @endif

        @if ($changes->isNotEmpty())
            <div class="card"><h3>Scores that will be written</h3>
                <div class="table-wrap"><table class="table"><thead><tr><th>Student</th><th>Column</th><th>Now</th><th>New</th></tr></thead><tbody>
                    @foreach ($changes->take(40) as $x)
                        <tr><td>{{ $x['name'] }}</td><td>{{ $x['col'] }}</td><td class="muted">{{ $x['current'] === null ? '–' : ClassRecord::number($x['current']) }}</td><td><strong>{{ ClassRecord::number($x['value']) }}</strong></td></tr>
                    @endforeach</tbody></table></div>
                @if ($changes->count() > 40)<p class="small muted">…and {{ $changes->count() - 40 }} more.</p>@endif
            </div>
        @endif

        <div class="card">
            <h3>When a student already has a score</h3>
            <label class="row" style="gap:.5rem;align-items:flex-start"><input type="radio" name="mode" value="overwrite" checked> <span><strong>Use the file's score</strong><br><span class="small muted">Scores that differ are replaced.</span></span></label>
            <label class="row" style="gap:.5rem;align-items:flex-start;margin-top:.5rem"><input type="radio" name="mode" value="fill"> <span><strong>Only fill empty cells</strong><br><span class="small muted">Scores already in the record are kept.</span></span></label>
        </div>

        <div class="row" style="gap:.6rem;margin:1rem 0">
            <button class="btn" @disabled($nothing)>Apply import</button>
            <button class="btn btn-ghost" type="submit" form="rc-discard">Cancel</button>
            @if ($nothing)<span class="small muted">Nothing to apply: every matched score is already in the record.</span>@endif
        </div>
    </form>
    <form id="rc-discard" method="post" action="{{ route('class-record.import.discard', [$course, $token]) }}">@csrf @method('DELETE')</form>
</x-layouts.app>
