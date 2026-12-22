<?php

namespace App\Http\Controllers;

use App\Models\Board;
use App\Models\BoardColumn;
use App\Models\BoardItem;
use App\Models\User;
use App\Services\AutomationEngine;
use App\Support\Notify;
use App\Support\Uploads;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** #17 items, #21 item panel, #27 drag-and-drop and bulk edit, #63 comments and @mentions. */
class BoardItemController extends Controller
{
    public function __construct(private AutomationEngine $engine) {}

    public function store(Request $request, Board $board)
    {
        $this->authorize('edit-board', $board);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'board_group_id' => ['required', Rule::exists('board_groups', 'id')->where('board_id', $board->id)],
        ]);
        $item = $board->items()->create($data + ['created_by' => $request->user()->id, 'position' => (int) $board->items()->where('board_group_id', $data['board_group_id'])->max('position') + 1]);
        // New items start as "Not started" so status pills and widgets count them.
        if ($status = $board->statusColumn()) {
            $item->setValue($status, $status->labels()[0]['label'] ?? null);
        }
        $board->log('Created “'.$item->title.'”', $item);
        $this->engine->fire('item_created', $item->load('values'));
        $board->touch();

        return $request->expectsJson() ? response()->json(['id' => $item->id]) : back();
    }

    public function update(Request $request, Board $board, BoardItem $item)
    {
        $this->authorizeItem($board, $item);
        $data = $request->validate(['title' => ['required', 'string', 'max:255']]);
        $old = $item->title;
        $item->update($data);
        if ($old !== $item->title) {
            $board->log('Renamed “'.$old.'” to “'.$item->title.'”', $item);
        }

        return $request->expectsJson() ? response()->json(['ok' => true]) : back();
    }

    /** Set one cell. Used by inline edits in table view, the item panel and kanban drops. */
    public function value(Request $request, Board $board, BoardItem $item)
    {
        $this->authorizeItem($board, $item);
        $data = $request->validate(['column_id' => ['required', 'integer'], 'value' => ['nullable', 'string', 'max:2000']]);
        $column = $board->columns()->findOrFail($data['column_id']);
        if ($column->isDeadline() && filled($data['value'] ?? null)) {
            $new = $column->normalize($data['value']);
            if ($new && $new < today()->toDateString() && $new !== $item->value($column)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['value' => $column->title.' cannot be in the past. Pick today or a later date.']);
            }
        }
        $value = $this->setValue($board, $item, $column, $data['value'] ?? null);

        return $request->expectsJson() ? response()->json(['value' => $value, 'color' => $column->type === 'status' ? $column->colorFor($value) : null]) : back();
    }

    /** Drag-and-drop: change group and order, or the status lane in kanban. */
    public function move(Request $request, Board $board, BoardItem $item)
    {
        $this->authorizeItem($board, $item);
        $data = $request->validate([
            'board_group_id' => ['nullable', Rule::exists('board_groups', 'id')->where('board_id', $board->id)],
            'order' => ['nullable', 'array'],
            'order.*' => ['integer'],
            'status' => ['nullable', 'string', 'max:60'],
        ]);
        if (! empty($data['board_group_id']) && $data['board_group_id'] != $item->board_group_id) {
            $item->update(['board_group_id' => $data['board_group_id']]);
            $board->log('Moved “'.$item->title.'” to '.$item->group->title, $item);
        }
        foreach ($data['order'] ?? [] as $pos => $id) {
            $board->items()->whereKey($id)->update(['position' => $pos]);
        }
        if (array_key_exists('status', $data) && $data['status'] !== null && ($status = $board->statusColumn())) {
            $this->setValue($board, $item, $status, $data['status']);
        }

        return response()->json(['ok' => true]);
    }

    public function bulk(Request $request, Board $board)
    {
        $this->authorize('edit-board', $board);
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
            'action' => ['required', Rule::in(['status', 'group', 'person', 'delete'])],
            'value' => ['nullable', 'string', 'max:255'],
        ]);
        $items = $board->items()->whereIn('id', $data['ids'])->with('values')->get();
        foreach ($items as $item) {
            match ($data['action']) {
                'status' => $board->statusColumn() && $this->setValue($board, $item, $board->statusColumn(), $data['value']),
                'person' => ($col = $board->columns()->where('type', 'person')->first()) && $this->setValue($board, $item, $col, $data['value']),
                'group' => $board->groups()->whereKey($data['value'])->exists() && $item->update(['board_group_id' => (int) $data['value']]),
                'delete' => $item->delete(),
            };
        }
        $board->log(ucfirst($data['action']).' changed on '.$items->count().' item(s)');

        return back()->with('status', 'Updated '.$items->count().' item(s).');
    }

    public function destroy(Board $board, BoardItem $item)
    {
        $this->authorizeItem($board, $item);
        $item->delete();
        $board->log('Deleted “'.$item->title.'”', $item);

        return redirect()->route('boards.show', $board)->with('status', 'Item deleted.')->with('undo', route('items.restore', [$board, $item->id]));
    }

    public function restore(Board $board, int $item)
    {
        $this->authorize('edit-board', $board);
        $model = $board->items()->onlyTrashed()->findOrFail($item);
        $model->restore();
        $board->log('Restored “'.$model->title.'”', $model);

        return back()->with('status', 'Item restored.');
    }

    public function comment(Request $request, Board $board, BoardItem $item)
    {
        $this->authorize('view-board', $board);
        abort_unless($item->board_id === $board->id, 404);
        abort_if($request->user()->isParent(), 403);
        $data = $request->validate(['body' => ['required', 'string', 'max:10000'], 'file' => Uploads::rule()]);
        if ($request->hasFile('file')) {
            [$data['file_path'], $data['file_name']] = Uploads::store($request->file('file'), 'board-files/'.$board->id);
        }
        unset($data['file']);
        $item->updates()->create($data + ['user_id' => $request->user()->id]);
        $board->log('Commented on “'.$item->title.'”', $item);
        $url = route('boards.show', ['board' => $board, 'item' => $item->id]);
        Notify::mentions($data['body'], $board->people(), $request->user()->name.' mentioned you on '.$board->name, $url);
        // Also tell the people assigned to the item.
        $assigned = User::whereIn('id', $board->columns()->where('type', 'person')->get()->map(fn ($c) => $item->load('values')->value($c))->filter())->get();
        Notify::send($assigned, 'New update on “'.$item->title.'”', mb_substr($data['body'], 0, 200), $url, 'message');

        return back();
    }

    private function setValue(Board $board, BoardItem $item, BoardColumn $column, ?string $raw): ?string
    {
        $item->loadMissing('values');
        $old = $item->value($column);
        $value = $item->setValue($column, $raw);
        if ($old === $value) {
            return $value;
        }
        $label = fn ($v) => $column->type === 'person' ? (User::find($v)?->name ?? '–') : ($v ?? '–');
        $board->log($column->title.': '.$label($old).' → '.$label($value), $item);
        $board->touch();
        if ($column->type === 'status') {
            $this->engine->fire('status_changed', $item, ['status' => $value]);
        }
        if ($column->type === 'person' && $value) {
            Notify::send(User::find($value), 'You were assigned: '.$item->title, $board->name, route('boards.show', ['board' => $board, 'item' => $item->id]), 'board');
        }

        return $value;
    }

    private function authorizeItem(Board $board, BoardItem $item): void
    {
        abort_unless($item->board_id === $board->id, 404);
        $this->authorize('edit-board', $board);
    }
}
