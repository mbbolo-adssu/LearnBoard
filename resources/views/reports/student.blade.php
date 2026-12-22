<x-layouts.app :title="'Progress · '.$student->name">
    <div class="page-head"><div><h1>{{ $student->name }}</h1><div class="sub">Progress report · {{ now()->format('M j, Y') }}</div></div>
        <div class="actions no-print"><a class="btn btn-secondary" href="{{ request()->fullUrlWithQuery(['format' => 'csv']) }}">Export CSV</a><button class="btn btn-ghost" onclick="window.print()">Print / PDF</button></div></div>
    <div class="card">
        @if ($rows->isEmpty())
            <div class="empty"><strong>No active courses.</strong></div>
        @else
            <div class="table-wrap"><table class="table">
                <thead><tr><th>Course</th><th>Lesson progress</th><th class="num">Grade</th><th class="num">Attendance</th><th class="num">Work submitted</th></tr></thead>
                <tbody>@foreach ($rows as $r)
                    <tr><td><a href="{{ route('courses.show', $r['course']) }}">{{ $r['course']->code }}</a> {{ $r['course']->title }}<div class="small muted">{{ $r['course']->term?->name }}</div></td>
                        <td style="min-width:160px"><div class="progress"><span style="width:{{ $r['progress'] }}%"></span></div><span class="small muted">{{ $r['progress'] }}%</span></td>
                        <td class="num"><strong>{{ $r['percent'] !== null ? $r['percent'].'%' : '–' }}</strong> {{ $r['letter'] }}</td>
                        <td class="num">{{ $r['attendance'] !== null ? $r['attendance'].'%' : '–' }}</td>
                        <td class="num">{{ $r['submitted'] }} / {{ $r['assignments'] }}</td></tr>
                @endforeach</tbody></table></div>
        @endif
    </div>
</x-layouts.app>
