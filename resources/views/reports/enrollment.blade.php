<x-layouts.app title="Enrollment report">
    <div class="page-head"><div><h1>Enrollment report</h1><div class="sub">{{ $term?->name ?? 'All terms' }}</div></div>
        <div class="actions no-print"><a class="btn btn-secondary" href="{{ request()->fullUrlWithQuery(['format' => 'csv']) }}">Export CSV</a><button class="btn btn-ghost" onclick="window.print()">Print / PDF</button></div></div>
    <form class="board-bar no-print" method="get"><label for="e_t" class="sr-only">Term</label>
        <select id="e_t" name="term" data-autosubmit><option value="">Current term</option>@foreach ($terms as $t)<option value="{{ $t->id }}" @selected($term?->id === $t->id)>{{ $t->name }}{{ $t->is_current ? ' (current)' : '' }}</option>@endforeach</select></form>
    <div class="grid grid-2">
        <div class="card"><h2>By program</h2>
            <table class="table"><thead><tr><th>Program</th><th class="num">Students</th><th class="num">Enrollments</th></tr></thead><tbody>
            @forelse ($byProgram as $r)<tr><td>{{ $r->label }}</td><td class="num">{{ $r->students }}</td><td class="num">{{ $r->enrollments }}</td></tr>@empty<tr><td colspan="3" class="muted">No enrollments.</td></tr>@endforelse
            </tbody></table></div>
        <div class="card"><h2>By course and section</h2>
            <table class="table"><thead><tr><th>Course</th><th>Section</th><th class="num">Students</th></tr></thead><tbody>
            @forelse ($byCourse as $r)<tr><td>{{ $r->code }} <span class="small muted">{{ $r->title }}</span></td><td>{{ $r->section }}</td><td class="num">{{ $r->n }}</td></tr>@empty<tr><td colspan="3" class="muted">No enrollments.</td></tr>@endforelse
            </tbody></table></div>
    </div>
</x-layouts.app>
