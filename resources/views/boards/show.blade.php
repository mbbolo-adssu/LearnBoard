@use('App\Support\Ui')
@php($status = $board->statusColumn())
@php($dateCol = $board->dateColumn())
@php($personCol = $board->columns->firstWhere('type', 'person'))
@php($q = fn (array $extra) => request()->fullUrlWithQuery(array_merge(['item' => null], $extra)))
<x-layouts.app :title="$board->name">
    @if ($courseBoards->isNotEmpty())
        @include('courses._nav', ['course' => $board->course])
        <nav class="board-switch" aria-label="Boards in this course">
            <a href="{{ route('courses.board', $board->course) }}" @if ($board->isPlanner()) aria-current="page" @endif>{{ Ui::icon('calendar') }} Course planner</a>
            @include('courses._team-switch', ['teams' => $courseBoards->where('kind', 'team')->values(), 'currentId' => $board->id])
        </nav>
        @if ($board->isPlanner())
            <p class="flash flash-info">These are your own to-dos for this course, as a full board (table, kanban, calendar, automations). Lessons, activities, quizzes and online classes appear on the <a href="{{ route('courses.board', $board->course) }}">course planner</a> by themselves; you don’t need to add them here.</p>
        @endif
    @endif
    <div @class(['page-head', 'board-in-course' => $courseBoards->isNotEmpty()])>
        <div>
            <div class="small" style="font-weight:700;color:var(--indigo-700)">@if ($board->course && $courseBoards->isEmpty())<a href="{{ route('courses.show', $board->course) }}">{{ $board->course->code }}</a> · @endif{{ $board->isTeam() ? "Team board" : ($board->isPlanner() ? "Course planner to-dos" : \App\Models\Board::VISIBILITY[$board->visibility]) }}@if ($board->is_template) · <span class="badge badge-teal">Template</span>@endif</div>
            @if ($courseBoards->isNotEmpty())<h2>{{ $board->name }}</h2>@else<h1>{{ $board->name }}</h1>@endif
            @if ($board->description)<div class="sub">{{ $board->description }}</div>@endif
        </div>
        <div class="actions">
            @if ($canManage)<a class="btn btn-secondary" href="{{ route('automations.index', $board) }}">⚡ Automations</a>@endif
            @unless (auth()->user()->isParent())
                <details class="dd"><summary class="btn btn-secondary">More</summary>
                    <div class="dd-panel user-menu" style="width:260px">
                        <form method="post" action="{{ route('boards.duplicate', $board) }}">@csrf<button>Duplicate board</button></form>
                        @if (auth()->user()->isStaff())<form method="post" action="{{ route('boards.duplicate', $board) }}">@csrf<input type="hidden" name="as_template" value="1"><button>Save as template</button></form>@endif
                        @if ($canManage)
                            <a href="#settings" onclick="document.getElementById('settings').open = true">Board settings</a>
                            <form method="post" action="{{ route('boards.destroy', $board) }}" data-confirm="Move this board to the trash?">@csrf @method('delete')<button style="color:#B42318">Delete board</button></form>
                        @endif
                    </div></details>
            @endunless
        </div>
    </div>

    @if ($team)
        @include('boards._team-panel')
    @endif

    <form class="board-bar" method="get" role="search" aria-label="Filter items">
        <input type="hidden" name="view" value="{{ $view }}">
        <span class="seg" role="tablist" aria-label="Views">@foreach (\App\Http\Controllers\BoardController::VIEWS as $k => $label)<a role="tab" aria-selected="{{ $view === $k ? 'true' : 'false' }}" href="{{ $q(['view' => $k]) }}" @class(['active' => $view === $k])>{{ $label }}</a>@endforeach</span>
        <label for="f_q" class="sr-only">Search items</label><input id="f_q" type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Search items">
        @if ($status)
            <label for="f_s" class="sr-only">Status</label>
            <select id="f_s" name="status" data-autosubmit><option value="">Any status</option>@foreach ($status->labels() as $l)<option @selected(($filters['status'] ?? '') === $l['label'])>{{ $l['label'] }}</option>@endforeach<option value="__none" @selected(($filters['status'] ?? '') === '__none')>No status</option></select>
        @endif
        @if ($personCol)
            <label for="f_p" class="sr-only">Person</label>
            <select id="f_p" name="person" data-autosubmit><option value="">Anyone</option>@foreach ($people as $p)<option value="{{ $p->id }}" @selected(($filters['person'] ?? '') == $p->id)>{{ $p->name }}</option>@endforeach</select>
        @endif
        <label for="f_g" class="sr-only">Group</label>
        <select id="f_g" name="group" data-autosubmit><option value="">All groups</option>@foreach ($board->groups as $g)<option value="{{ $g->id }}" @selected(($filters['group'] ?? '') == $g->id)>{{ $g->title }}</option>@endforeach</select>
        <label for="f_sort" class="sr-only">Sort by</label>
        <select id="f_sort" name="sort" data-autosubmit><option value="">Manual order</option><option value="title" @selected(($filters['sort'] ?? '') === 'title')>Sort: Item name</option>@foreach ($board->columns as $c)<option value="{{ $c->id }}" @selected(($filters['sort'] ?? '') == $c->id)>Sort: {{ $c->title }}</option>@endforeach</select>
        @if (! empty($filters['sort']))<select name="dir" data-autosubmit aria-label="Sort direction"><option value="asc">A→Z / low→high</option><option value="desc" @selected(($filters['dir'] ?? '') === 'desc')>Z→A / high→low</option></select>@endif
        <label class="check small"><input type="checkbox" name="mine" value="1" data-autosubmit @checked(! empty($filters['mine']))> Assigned to me</label>
        <button class="btn btn-sm btn-secondary no-js-only">Apply</button>
        @if (array_filter($filters))<a class="btn btn-sm btn-ghost" href="{{ route('boards.show', [$board, 'view' => $view]) }}">Clear</a>@endif
    </form>
    <div class="row small" style="margin:-.4rem 0 1rem">
        @foreach ($savedViews as $sv)
            <span class="row" style="gap:.2rem"><a class="badge" href="{{ route('boards.show', array_merge(['board' => $board->id], $sv->query)) }}">★ {{ $sv->name }}</a>
                <form method="post" action="{{ route('boards.views.destroy', [$board, $sv]) }}">@csrf @method('delete')<button class="btn-link small" aria-label="Delete saved view {{ $sv->name }}">✕</button></form></span>
        @endforeach
        <details class="dd"><summary class="btn-link small">+ Save this view</summary>
            <form class="dd-panel" style="left:0;right:auto;width:260px;padding:.8rem" method="post" action="{{ route('boards.views.store', $board) }}">@csrf
                @foreach (array_merge(['view' => $view], array_filter($filters)) as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
                <label for="sv_name">View name</label><input id="sv_name" type="text" name="name" required maxlength="60" placeholder="My late items"><button class="btn btn-sm" style="margin-top:.5rem">Save</button></form></details>
    </div>

    @if ($view === 'table')
        @foreach ($board->groups as $group)
            @php($groupItems = $items->where('board_group_id', $group->id))
            @continue(! empty($filters['group']) && $filters['group'] != $group->id)
            <section class="group" style="--gc:{{ $group->color }}" aria-label="{{ $group->title }}">
                <div class="group-title">
                    @if ($canManage)
                        <details class="dd"><summary style="cursor:pointer">{{ $group->title }} ▾</summary>
                            <div class="dd-panel" style="left:0;right:auto;width:280px;padding:.8rem;color:var(--ink);font-family:var(--font);font-weight:400">
                                <form method="post" action="{{ route('boards.groups.update', [$board, $group]) }}">@csrf @method('put')
                                    <label>Group name</label><input type="text" name="title" value="{{ $group->title }}" required>
                                    <label style="margin-top:.5rem">Colour</label><input type="color" name="color" value="{{ $group->color }}">
                                    <button class="btn btn-sm" style="margin-top:.5rem">Save</button></form>
                                <form method="post" action="{{ route('boards.groups.destroy', [$board, $group]) }}" data-confirm="Delete this group and its items?" style="margin-top:.5rem">@csrf @method('delete')<button class="btn btn-sm btn-danger">Delete group</button></form>
                            </div></details>
                    @else
                        <span>{{ $group->title }}</span>
                    @endif
                    <span class="count">{{ $groupItems->count() }} {{ \Illuminate\Support\Str::plural('item', $groupItems->count()) }}</span>
                </div>
                <div class="table-wrap">
                <table class="btable">
                    <thead><tr>
                        @if ($canEdit)<th class="sel"><input type="checkbox" class="group-check" aria-label="Select all in {{ $group->title }}"></th>@endif
                        <th>Item</th>
                        @foreach ($board->columns as $column)
                            <th>@if ($canManage)
                                <details class="dd"><summary style="cursor:pointer">{{ $column->title }} ▾</summary>
                                    <div class="dd-panel" style="left:0;right:auto;width:290px;padding:.8rem;text-transform:none;letter-spacing:0;color:var(--ink);font-size:.9rem;font-weight:400">
                                        <form method="post" action="{{ route('boards.columns.update', [$board, $column]) }}">@csrf @method('put')
                                            <label>Column name</label><input type="text" name="title" value="{{ $column->title }}" required>
                                            @if ($column->type === 'status')
                                                <label style="margin-top:.5rem">Labels (one per line: Label|#colour)</label>
                                                <textarea name="labels" rows="5">{{ collect($column->labels())->map(fn ($l) => $l['label'].'|'.$l['color'])->implode("\n") }}</textarea>
                                            @endif
                                            <button class="btn btn-sm" style="margin-top:.5rem">Save</button></form>
                                        <div class="row" style="margin-top:.5rem">
                                            <form method="post" action="{{ route('boards.columns.update', [$board, $column]) }}">@csrf @method('put')<input type="hidden" name="direction" value="left"><button class="btn btn-sm btn-ghost">← Move</button></form>
                                            <form method="post" action="{{ route('boards.columns.update', [$board, $column]) }}">@csrf @method('put')<input type="hidden" name="direction" value="right"><button class="btn btn-sm btn-ghost">Move →</button></form>
                                            <form method="post" action="{{ route('boards.columns.destroy', [$board, $column]) }}" data-confirm="Delete this column and its values?">@csrf @method('delete')<button class="btn btn-sm btn-danger">Delete</button></form>
                                        </div>
                                    </div></details>
                                @else {{ $column->title }} @endif</th>
                        @endforeach
                        @if ($canManage && $loop->first)
                            <th><details class="dd"><summary style="cursor:pointer" aria-label="Add column">＋</summary>
                                <form class="dd-panel" method="post" action="{{ route('boards.columns.store', $board) }}" style="width:240px;padding:.8rem;text-transform:none;letter-spacing:0;color:var(--ink);font-weight:400">@csrf
                                    <label>New column</label><input type="text" name="title" placeholder="Column name" required>
                                    <select name="type" style="margin-top:.4rem" aria-label="Column type">@foreach (\App\Models\BoardColumn::TYPES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                                    <button class="btn btn-sm" style="margin-top:.5rem">Add column</button></form></details></th>
                        @elseif ($canManage)<th></th>@endif
                    </tr></thead>
                    <tbody data-drop-group="{{ $group->id }}" data-color="{{ $group->color }}">
                    @foreach ($groupItems as $item)
                        <tr data-id="{{ $item->id }}" @if ($canEdit && empty($filters['sort'])) draggable="true" data-move-url="{{ route('items.move', [$board, $item]) }}" @endif>
                            @if ($canEdit)<td class="sel"><input type="checkbox" class="row-check" value="{{ $item->id }}" aria-label="Select {{ $item->title }}"></td>@endif
                            <td class="title-cell"><div class="row" style="gap:.3rem;flex-wrap:nowrap">
                                @if ($canEdit && empty($filters['sort']))<span class="drag-handle" aria-hidden="true" title="Drag to reorder">⋮⋮</span>@endif
                                @if ($canEdit)
                                    <input class="cell-input" style="font-weight:600" type="text" value="{{ $item->title }}" data-title-url="{{ route('items.update', [$board, $item]) }}" aria-label="Item name">
                                @else
                                    <span class="item-link">{{ $item->title }}</span>
                                @endif
                                <a class="btn btn-sm btn-ghost" href="{{ $q(['item' => $item->id]) }}" aria-label="Open {{ $item->title }}" title="Open item">↗</a>
                            </div></td>
                            @foreach ($board->columns as $column)<td>@include('boards._cell')</td>@endforeach
                            @if ($canManage)<td></td>@endif
                        </tr>
                    @endforeach
                    @if ($canEdit)
                        <tr class="add-row"><td colspan="{{ $board->columns->count() + 3 }}">
                            <form method="post" action="{{ route('items.store', $board) }}" class="row" style="gap:.4rem">@csrf<input type="hidden" name="board_group_id" value="{{ $group->id }}">
                                <label for="new{{ $group->id }}" class="sr-only">New item in {{ $group->title }}</label>
                                <input id="new{{ $group->id }}" type="text" name="title" placeholder="+ Add item" required maxlength="255" style="max-width:340px"><button class="btn btn-sm btn-secondary">Add</button></form>
                        </td></tr>
                    @elseif ($groupItems->isEmpty())
                        <tr><td colspan="{{ $board->columns->count() + 1 }}" class="muted small">No items.</td></tr>
                    @endif
                    </tbody>
                </table></div>
            </section>
        @endforeach
        @if ($canManage)
            <form method="post" action="{{ route('boards.groups.store', $board) }}" class="row" style="margin-bottom:1rem">@csrf
                <label for="ng" class="sr-only">New group name</label><input id="ng" type="text" name="title" placeholder="New group, e.g. Week 4" required style="max-width:280px">
                <input type="color" name="color" value="#C8961A" aria-label="Group colour"><button class="btn btn-secondary btn-sm">Add group</button></form>
        @endif

    @elseif ($view === 'kanban')
        @if (! $status)
            <div class="card empty"><strong>Kanban needs a Status column.</strong>{{ $canManage ? 'Add one from the table view.' : '' }}</div>
        @else
            <div class="kanban">
                @foreach (array_merge([['label' => '', 'color' => '#9AA3B2']], $status->labels()) as $lane)
                    @php($laneItems = $items->filter(fn ($i) => ($i->value($status) ?? '') === $lane['label']))
                    @continue($lane['label'] === '' && $laneItems->isEmpty())
                    <section class="lane" @if ($canEdit) data-drop-status="{{ $lane['label'] }}" @endif aria-label="{{ $lane['label'] ?: 'No status' }}">
                        <div class="lane-head">{{ Ui::pill($lane['label'] ?: 'No status', $lane['color']) }}<span class="lane-count small muted">{{ $laneItems->count() }}</span></div>
                        <div class="lane-cards">
                            @foreach ($laneItems as $item)
                                @php($g = $board->groups->firstWhere('id', $item->board_group_id))
                                <article class="kcard" style="--gc:{{ $g?->color }}" @if ($canEdit) draggable="true" data-move-url="{{ route('items.move', [$board, $item]) }}" data-id="{{ $item->id }}" @endif>
                                    <a href="{{ $q(['item' => $item->id]) }}">{{ $item->title }}</a>
                                    <div class="meta"><span>{{ $g?->title }}</span>
                                        <span class="row" style="gap:.3rem">@if ($dateCol && $item->value($dateCol))<span>{{ \Illuminate\Support\Carbon::parse($item->value($dateCol))->format('M j') }}</span>@endif
                                            @if ($personCol && ($pid = $item->value($personCol)) && isset($byId[$pid])){{ Ui::avatar($byId[$pid], 'sm') }}@endif</span></div>
                                    @if ($canEdit)
                                        <label class="sr-only" for="mv{{ $item->id }}">Move {{ $item->title }} to status</label>
                                        <select id="mv{{ $item->id }}" class="sr-only" data-move-select="status" data-url="{{ route('items.move', [$board, $item]) }}">@foreach ($status->labels() as $l)<option @selected($lane['label'] === $l['label'])>{{ $l['label'] }}</option>@endforeach</select>
                                    @endif
                                </article>
                            @endforeach
                        </div>
                    </section>
                @endforeach
            </div>
            @if ($canEdit)<p class="small muted">Drag cards between columns to change their status.</p>@endif
        @endif

    @elseif ($view === 'calendar')
        @if (! $dateCol)
            <div class="card empty"><strong>Calendar view needs a Date column.</strong>{{ $canManage ? 'Add one from the table view.' : '' }}</div>
        @else
            @php($m = $month ? \Illuminate\Support\Carbon::createFromFormat('Y-m', $month)->startOfMonth() : now()->startOfMonth())
            @php($byDate = $items->filter(fn ($i) => $i->value($dateCol))->groupBy(fn ($i) => $i->value($dateCol)))
            <div class="row between" style="margin-bottom:.6rem"><h2 style="margin:0">{{ $m->format('F Y') }}</h2>
                <div class="actions"><a class="btn btn-sm btn-secondary" href="{{ $q(['month' => $m->copy()->subMonth()->format('Y-m')]) }}">‹</a><a class="btn btn-sm btn-secondary" href="{{ $q(['month' => $m->copy()->addMonth()->format('Y-m')]) }}">›</a></div></div>
            <div class="calendar">
                @foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $d)<div class="dow">{{ $d }}</div>@endforeach
                @for ($day = $m->copy()->startOfWeek(\Illuminate\Support\Carbon::SUNDAY); $day->lte($m->copy()->endOfMonth()->endOfWeek(\Illuminate\Support\Carbon::SATURDAY)); $day->addDay())
                    <div @class(['day', 'other' => $day->month !== $m->month, 'today' => $day->isToday()])><span class="d">{{ $day->day }}</span>
                        @foreach ($byDate[$day->toDateString()] ?? [] as $item)
                            @php($c = $status ? $status->colorFor($item->value($status)) : '#0B5D1E')
                            <a class="ev" style="border-color:{{ $c }};background:{{ $c }}22" href="{{ $q(['item' => $item->id]) }}">{{ $item->title }}</a>
                        @endforeach
                    </div>
                @endfor
            </div>
        @endif

    @else {{-- timeline --}}
        @if (! $dateCol)
            <div class="card empty"><strong>Timeline view needs a Date column.</strong></div>
        @else
            @php($dated = $items->filter(fn ($i) => $i->value($dateCol)))
            @if ($dated->isEmpty())
                <div class="card empty"><strong>No dated items yet.</strong>Give items a {{ $dateCol->title }} to see them on the timeline.</div>
            @else
                @php($starts = $dated->map(fn ($i) => $i->created_at->copy()->startOfDay()))
                @php($ends = $dated->map(fn ($i) => \Illuminate\Support\Carbon::parse($i->value($dateCol))))
                @php($from = $starts->merge($ends)->min()->copy()->subDays(2))
                @php($to = $starts->merge($ends)->max()->copy()->addDays(3))
                @php($span = max(1, $from->diffInDays($to)))
                @php($pct = fn ($d) => round(max(0, min(100, $from->diffInDays($d) / $span * 100)), 2))
                <div class="timeline">
                    <div class="tl-row tl-head"><div class="tl-label">Item</div><div class="tl-track">
                        @for ($t = $from->copy()->startOfWeek(); $t->lte($to); $t->addWeek())@if ($t->gte($from))<span class="tl-tick" style="left:{{ $pct($t) }}%">{{ $t->format('M j') }}</span>@endif @endfor
                    </div></div>
                    @foreach ($board->groups as $group)
                        @foreach ($dated->where('board_group_id', $group->id) as $item)
                            @php($s = $item->created_at->copy()->startOfDay())
                            @php($e = \Illuminate\Support\Carbon::parse($item->value($dateCol)))
                            @php($a = min($pct($s), $pct($e)))
                            @php($c = $status ? $status->colorFor($item->value($status)) : $group->color)
                            <div class="tl-row"><div class="tl-label"><a href="{{ $q(['item' => $item->id]) }}" style="color:var(--ink)">{{ $item->title }}</a></div>
                                <div class="tl-track">@if (now()->between($from, $to))<span class="tl-today" style="left:{{ $pct(now()) }}%" aria-hidden="true"></span>@endif
                                    <span class="tl-bar" style="left:{{ $a }}%;width:{{ max(1.5, abs($pct($e) - $pct($s))) }}%;background:{{ $c }}" title="{{ $s->format('M j') }} → {{ $e->format('M j') }}"></span></div></div>
                        @endforeach
                    @endforeach
                </div>
                <p class="small muted">Bars run from when each item was created to its {{ $dateCol->title }}. The coral line is today.</p>
            @endif
        @endif
    @endif

    @if ($canEdit)
        <form class="bulk-bar" method="post" action="{{ route('items.bulk', $board) }}" aria-label="Bulk edit">@csrf
            <span class="bulk-ids"></span><strong class="bulk-count">0 selected</strong>
            <label for="bulk_action" class="sr-only">Action</label>
            <select id="bulk_action" name="action">
                @if ($status)<option value="status">Set status</option>@endif
                @if ($personCol)<option value="person">Assign person</option>@endif
                <option value="group">Move to group</option><option value="delete">Delete</option></select>
            @if ($status)<select name="value" data-for="status" aria-label="Status">@foreach ($status->labels() as $l)<option>{{ $l['label'] }}</option>@endforeach</select>@endif
            @if ($personCol)<select name="value" data-for="person" aria-label="Person"><option value="">Nobody</option>@foreach ($people as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select>@endif
            <select name="value" data-for="group" aria-label="Group">@foreach ($board->groups as $g)<option value="{{ $g->id }}">{{ $g->title }}</option>@endforeach</select>
            <button class="btn btn-sm">Apply</button>
        </form>
    @endif

    @if ($trashed->isNotEmpty())
        <details class="card small" style="margin-top:1rem"><summary style="cursor:pointer;font-weight:600">Recently deleted ({{ $trashed->count() }})</summary>
            @foreach ($trashed as $t)<div class="row between" style="padding:.3rem 0"><span>{{ $t->title }} <span class="muted">· {{ $t->deleted_at->diffForHumans() }}</span></span>
                <form method="post" action="{{ route('items.restore', [$board, $t->id]) }}">@csrf<button class="btn btn-sm btn-secondary">Restore</button></form></div>@endforeach
        </details>
    @endif

    @if ($canManage)
        <details class="card" id="settings" style="margin-top:1rem"><summary style="cursor:pointer;font-weight:700">Board settings and permissions</summary>
            <form method="post" action="{{ route('boards.update', $board) }}" style="margin-top:1rem;max-width:560px">@csrf @method('put')
                <div class="field"><label for="bs_name">Name</label><input id="bs_name" type="text" name="name" value="{{ $board->name }}" required></div>
                <div class="field"><label for="bs_desc">Description</label><input id="bs_desc" type="text" name="description" value="{{ $board->description }}"></div>
                <div class="field"><label for="bs_vis">Who can see it</label><select id="bs_vis" name="visibility">@foreach (\App\Models\Board::VISIBILITY as $k => $v)<option value="{{ $k }}" @selected($board->visibility === $k)>{{ $v }}</option>@endforeach</select>
                    <div class="hint">“Course members” means the course's instructor, students and their guardians (read-only).</div></div>
                <div class="field"><label class="check"><input type="checkbox" name="members_can_edit" value="1" @checked($board->members_can_edit)> People who can see the board can also add and edit items</label>
                    <div class="hint">Only owners and instructors can change columns, groups and automations.</div></div>
                <button class="btn">Save settings</button>
            </form>
        </details>
    @endif

    @if ($openItem)
        <a class="drawer-backdrop" href="{{ $q(['item' => null]) }}" aria-label="Close item"></a>
        <aside class="drawer" role="dialog" aria-modal="true" aria-labelledby="drawer-title">
            <div class="drawer-head">
                <div style="flex:1"><div class="small muted">{{ $board->groups->firstWhere('id', $openItem->board_group_id)?->title }}</div>
                    @if ($canEdit)
                        <form method="post" action="{{ route('items.update', [$board, $openItem]) }}">@csrf @method('put')<label for="drawer-title" class="sr-only">Item name</label><input id="drawer-title" type="text" name="title" value="{{ $openItem->title }}" style="font-family:var(--font-head);font-weight:700;font-size:1.2rem;border:0;padding:0" onchange="this.form.submit()"></form>
                    @else
                        <h2 id="drawer-title" style="margin:0">{{ $openItem->title }}</h2>
                    @endif</div>
                <a class="btn btn-ghost btn-sm" href="{{ $q(['item' => null]) }}" data-close aria-label="Close">✕</a>
            </div>
            <div class="drawer-body">
                <dl class="kv">
                    @foreach ($board->columns as $column)
                        <dt>{{ $column->title }}</dt><dd>@include('boards._cell', ['item' => $openItem])</dd>
                    @endforeach
                    @if ($canEdit)
                        <dt>Group</dt><dd><select class="cell-input" data-move-select="group" data-url="{{ route('items.move', [$board, $openItem]) }}" aria-label="Group">@foreach ($board->groups as $g)<option value="{{ $g->id }}" @selected($g->id === $openItem->board_group_id)>{{ $g->title }}</option>@endforeach</select></dd>
                    @endif
                    <dt>Created</dt><dd class="small">{{ $openItem->created_at->format('M j, Y') }}{{ $openItem->creator ? ' by '.$openItem->creator->name : '' }}</dd>
                </dl>

                <h3>Updates</h3>
                @unless (auth()->user()->isParent())
                    <form method="post" action="{{ route('items.comment', [$board, $openItem]) }}" enctype="multipart/form-data" style="margin-bottom:1rem">@csrf
                        <label for="upd" class="sr-only">Write an update</label><textarea id="upd" name="body" rows="3" required placeholder="Write an update. Use @Name to mention someone."></textarea>
                        <div class="row between" style="margin-top:.4rem"><input type="file" name="file" aria-label="Attach a file" style="max-width:250px"><button class="btn btn-sm">Post update</button></div>
                    </form>
                @endunless
                @forelse ($openItem->updates as $u)
                    <div class="update"><div class="who">{{ Ui::avatar($u->author, 'sm') }}<strong>{{ $u->author->name }}</strong><span class="muted">· {{ $u->created_at->diffForHumans() }}</span></div>
                        <div class="small">{{ Ui::text($u->body) }}</div>
                        @if ($u->file_path)<div class="small" style="margin-top:.3rem">📎 <a href="{{ route('files.download', ['update', $u->id]) }}">{{ $u->file_name }}</a> @include('partials.preview-button', ['type' => 'update', 'id' => $u->id, 'name' => $u->file_name, 'class' => 'link-btn'])</div>@endif</div>
                @empty
                    <p class="small muted">No updates yet.</p>
                @endforelse

                <h3 style="margin-top:1.2rem">Activity</h3>
                <ul class="activity" style="list-style:none;margin:0">
                    @forelse ($itemActivity as $a)<li>{{ $a->description }} <span class="muted">· {{ $a->user?->name ?? 'Automation' }} · {{ $a->created_at->diffForHumans() }}</span></li>@empty<li class="muted">No activity yet.</li>@endforelse
                </ul>
                @if ($canEdit)
                    <form method="post" action="{{ route('items.destroy', [$board, $openItem]) }}" data-confirm="Delete this item?" style="margin-top:1.2rem">@csrf @method('delete')<button class="btn btn-sm btn-danger">Delete item</button></form>
                @endif
            </div>
        </aside>
    @endif
</x-layouts.app>
