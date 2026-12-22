@use('App\Support\Ui')
{{-- Team boards linked to this activity: the instructor sees every team's progress and can make teams; a student sees their own team. --}}
@php
    $teamBoards = \App\Models\Board::where('kind', 'team')->where('assignment_id', $assignment->id)->with('members:id,name')->withCount('items')->orderBy('name')->get();
    $me = auth()->user();
    $myTeam = $teamBoards->first(fn ($b) => $b->members->contains('id', $me->id));
@endphp
@if ($manage)
    <div class="card" id="teams">
        <div class="card-head"><h3>Team boards</h3>@if ($teamBoards->isNotEmpty())<span class="small muted">{{ $teamBoards->count() }}</span>@endif</div>
        @if ($teamBoards->isEmpty())
            <p class="small muted">Group work? Make a board for each team. Members plan their tasks on it, and you can see who is doing what.</p>
        @else
            @php($status = fn ($b) => $b->columns()->where('type', 'status')->first())
            <ul class="list">
                @foreach ($teamBoards as $b)
                    @php($col = $status($b))
                    @php($done = $col ? \App\Models\BoardItemValue::where('board_column_id', $col->id)->where('value', 'Done')->count() : 0)
                    @php($pct = $b->items_count ? (int) round($done / $b->items_count * 100) : 0)
                    <li><div class="grow"><a href="{{ route('boards.show', $b) }}"><strong>{{ $b->name }}</strong></a>
                        <div class="small muted">{{ $b->members->pluck('name')->map(fn ($n) => explode(' ', $n)[0])->implode(', ') ?: 'No members' }}</div>
                        <div class="progress thin" style="margin-top:.3rem" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100" aria-label="Tasks done"><span style="width:{{ $pct }}%"></span></div></div>
                        <span class="small nowrap">{{ $done }}/{{ $b->items_count }}</span></li>
                @endforeach
            </ul>
        @endif
        @php($taken = $teamBoards->flatMap->members->pluck('id'))
        @php($free = $course->students()->whereNotIn('users.id', $taken)->get(['users.id', 'name']))
        @if ($free->isNotEmpty())
            <details @if ($teamBoards->isEmpty()) open @endif style="margin-top:.6rem"><summary class="small" style="cursor:pointer;font-weight:600">+ New team board</summary>
                <form method="post" action="{{ route('teams.store', [$course, $assignment]) }}" style="margin-top:.5rem">@csrf
                    <div class="field"><label for="team-name">Team name</label><input id="team-name" name="name" required maxlength="120" value="Team {{ $teamBoards->count() + 1 }}"></div>
                    <fieldset class="field"><legend>Members <span class="muted small" style="font-weight:500">· the first one ticked leads</span></legend>
                        <div class="team-pick">@foreach ($free as $s)<label class="check small"><input type="checkbox" name="members[]" value="{{ $s->id }}"> {{ $s->name }}</label>@endforeach</div></fieldset>
                    <button class="btn btn-sm">Create team board</button>
                </form>
            </details>
        @endif
    </div>
@elseif ($myTeam)
    <div class="card">
        <h3>Your team</h3>
        <p class="small" style="margin:.2rem 0 .6rem"><strong>{{ $myTeam->name }}</strong><br><span class="muted">{{ $myTeam->members->pluck('name')->implode(', ') }}</span></p>
        <a class="btn btn-sm" href="{{ route('boards.show', $myTeam) }}">{{ Ui::icon('users') }} Open team board</a>
    </div>
@endif
