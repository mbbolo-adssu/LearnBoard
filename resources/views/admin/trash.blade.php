<x-layouts.app title="Trash">
    <div class="page-head"><div><h1>Trash</h1><div class="sub">Deleted records stay here so they can be restored.</div></div></div>
    <div class="grid grid-2">
        @foreach (['course' => 'Courses', 'board' => 'Boards', 'assignment' => 'Assignments', 'quiz' => 'Quizzes', 'user' => 'Users'] as $type => $label)
            <div class="card"><h2>{{ $label }}</h2>
                @forelse ($items[$type] as $m)
                    <div class="row between" style="padding:.35rem 0;border-bottom:1px solid var(--line)"><span>{{ $m->title ?? $m->name }} <span class="small muted">· deleted {{ $m->deleted_at->diffForHumans() }}</span></span>
                        <form method="post" action="{{ route('admin.trash.restore', [$type, $m->id]) }}">@csrf<button class="btn btn-sm btn-secondary">Restore</button></form></div>
                @empty
                    <p class="small muted">Empty.</p>
                @endforelse</div>
        @endforeach
    </div>
</x-layouts.app>
