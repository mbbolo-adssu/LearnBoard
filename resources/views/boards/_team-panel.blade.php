@use('App\Support\Ui')
{{-- Team board: linked activity, members and their share of the work, progress of each stage. $team from BoardController::teamStats. --}}
<section class="team-panel" aria-label="Team">
    <div class="card">
        @if ($board->assignment)
            <div class="team-link">{{ Ui::icon('pencil') }} For <a href="{{ route('assignments.show', [$board->course, $board->assignment]) }}"><strong>{{ $board->assignment->title }}</strong></a>
                @if ($board->assignment->due_at)<span class="muted">· {{ Ui::due($board->assignment->due_at) }}</span>@endif</div>
        @endif
        <h3>Team and contribution</h3>
        @if ($team['rows']->isEmpty())
            <p class="muted small">No members yet.</p>
        @else
            <div class="contrib">
                @foreach ($team['rows'] as $r)
                    <div class="contrib-row">
                        <span class="who">{{ Ui::avatar($r['user'], 'sm') }}<span>{{ $r['user']->name }}@if ($r['role'] === 'leader') <span class="badge badge-teal">Leader</span>@endif</span></span>
                        <span class="contrib-bar" role="img" aria-label="{{ $r['share'] }}% of the team's work"><i style="width:{{ $r['share'] }}%"></i></span>
                        <b>{{ $r['share'] }}%</b>
                        <span class="muted small">{{ $r['done'] }}/{{ $r['tasks'] }} tasks · {{ $r['updates'] }} {{ $r['updates'] === 1 ? 'update' : 'updates' }}</span>
                    </div>
                @endforeach
            </div>
            <p class="small muted" style="margin:.7rem 0 0">Share counts finished tasks (3 points), open tasks they own (1) and updates they posted (1).@if ($team['unassigned']) {{ $team['unassigned'] }} {{ $team['unassigned'] === 1 ? 'task has' : 'tasks have' }} no owner yet.@endif</p>
        @endif
        @if ($canManage && $board->course)
            <details style="margin-top:.6rem"><summary class="small" style="cursor:pointer;font-weight:600">Manage members</summary>
                <ul class="list" style="margin-top:.4rem">
                    @foreach ($board->members as $m)
                        <li class="row between small"><span>{{ $m->name }}</span>
                            <form method="post" action="{{ route('teams.members.destroy', [$board, $m]) }}" data-confirm="Remove {{ $m->name }} from this team?">@csrf @method('delete')<button class="btn btn-sm btn-ghost">Remove</button></form></li>
                    @endforeach
                </ul>
                @if ($team['candidates']->isNotEmpty())
                    <form method="post" action="{{ route('teams.members.store', $board) }}" class="team-members-form">@csrf
                        <label for="add-member" class="sr-only">Add a student</label>
                        <select id="add-member" name="user_id" required><option value="">Add a student…</option>@foreach ($team['candidates'] as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select>
                        <button class="btn btn-sm">Add</button>
                    </form>
                @endif
            </details>
        @endif
    </div>
    <div class="card">
        <h3>Stages</h3>
        <div class="stages">
            @forelse ($team['stages'] as $s)
                <div class="stage-row"><span><span class="dot" style="background:{{ $s['color'] ?: '#9AA3B2' }}"></span> {{ $s['title'] }}</span><span class="small muted">{{ $s['done'] }}/{{ $s['total'] }} done</span>
                    <span class="contrib-bar"><i style="width:{{ $s['pct'] }}%;background:{{ $s['color'] ?: 'var(--indigo)' }}"></i></span></div>
            @empty
                <p class="muted small">No stages yet. Add a group to the board.</p>
            @endforelse
        </div>
    </div>
</section>
