<x-layouts.app title="Attendance report">
    <div class="page-head"><h1>Attendance report</h1>
        @if ($course)<div class="actions no-print"><a class="btn btn-secondary" href="{{ request()->fullUrlWithQuery(['format' => 'csv', 'course' => $course->id]) }}">Export CSV</a><button class="btn btn-ghost" onclick="window.print()">Print / PDF</button></div>@endif</div>
    <form class="board-bar no-print" method="get">
        <label for="r_c" class="sr-only">Course</label><select id="r_c" name="course">@foreach ($courses as $c)<option value="{{ $c->id }}" @selected($course?->id === $c->id)>{{ $c->code }} · {{ $c->title }}</option>@endforeach</select>
        @if ($course && $course->sections->isNotEmpty())<select name="section" aria-label="Section"><option value="">All sections</option>@foreach ($course->sections as $s)<option value="{{ $s->id }}" @selected(request('section') == $s->id)>{{ $s->name }}</option>@endforeach</select>@endif
        <label for="r_f" class="small">From</label><input id="r_f" type="date" name="from" value="{{ $from->toDateString() }}">
        <label for="r_t" class="small">To</label><input id="r_t" type="date" name="to" value="{{ $to->toDateString() }}">
        <button class="btn btn-sm btn-secondary">Show</button>
    </form>
    <div class="card">
        @if (! $course)
            <div class="empty"><strong>No courses.</strong></div>
        @else
            <table class="table"><thead><tr><th>Student</th><th class="num">Present</th><th class="num">Late</th><th class="num">Absent</th><th class="num">Excused</th><th class="num">Sessions</th><th class="num">Rate</th></tr></thead><tbody>
            @forelse ($rows as $r)
                @php($c = $r['counts'])
                <tr><td>{{ $r['student']->name }}</td><td class="num">{{ $c['present'] ?? 0 }}</td><td class="num">{{ $c['late'] ?? 0 }}</td><td class="num">{{ $c['absent'] ?? 0 }}</td><td class="num">{{ $c['excused'] ?? 0 }}</td><td class="num">{{ $r['total'] }}</td>
                    <td class="num"><strong>{{ $c->sum() ? round((($c['present'] ?? 0) + ($c['late'] ?? 0)) / $c->sum() * 100).'%' : '–' }}</strong></td></tr>
            @empty
                <tr><td colspan="7" class="muted">No students.</td></tr>
            @endforelse
            </tbody></table>
        @endif
    </div>
</x-layouts.app>
