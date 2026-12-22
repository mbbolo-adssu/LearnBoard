@use('App\Support\Ui')
<x-layouts.app :title="'Automations · '.$board->name">
    <div class="page-head"><div><div class="small"><a href="{{ route('boards.show', $board) }}">← {{ $board->name }}</a></div><h1>⚡ Automations</h1><div class="sub">When something happens on this board, LearnBoard does the next step for you.</div></div></div>
    <div class="grid grid-main">
        <div>
            <div class="card">
                <h2>Rules on this board</h2>
                @forelse ($automations as $a)
                    @if ($loop->first)<ul class="list">@endif
                    <li><div><strong>{{ $a->name }}</strong> {{ $a->active ? Ui::pill('On', '#22A06B') : Ui::pill('Paused', '#9AA3B2') }}
                        <div class="small">{{ $a->describe() }}</div>
                        <div class="small muted">Ran {{ $a->logs_count }} time(s){{ $a->last_run_at ? ' · last '.$a->last_run_at->diffForHumans() : '' }}</div></div>
                        <div class="actions"><form method="post" action="{{ route('automations.toggle', [$board, $a]) }}">@csrf<button class="btn btn-sm btn-secondary">{{ $a->active ? 'Pause' : 'Resume' }}</button></form>
                            <form method="post" action="{{ route('automations.destroy', [$board, $a]) }}" data-confirm="Delete this automation?">@csrf @method('delete')<button class="btn btn-sm btn-ghost">Delete</button></form></div></li>
                    @if ($loop->last)</ul>@endif
                @empty
                    <div class="empty"><strong>No automations yet.</strong>Switch on a recipe or build your own.</div>
                @endforelse
            </div>

            <div class="card">
                <h2>Recipes</h2>
                <div class="grid grid-2">
                    @foreach ($recipes as $key => $r)
                        <form method="post" action="{{ route('automations.recipe', $board) }}" class="card" style="margin:0;box-shadow:none">@csrf<input type="hidden" name="recipe" value="{{ $key }}">
                            <strong>{{ $r['name'] }}</strong><p class="small muted">{{ $r['help'] }}</p><button class="btn btn-sm btn-secondary">Turn on</button></form>
                    @endforeach
                </div>
            </div>

            <div class="card">
                <h2>Run log</h2>
                @forelse ($logs as $l)
                    @if ($loop->first)<table class="table"><thead><tr><th>When</th><th>Rule</th><th>Item</th><th>Result</th></tr></thead><tbody>@endif
                    <tr><td class="small nowrap">{{ $l->created_at->format('M j, g:i A') }}</td><td>{{ $l->automation->name }}</td><td class="small">{{ $l->item?->title ?? '–' }}</td>
                        <td class="small">{{ Ui::pill(ucfirst($l->status), ['success' => '#22A06B', 'skipped' => '#9AA3B2', 'failed' => '#E5484D'][$l->status] ?? '#9AA3B2') }} {{ $l->message }}</td></tr>
                    @if ($loop->last)</tbody></table>@endif
                @empty
                    <p class="small muted">Nothing has run yet.</p>
                @endforelse
                <p class="small muted" style="margin:.8rem 0 0">Date and scheduled rules run every hour (the server needs <code>php artisan schedule:run</code> in cron).</p>
            </div>
        </div>

        <form class="card" method="post" action="{{ route('automations.store', $board) }}">@csrf
            <h2>Build your own</h2>
            <div class="field"><label for="a_name">Name</label><input id="a_name" type="text" name="name" required placeholder="Remind owner when stuck"></div>
            <fieldset style="border:1px solid var(--line);border-radius:var(--radius);padding:.8rem;margin-bottom:1rem"><legend style="font-weight:700">When…</legend>
                <select name="trigger_type" aria-label="Trigger">@foreach (\App\Models\Automation::TRIGGERS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                @if ($board->statusColumn())<div class="field" style="margin-top:.5rem"><label for="t_status">Status (for “status changes to”)</label><select id="t_status" name="trigger_status"><option value="">Any status</option>@foreach ($board->statusColumn()->labels() as $l)<option>{{ $l['label'] }}</option>@endforeach</select></div>@endif
                <div class="field"><label for="t_off">Days from the date (for “date arrives”)</label><input id="t_off" type="number" name="offset_days" value="0" min="-60" max="60"><div class="hint">−2 = two days before, 1 = one day after. Uses the {{ $board->dateColumn()?->title ?? 'first Date' }} column.</div></div>
                <div class="form-row"><div class="field"><label for="t_freq">Repeat (for recurring)</label><select id="t_freq" name="frequency"><option value="daily">Every day</option><option value="weekly">Every week</option></select></div>
                    <div class="field"><label for="t_wd">On</label><select id="t_wd" name="weekday">@foreach (['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'] as $i => $d)<option value="{{ $i }}" @selected($i === 1)>{{ $d }}</option>@endforeach</select></div></div>
            </fieldset>
            <fieldset style="border:1px solid var(--line);border-radius:var(--radius);padding:.8rem;margin-bottom:1rem"><legend style="font-weight:700">Then…</legend>
                <select name="action_type" aria-label="Action">@foreach (\App\Models\Automation::ACTIONS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                <div class="form-row" style="margin-top:.5rem"><div class="field"><label for="a_target">Notify</label><select id="a_target" name="target"><option value="person">Assigned person</option><option value="owner">Board owner</option><option value="everyone">Everyone on the board</option></select></div>
                    <div class="field"><label for="a_msg">Message</label><input id="a_msg" type="text" name="message" placeholder="Heads up"></div></div>
                @if ($board->statusColumn())<div class="field"><label for="a_status">Set status to</label><select id="a_status" name="action_status">@foreach ($board->statusColumn()->labels() as $l)<option>{{ $l['label'] }}</option>@endforeach</select></div>@endif
                <div class="field"><label for="a_group">Group (move / create)</label><select id="a_group" name="group_id">@foreach ($board->groups as $g)<option value="{{ $g->id }}">{{ $g->title }}</option>@endforeach</select></div>
                <div class="field"><label for="a_user">Assign</label><select id="a_user" name="user_id"><option value="">–</option>@foreach ($people as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select></div>
                <div class="field"><label for="a_title">New item title</label><input id="a_title" type="text" name="item_title" placeholder="Weekly check-in {date}"></div>
            </fieldset>
            <button class="btn">Turn on automation</button>
        </form>
    </div>
</x-layouts.app>
