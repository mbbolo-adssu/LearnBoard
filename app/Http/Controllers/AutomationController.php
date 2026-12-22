<?php

namespace App\Http\Controllers;

use App\Models\Automation;
use App\Models\Board;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** #28 rules, #29 recurring, #30 recipes, #31 log and on/off. */
class AutomationController extends Controller
{
    public const RECIPES = [
        'late_alert' => ['name' => 'Late-work alert', 'help' => 'When an item is marked Stuck, notify the board owner.', 'trigger_type' => 'status_changed', 'trigger_config' => ['status' => 'Stuck'], 'action_type' => 'notify', 'action_config' => ['target' => 'owner', 'message' => 'An item is stuck']],
        'due_reminder' => ['name' => 'Two-day due reminder', 'help' => 'Two days before the due date, notify the assigned person.', 'trigger_type' => 'date_arrived', 'trigger_config' => ['offset_days' => -2], 'action_type' => 'notify', 'action_config' => ['target' => 'person', 'message' => 'Due in 2 days']],
        'overdue' => ['name' => 'Mark overdue items', 'help' => 'One day after the due date, set status to Stuck.', 'trigger_type' => 'date_arrived', 'trigger_config' => ['offset_days' => 1], 'action_type' => 'set_status', 'action_config' => ['status' => 'Stuck']],
        'review_ping' => ['name' => 'Ready for review', 'help' => 'When status changes to In review, notify the board owner.', 'trigger_type' => 'status_changed', 'trigger_config' => ['status' => 'In review'], 'action_type' => 'notify', 'action_config' => ['target' => 'owner', 'message' => 'Ready for review']],
        'weekly_checkin' => ['name' => 'Weekly check-in', 'help' => 'Every Monday, create a “Weekly check-in” item.', 'trigger_type' => 'schedule', 'trigger_config' => ['frequency' => 'weekly', 'weekday' => 1], 'action_type' => 'create_item', 'action_config' => ['title' => 'Weekly check-in {date}']],
    ];

    public function index(Board $board)
    {
        $this->authorize('manage-board', $board);
        $board->load('columns', 'groups');

        return view('boards.automations', [
            'board' => $board,
            'automations' => $board->automations()->withCount('logs')->latest()->get(),
            'logs' => \App\Models\AutomationLog::whereIn('automation_id', $board->automations()->pluck('id'))->with('automation:id,name', 'item:id,title')->latest('created_at')->limit(40)->get(),
            'recipes' => self::RECIPES,
            'people' => $board->people(),
        ]);
    }

    public function store(Request $request, Board $board)
    {
        $this->authorize('manage-board', $board);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'trigger_type' => ['required', Rule::in(array_keys(Automation::TRIGGERS))],
            'trigger_status' => ['nullable', 'string', 'max:60'],
            'offset_days' => ['nullable', 'integer', 'between:-60,60'],
            'frequency' => ['nullable', Rule::in(['daily', 'weekly'])],
            'weekday' => ['nullable', 'integer', 'between:0,6'],
            'action_type' => ['required', Rule::in(array_keys(Automation::ACTIONS))],
            'target' => ['nullable', Rule::in(['person', 'owner', 'everyone'])],
            'message' => ['nullable', 'string', 'max:200'],
            'action_status' => ['nullable', 'string', 'max:60'],
            'group_id' => ['nullable', Rule::exists('board_groups', 'id')->where('board_id', $board->id)],
            'user_id' => ['nullable', 'integer'],
            'item_title' => ['nullable', 'string', 'max:200'],
        ]);
        $trigger = match ($data['trigger_type']) {
            'status_changed' => ['status' => $data['trigger_status'] ?: null],
            'date_arrived' => ['offset_days' => (int) ($data['offset_days'] ?? 0), 'column_id' => $board->dateColumn()?->id],
            'schedule' => ['frequency' => $data['frequency'] ?? 'daily', 'weekday' => (int) ($data['weekday'] ?? 1)],
            default => [],
        };
        $action = match ($data['action_type']) {
            'notify' => ['target' => $data['target'] ?? 'person', 'message' => $data['message'] ?? null],
            'set_status' => ['status' => $data['action_status']],
            'move_to_group' => ['group_id' => (int) $data['group_id']],
            'assign_person' => ['user_id' => $board->people()->contains('id', (int) $data['user_id']) ? (int) $data['user_id'] : null],
            'create_item' => ['title' => $data['item_title'] ?: 'New item', 'group_id' => $data['group_id'] ?? null],
        };
        $board->automations()->create(['name' => $data['name'], 'created_by' => $request->user()->id, 'trigger_type' => $data['trigger_type'], 'trigger_config' => $trigger, 'action_type' => $data['action_type'], 'action_config' => $action]);

        return back()->with('status', 'Automation is on.');
    }

    public function recipe(Request $request, Board $board)
    {
        $this->authorize('manage-board', $board);
        $recipe = self::RECIPES[$request->input('recipe')] ?? abort(404);
        $trigger = $recipe['trigger_config'];
        if ($recipe['trigger_type'] === 'date_arrived') {
            $trigger['column_id'] = $board->dateColumn()?->id;
            if (! $trigger['column_id']) {
                return back()->withErrors(['recipe' => 'Add a Date column to the board first.']);
            }
        }
        $board->automations()->create(['name' => $recipe['name'], 'created_by' => $request->user()->id, 'trigger_type' => $recipe['trigger_type'], 'trigger_config' => $trigger, 'action_type' => $recipe['action_type'], 'action_config' => $recipe['action_config']]);

        return back()->with('status', '“'.$recipe['name'].'” is on.');
    }

    public function toggle(Board $board, Automation $automation)
    {
        $this->authorize('manage-board', $board);
        abort_unless($automation->board_id === $board->id, 404);
        $automation->update(['active' => ! $automation->active]);

        return back()->with('status', $automation->active ? 'Automation resumed.' : 'Automation paused.');
    }

    public function destroy(Board $board, Automation $automation)
    {
        $this->authorize('manage-board', $board);
        abort_unless($automation->board_id === $board->id, 404);
        $automation->delete();

        return back()->with('status', 'Automation deleted.');
    }
}
