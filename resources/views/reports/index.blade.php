<x-layouts.app title="Reports">
    <div class="page-head"><div><h1>Reports</h1><div class="sub">Every report downloads as CSV (opens in Excel). Use Print → Save as PDF for a PDF copy.</div></div></div>
    <div class="grid grid-2">
        @if ($courses->isNotEmpty())
            <div class="card"><h2>Course analytics</h2><p class="small muted">Completion, grade distribution, engagement and at-risk students.</p>
                <ul class="list">@foreach ($courses as $c)<li><span>{{ $c->code }} · {{ $c->title }}</span><a class="btn btn-sm btn-secondary" href="{{ route('reports.course', $c) }}">Open</a></li>@endforeach</ul></div>
        @endif
        @if ($students->isNotEmpty())
            <div class="card"><h2>Progress reports</h2>
                <ul class="list">@foreach ($students as $s)<li><span>{{ $s->name }}</span><a class="btn btn-sm btn-secondary" href="{{ route('reports.student', $s) }}">Open</a></li>@endforeach</ul></div>
        @endif
        @if (auth()->user()->isStaff())
            <div class="card"><h2>Attendance report</h2><p class="small muted">Attendance by student, section and date range.</p><a class="btn btn-secondary" href="{{ route('reports.attendance') }}">Open</a></div>
        @endif
        @if (auth()->user()->isAdmin())
            <div class="card"><h2>Enrollment report</h2><p class="small muted">Headcount by program, term and section.</p><a class="btn btn-secondary" href="{{ route('reports.enrollment') }}">Open</a></div>
            <div class="card"><h2>Audit log</h2><p class="small muted">Who did what and when.</p><a class="btn btn-secondary" href="{{ route('admin.audit') }}">Open</a></div>
        @endif
    </div>
</x-layouts.app>
