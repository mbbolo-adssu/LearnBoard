<x-layouts.app title="Search">
    <div class="page-head"><h1>Search{{ $q ? ': “'.$q.'”' : '' }}</h1></div>
    @if (mb_strlen($q) < 2)
        <div class="card empty"><strong>Type at least two characters.</strong>Search finds courses, lessons, boards{{ auth()->user()->isStaff() ? ' and people' : '' }}.</div>
    @else
        <div class="grid grid-2">
            <div class="card"><h2>Courses</h2>
                @forelse ($results['courses'] as $c)<p><a href="{{ route('courses.show', $c) }}">{{ $c->code }} · {{ $c->title }}</a></p>@empty<p class="muted">No courses match.</p>@endforelse</div>
            <div class="card"><h2>Lessons</h2>
                @forelse ($results['lessons'] as $l)<p><a href="{{ route('lessons.show', [$l->module->course_id, $l]) }}">{{ $l->title }}</a> <span class="small muted">{{ $l->module->course->code }}</span></p>@empty<p class="muted">No lessons match.</p>@endforelse</div>
            <div class="card"><h2>Boards</h2>
                @forelse ($results['boards'] as $b)<p><a href="{{ route('boards.show', $b) }}">{{ $b->name }}</a></p>@empty<p class="muted">No boards match.</p>@endforelse</div>
            @if (auth()->user()->isStaff())
                <div class="card"><h2>People</h2>
                    @forelse ($results['people'] as $p)<p>{{ $p->name }} <span class="small muted">{{ $p->email }} · {{ $p->roleLabel() }}</span>@if (auth()->user()->isAdmin()) · <a href="{{ route('admin.users.edit', $p) }}">Edit</a>@endif</p>@empty<p class="muted">No people match.</p>@endforelse</div>
            @endif
        </div>
    @endif
</x-layouts.app>
