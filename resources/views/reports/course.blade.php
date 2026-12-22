@use('App\Support\Ui')
@use('App\Support\Grades')
<x-layouts.app :title="'Analytics · '.$course->code">
    @include('courses._nav')
    <div class="row between no-print" style="margin-bottom:1rem"><h2 style="margin:0">Course analytics</h2>
        <div class="actions"><a class="btn btn-sm btn-secondary" href="{{ request()->fullUrlWithQuery(['format' => 'csv']) }}">Export CSV</a><button class="btn btn-sm btn-ghost" onclick="window.print()">Print / PDF</button></div></div>
    @php($risk = $rows->filter(fn ($r) => $r['risk']))
    <div class="grid grid-4" style="margin-bottom:1.2rem">
        <div class="card stat plan"><div class="n">{{ $students->count() }}</div><div class="l">Students</div></div>
        <div class="card stat track"><div class="n">{{ $rows->count() ? round($rows->avg('progress')) : 0 }}%</div><div class="l">Average lesson progress</div></div>
        <div class="card stat learn"><div class="n">{{ $rows->whereNotNull('percent')->count() ? round($rows->whereNotNull('percent')->avg('percent'), 1).'%' : '–' }}</div><div class="l">Average grade</div></div>
        <div class="card stat ink"><div class="n">{{ $risk->count() }}</div><div class="l">{{ $risk->count() === 1 ? 'Student needs' : 'Students need' }} attention</div></div>
    </div>
    <div class="grid grid-2">
        <div class="card"><h3>Grade distribution</h3>
            @php($max = max(1, $distribution->max() ?? 1))
            <div class="bar-chart">@foreach (array_merge(array_keys(Grades::scale()), array_keys(Grades::MARKS), ['–']) as $letter)@if (isset($distribution[$letter]))
                <div class="bar"><span>{{ $letter === '–' ? 'No grade yet' : (isset(Grades::MARKS[$letter]) ? Grades::MARKS[$letter] : $letter) }}</span><span class="track"><span class="fill" style="display:block;width:{{ round($distribution[$letter] / $max * 100) }}%;background:var(--indigo)"></span></span><span class="num">{{ $distribution[$letter] }}</span></div>
            @endif @endforeach</div></div>
        <div class="card"><h3>Engagement</h3>
            @php($emax = max(1, max($engagement)))
            <div class="bar-chart">@foreach ($engagement as $label => $n)
                <div class="bar" style="grid-template-columns:140px 1fr 40px"><span>{{ $label }}</span><span class="track"><span class="fill" style="display:block;width:{{ round($n / $emax * 100) }}%;background:var(--teal)"></span></span><span class="num">{{ $n }}</span></div>
            @endforeach</div></div>
    </div>
    <div class="card">
        <h3>Students</h3>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Student</th><th>Progress</th><th class="num">Grade</th><th class="num">Absences</th><th>Last submission</th><th>Flags</th></tr></thead>
            <tbody>@foreach ($rows->sortByDesc(fn ($r) => count($r['risk'])) as $r)
                <tr><td><a href="{{ route('reports.student', $r['student']) }}">{{ $r['student']->name }}</a></td>
                    <td style="min-width:120px"><div class="progress"><span style="width:{{ $r['progress'] }}%"></span></div><span class="small muted">{{ $r['progress'] }}%</span></td>
                    <td class="num">{{ $r['grade'] === '–' ? '–' : ($r['percent'] !== null && ! isset(Grades::MARKS[$r['grade']]) ? $r['percent'].'% · ' : '').$r['grade'] }}</td>
                    <td class="num">{{ $r['absences'] }}</td>
                    <td class="small">{{ $r['last'] ? \Illuminate\Support\Carbon::parse($r['last'])->diffForHumans() : 'Never' }}</td>
                    <td>@forelse ($r['risk'] as $reason)<span class="badge badge-red">{{ $reason }}</span> @empty{{ Ui::pill('On track', '#22A06B') }}@endforelse</td></tr>
            @endforeach</tbody></table></div>
        <p class="small muted" style="margin:.8rem 0 0">Flags are simple rules (grade under 60%, low progress, 3+ absences, nothing submitted in 14 days), meant as a prompt to check in, not a judgement.</p>
    </div>
    @if ($evaluations->isNotEmpty())
        <div class="card"><h3>Course feedback ({{ $evaluations->count() }} anonymous)</h3>
            <p>Course: <strong>{{ round($evaluations->avg('course_rating'), 1) }}/5</strong> · Instructor: <strong>{{ round($evaluations->avg('instructor_rating'), 1) }}/5</strong></p>
            @foreach ($evaluations->whereNotNull('comments')->shuffle() as $e)<blockquote class="small" style="border-left:3px solid var(--line);margin:0 0 .6rem;padding-left:.7rem">{{ $e->comments }}</blockquote>@endforeach</div>
    @endif
</x-layouts.app>
