<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Board;
use App\Models\BoardColumn;
use App\Models\BoardGroup;
use App\Models\BoardItem;
use App\Models\Course;
use App\Models\SavedView;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/** #16 boards, #17 groups, #18 columns, #19/#20 views, #22 filters and saved views, #23 permissions, #24 templates. */
class BoardController extends Controller
{
    public const VIEWS = ['table' => 'Table', 'kanban' => 'Kanban', 'calendar' => 'Calendar', 'timeline' => 'Timeline'];

    public function index(Request $request)
    {
        $user = $request->user();
        $boards = DashboardController::boardsFor($user)->with('course', 'owner:id,name', 'assignment:id,title')->withCount('items', 'members')->latest('updated_at')->get()->filter(fn (Board $b) => $b->canView($user))->values();
        $templates = Board::where('is_template', true)->where(fn ($q) => $q->where('visibility', 'everyone')->orWhere('owner_id', $user->id))->orderBy('name')->get();
        $courses = $this->courseChoices($user);

        return view('boards.index', compact('boards', 'templates', 'courses'));
    }

    public function store(Request $request)
    {
        $user = $request->user();
        abort_if($user->isParent(), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'course_id' => ['nullable', 'integer'],
            'visibility' => ['required', Rule::in(array_keys(Board::VISIBILITY))],
            'template_id' => ['nullable', 'integer'],
        ]);
        if (! empty($data['course_id'])) {
            abort_unless($this->courseChoices($user)->contains('id', (int) $data['course_id']), 403);
        }
        if ($user->isStudent() && $data['visibility'] === 'everyone') {
            $data['visibility'] = 'course';
        }
        $attrs = ['kind' => empty($data['course_id']) ? 'general' : 'team', 'name' => $data['name'], 'description' => $data['description'] ?? null, 'course_id' => $data['course_id'] ?? null, 'owner_id' => $user->id, 'visibility' => $data['visibility'], 'is_template' => false, 'members_can_edit' => $user->isStudent()];

        if (! empty($data['template_id'])) {
            $template = Board::where('is_template', true)->findOrFail($data['template_id']);
            abort_unless($template->visibility === 'everyone' || $template->owner_id === $user->id || $user->isAdmin(), 403);
            $board = $template->load('columns')->duplicate($attrs, withItems: true);
        } else {
            $board = Board::create($attrs);
            $board->columns()->createMany([
                ['title' => 'Status', 'type' => 'status', 'position' => 1],
                ['title' => 'Owner', 'type' => 'person', 'position' => 2],
                ['title' => 'Due date', 'type' => 'date', 'position' => 3],
            ]);
            $board->groups()->create(['title' => 'To do', 'position' => 0]);
        }
        if ($board->isTeam()) {
            $board->members()->syncWithoutDetaching([$user->id => ['role' => 'leader']]);
        }
        $board->log('Board created');

        return redirect()->route('boards.show', $board)->with('status', 'Board ready. Add your first item.');
    }

    public function show(Request $request, Board $board)
    {
        $this->authorize('view-board', $board);
        $user = $request->user();
        $board->load(['columns', 'groups', 'course.term', 'owner:id,name']);
        $view = array_key_exists($request->query('view'), self::VIEWS) ? $request->query('view') : 'table';

        $filters = $request->only(['q', 'status', 'person', 'group', 'sort', 'dir', 'mine']);
        $items = $this->filtered($board, $filters, $user);
        $people = $board->people();
        $openItem = $request->query('item') ? $board->items()->with(['values', 'updates.author:id,name', 'creator:id,name'])->find($request->query('item')) : null;

        return view('boards.show', [
            'board' => $board, 'view' => $view, 'items' => $items, 'filters' => $filters, 'people' => $people,
            'byId' => $people->keyBy('id'),
            'canEdit' => $user->can('edit-board', $board), 'canManage' => $user->can('manage-board', $board),
            'savedViews' => SavedView::where('board_id', $board->id)->where('user_id', $user->id)->get(),
            'openItem' => $openItem,
            'itemActivity' => $openItem ? $board->activities()->where('board_item_id', $openItem->id)->with('user:id,name')->limit(30)->get() : collect(),
            'trashed' => $user->can('edit-board', $board) ? $board->items()->onlyTrashed()->latest('deleted_at')->limit(5)->get() : collect(),
            'month' => $request->query('month'),
            // A course's board opens inside the course (course header and tabs), with a switcher when it has several boards
            'courseBoards' => $board->course && ! $board->is_template
                ? $board->course->boards()->where('is_template', false)->with('members:id,name')->orderBy('name')->get()->filter(fn (Board $b) => $b->canView($user))->values()
                : collect(),
            'team' => $board->isTeam() ? $this->teamStats($board) : null,
        ]);
    }

    /**
     * Team board panel: each member's share of the work (tasks they own, finished tasks, updates they posted)
     * and how far each stage (group) has got.
     */
    private function teamStats(Board $board): array
    {
        $board->load('members', 'assignment');
        $person = $board->columns->firstWhere('type', 'person');
        $status = $board->statusColumn();
        $items = $board->items()->with('values')->get();
        $updates = \App\Models\BoardItemUpdate::whereIn('board_item_id', $items->pluck('id'))->selectRaw('user_id, count(*) n')->groupBy('user_id')->pluck('n', 'user_id');
        $rows = $board->members->map(function ($m) use ($items, $person, $status, $updates) {
            $own = $items->filter(fn ($i) => (int) $i->value($person) === $m->id);
            $done = $own->filter(fn ($i) => $i->value($status) === 'Done')->count();
            $posts = (int) ($updates[$m->id] ?? 0);

            return ['user' => $m, 'role' => $m->pivot->role, 'tasks' => $own->count(), 'done' => $done, 'updates' => $posts, 'points' => $done * 3 + ($own->count() - $done) + $posts];
        });
        $total = max(1, $rows->sum('points'));
        $stages = $board->groups->map(function ($g) use ($items, $status) {
            $in = $items->where('board_group_id', $g->id);
            $done = $in->filter(fn ($i) => $i->value($status) === 'Done')->count();

            return ['title' => $g->title, 'color' => $g->color, 'done' => $done, 'total' => $in->count(), 'pct' => $in->count() ? (int) round($done / $in->count() * 100) : 0];
        });

        return [
            'rows' => $rows->map(fn ($r) => $r + ['share' => (int) round($r['points'] / $total * 100)])->sortByDesc('points')->values(),
            'stages' => $stages,
            'unassigned' => $items->filter(fn ($i) => ! $i->value($person))->count(),
            'candidates' => $board->course ? $board->course->students()->whereNotIn('users.id', $board->members->pluck('id'))->get(['users.id', 'name']) : collect(),
        ];
    }

    public function update(Request $request, Board $board)
    {
        $this->authorize('manage-board', $board);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'visibility' => ['required', Rule::in(array_keys(Board::VISIBILITY))],
        ]);
        $data['members_can_edit'] = $request->boolean('members_can_edit');
        $board->update($data);
        AuditLog::record('board.updated', $board, ['visibility' => $board->visibility, 'members_can_edit' => $board->members_can_edit]);

        return back()->with('status', 'Board settings saved.');
    }

    public function destroy(Board $board)
    {
        $this->authorize('manage-board', $board);
        $board->delete();
        AuditLog::record('board.deleted', $board);

        return redirect()->route('boards.index')->with('status', 'Board moved to the trash.');
    }

    /** Copy a board, or save it as a reusable template (#24). */
    public function duplicate(Request $request, Board $board)
    {
        $this->authorize('view-board', $board);
        $user = $request->user();
        abort_if($user->isParent(), 403);
        $asTemplate = $request->boolean('as_template');
        abort_if($asTemplate && ! $user->isStaff(), 403);
        $copy = $board->load('columns')->duplicate([
            'name' => $request->input('name') ?: $board->name.($asTemplate ? ' (template)' : ' (copy)'),
            'owner_id' => $user->id,
            'is_template' => $asTemplate,
            'visibility' => $asTemplate ? 'everyone' : 'private',
            'course_id' => $asTemplate ? null : $board->course_id,
        ], withItems: $request->boolean('with_items', true));

        return $asTemplate
            ? redirect()->route('boards.index')->with('status', 'Saved as template “'.$copy->name.'”.')
            : redirect()->route('boards.show', $copy)->with('status', 'Board copied.');
    }

    public function storeColumn(Request $request, Board $board)
    {
        $this->authorize('manage-board', $board);
        $data = $request->validate(['title' => ['required', 'string', 'max:60'], 'type' => ['required', Rule::in(array_keys(BoardColumn::TYPES))]]);
        $board->columns()->create($data + ['position' => (int) $board->columns()->max('position') + 1]);
        $board->log('Added column “'.$data['title'].'”');

        return back();
    }

    public function updateColumn(Request $request, Board $board, BoardColumn $column)
    {
        $this->authorize('manage-board', $board);
        abort_unless($column->board_id === $board->id, 404);
        if ($request->has('direction')) {
            $cols = $board->columns()->get()->values();
            $i = $cols->search(fn ($c) => $c->id === $column->id);
            $j = $request->input('direction') === 'left' ? $i - 1 : $i + 1;
            if (isset($cols[$j])) {
                $cols->each(fn ($c, $k) => $c->position = $k);
                [$cols[$i]->position, $cols[$j]->position] = [$cols[$j]->position, $cols[$i]->position];
                $cols[$i]->save();
                $cols[$j]->save();
            }

            return back();
        }
        $data = $request->validate(['title' => ['required', 'string', 'max:60'], 'labels' => ['nullable', 'string', 'max:2000']]);
        $column->title = $data['title'];
        if ($column->type === 'status' && isset($data['labels'])) {
            $labels = collect(preg_split('/\r?\n/', $data['labels']))->map(function ($line) {
                [$label, $color] = array_pad(array_map('trim', explode('|', $line, 2)), 2, null);

                return $label === '' ? null : ['label' => mb_substr($label, 0, 40), 'color' => preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $color) ? strtoupper($color) : '#9AA3B2'];
            })->filter()->unique('label')->values()->all();
            if ($labels) {
                $column->settings = ['labels' => $labels];
            }
        }
        $column->save();

        return back()->with('status', 'Column saved.');
    }

    public function destroyColumn(Board $board, BoardColumn $column)
    {
        $this->authorize('manage-board', $board);
        abort_unless($column->board_id === $board->id, 404);
        $board->log('Removed column “'.$column->title.'”');
        $column->delete();

        return back()->with('status', 'Column removed.');
    }

    public function storeGroup(Request $request, Board $board)
    {
        $this->authorize('manage-board', $board);
        $data = $request->validate(['title' => ['required', 'string', 'max:100'], 'color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/']]);
        $board->groups()->create(['title' => $data['title'], 'color' => $data['color'] ?? '#0B5D1E', 'position' => (int) $board->groups()->max('position') + 1]);

        return back();
    }

    public function updateGroup(Request $request, Board $board, BoardGroup $group)
    {
        $this->authorize('manage-board', $board);
        abort_unless($group->board_id === $board->id, 404);
        $group->update($request->validate(['title' => ['required', 'string', 'max:100'], 'color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/']]));

        return back();
    }

    public function destroyGroup(Board $board, BoardGroup $group)
    {
        $this->authorize('manage-board', $board);
        abort_unless($group->board_id === $board->id, 404);
        if ($board->groups()->count() <= 1) {
            return back()->withErrors(['group' => 'A board needs at least one group.']);
        }
        $board->log('Removed group “'.$group->title.'”');
        $group->delete();

        return back()->with('status', 'Group removed.');
    }

    public function saveView(Request $request, Board $board)
    {
        $this->authorize('view-board', $board);
        $data = $request->validate(['name' => ['required', 'string', 'max:60']]);
        SavedView::create(['board_id' => $board->id, 'user_id' => $request->user()->id, 'name' => $data['name'],
            'query' => array_filter($request->only(['view', 'q', 'status', 'person', 'group', 'sort', 'dir', 'mine']), fn ($v) => $v !== null && $v !== '')]);

        return back()->with('status', 'View saved.');
    }

    public function destroyView(Request $request, Board $board, SavedView $view)
    {
        abort_unless($view->board_id === $board->id && $view->user_id === $request->user()->id, 404);
        $view->delete();

        return back();
    }

    private function filtered(Board $board, array $f, $user): Collection
    {
        $items = $board->items()->with('values')->orderBy('position')->get();
        $status = $board->statusColumn();
        $personCols = $board->columns->where('type', 'person');

        if ($q = trim($f['q'] ?? '')) {
            $needle = mb_strtolower($q);
            $items = $items->filter(fn (BoardItem $i) => str_contains(mb_strtolower($i->title), $needle) || $i->values->contains(fn ($v) => str_contains(mb_strtolower((string) $v->value), $needle)));
        }
        if (($f['status'] ?? '') !== '' && $status) {
            $items = $items->filter(fn ($i) => ($i->value($status) ?? '') === ($f['status'] === '__none' ? '' : $f['status']));
        }
        $person = ! empty($f['mine']) ? (string) $user->id : ($f['person'] ?? '');
        if ($person !== '') {
            $items = $items->filter(fn ($i) => $personCols->contains(fn ($c) => $i->value($c) === $person));
        }
        if (! empty($f['group'])) {
            $items = $items->where('board_group_id', (int) $f['group']);
        }
        if (! empty($f['sort'])) {
            $col = $board->columns->firstWhere('id', (int) $f['sort']);
            $key = fn ($i) => $f['sort'] === 'title' ? mb_strtolower($i->title) : ($col && in_array($col->type, ['number', 'rating', 'progress']) ? (float) $i->value($col) : (string) $i->value($col));
            $items = ($f['dir'] ?? 'asc') === 'desc' ? $items->sortByDesc($key) : $items->sortBy($key);
        }

        return $items->values();
    }

    private function courseChoices($user)
    {
        return match (true) {
            $user->isAdmin() => Course::where('status', 'active')->orderBy('code')->get(),
            $user->isInstructor() => $user->teachingCourses()->where('status', 'active')->orderBy('code')->get(),
            default => $user->enrolledCourses()->where('courses.status', 'active')->wherePivot('status', 'active')->orderBy('code')->get(),
        };
    }
}
