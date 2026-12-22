<x-layouts.app title="Courses">
    <div class="page-head">
        <div><h1>Courses</h1></div>
        <div class="actions">
            @if (auth()->user()->isStudent())
                <form method="post" action="{{ route('courses.join') }}" class="row" style="gap:.4rem">@csrf
                    <label for="join" class="sr-only">Enrollment code</label><input id="join" name="code" type="text" placeholder="Enrollment code" style="width:170px" required>
                    <button class="btn btn-secondary">Join course</button></form>
            @endif
            @if (auth()->user()->isStaff())<a class="btn btn-secondary" href="{{ route('class-lists.create') }}">Import class list</a><a class="btn" href="{{ route('courses.create') }}">New course</a>@endif
        </div>
    </div>
    <form class="board-bar" method="get">
        <label for="cq" class="sr-only">Search courses</label><input id="cq" type="search" name="q" value="{{ request('q') }}" placeholder="Search courses">
        <label for="cs" class="sr-only">Status</label>
        <select id="cs" name="status" data-autosubmit><option value="active" @selected($status === 'active')>Active</option><option value="archived" @selected($status === 'archived')>Archived</option><option value="all" @selected($status === 'all')>All</option></select>
        <label for="ct" class="sr-only">Term</label>
        <select id="ct" name="term" data-autosubmit><option value="">All terms</option>@foreach ($terms as $t)<option value="{{ $t->id }}" @selected(request('term') == $t->id)>{{ $t->name }}</option>@endforeach</select>
        <button class="btn btn-secondary btn-sm">Filter</button>
    </form>
    @if ($courses->isEmpty())
        <div class="card empty"><strong>No courses here.</strong>{{ auth()->user()->isStudent() ? 'Join one with the enrollment code from your instructor.' : 'Try another filter, or create a course.' }}</div>
    @else
        <div class="grid grid-3">
            @foreach ($courses as $course)
                <a class="course-card" href="{{ route('courses.show', $course) }}"><div class="band"></div><div class="body">
                    <div class="code">{{ $course->code }}{{ $course->program ? ' · '.$course->program->code : '' }}</div>
                    <strong>{{ $course->title }}</strong>
                    <div class="small muted">{{ $course->instructor?->name ?? 'No instructor yet' }}</div>
                    <div class="small muted">{{ $course->term?->name }} · {{ $course->enrollments_count }} students @if ($course->status === 'archived')· Archived @endif</div>
                </div></a>
            @endforeach
        </div>
        {{ $courses->links() }}
    @endif
</x-layouts.app>
