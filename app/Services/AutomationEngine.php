<?php

namespace App\Services;

use App\Models\Automation;
use App\Models\AutomationLog;
use App\Models\Board;
use App\Models\BoardItem;
use App\Models\User;
use App\Support\Notify;
use Illuminate\Support\Carbon;
use Throwable;

/** Runs trigger → action rules on boards (#28, #29, #31). */
class AutomationEngine
{
    private static int $depth = 0;

    /** Event-based triggers: item_created, status_changed. */
    public function fire(string $event, BoardItem $item, array $context = []): void
    {
        if (self::$depth >= 3) {
            return; // stop rules that keep triggering each other
        }
        self::$depth++;
        try {
            $rules = Automation::where('board_id', $item->board_id)->where('active', true)->where('trigger_type', $event)->get();
            foreach ($rules as $rule) {
                if ($event === 'status_changed') {
                    $wanted = $rule->trigger_config['status'] ?? null;
                    if ($wanted && $wanted !== ($context['status'] ?? null)) {
                        continue;
                    }
                }
                $this->run($rule, $item);
            }
        } finally {
            self::$depth--;
        }
    }

    /** Time-based triggers, run by the scheduler. Returns how many rules ran. */
    public function runScheduled(?Carbon $now = null): int
    {
        $now ??= now();
        $count = 0;
        foreach (Automation::where('active', true)->whereIn('trigger_type', ['date_arrived', 'schedule'])->with('board.columns')->get() as $rule) {
            if (! $rule->board) {
                continue;
            }
            if ($rule->trigger_type === 'schedule') {
                $weekly = ($rule->trigger_config['frequency'] ?? 'daily') === 'weekly';
                $dueToday = ! $weekly || $now->dayOfWeek === (int) ($rule->trigger_config['weekday'] ?? 1);
                if ($dueToday && (! $rule->last_run_at || ! $rule->last_run_at->isSameDay($now))) {
                    $this->run($rule, null);
                    $count++;
                }

                continue;
            }
            // date_arrived: the target date is today minus the offset (offset -2 = two days before).
            $column = $rule->board->columns->firstWhere('id', (int) ($rule->trigger_config['column_id'] ?? 0)) ?? $rule->board->dateColumn();
            if (! $column) {
                continue;
            }
            $target = $now->copy()->subDays((int) ($rule->trigger_config['offset_days'] ?? 0))->toDateString();
            $items = BoardItem::where('board_id', $rule->board_id)
                ->whereHas('values', fn ($q) => $q->where('board_column_id', $column->id)->where('value', $target))
                ->with('values')->get();
            foreach ($items as $item) {
                $already = AutomationLog::where('automation_id', $rule->id)->where('board_item_id', $item->id)->whereDate('created_at', $now->toDateString())->exists();
                if (! $already) {
                    $this->run($rule, $item);
                    $count++;
                }
            }
        }

        return $count;
    }

    public function run(Automation $rule, ?BoardItem $item): void
    {
        $board = $rule->board;
        $config = $rule->action_config ?? [];
        try {
            $message = match ($rule->action_type) {
                'notify' => $this->notify($board, $item, $config, $rule),
                'set_status' => $this->setStatus($board, $item, $config),
                'move_to_group' => $this->moveToGroup($board, $item, $config),
                'assign_person' => $this->assign($board, $item, $config),
                'create_item' => $this->createItem($board, $config),
                default => throw new \InvalidArgumentException('Unknown action'),
            };
            $status = $message === null ? 'skipped' : 'success';
            $message ??= 'Nothing to do for this item.';
        } catch (Throwable $e) {
            $status = 'failed';
            $message = mb_substr($e->getMessage(), 0, 250);
            report($e);
        }
        AutomationLog::create(['automation_id' => $rule->id, 'board_item_id' => $item?->id, 'status' => $status, 'message' => $message, 'created_at' => now()]);
        $rule->forceFill(['last_run_at' => now()])->save();
    }

    private function notify(Board $board, ?BoardItem $item, array $config, Automation $rule): ?string
    {
        $recipients = match ($config['target'] ?? 'person') {
            'owner' => collect([$board->owner]),
            'everyone' => $board->people(),
            default => $item ? $this->assignees($board, $item) : collect(),
        };
        if ($recipients->filter()->isEmpty()) {
            return null;
        }
        $title = trim($config['message'] ?? '') ?: $rule->name;
        $body = $item ? '“'.$item->title.'” on '.$board->name : $board->name;
        Notify::send($recipients->filter(), $title, $body, route('boards.show', ['board' => $board, 'item' => $item?->id]), 'automation', skipSelf: false);

        return 'Notified '.$recipients->filter()->count().' person(s).';
    }

    private function setStatus(Board $board, ?BoardItem $item, array $config): ?string
    {
        $column = $board->statusColumn();
        if (! $item || ! $column) {
            return null;
        }
        $value = $item->setValue($column, $config['status'] ?? null);
        $board->log('Automation set status to '.$value, $item);
        $this->fire('status_changed', $item, ['status' => $value]);

        return 'Status set to '.$value.'.';
    }

    private function moveToGroup(Board $board, ?BoardItem $item, array $config): ?string
    {
        $group = $board->groups()->find($config['group_id'] ?? 0);
        if (! $item || ! $group || $item->board_group_id === $group->id) {
            return null;
        }
        $item->update(['board_group_id' => $group->id]);
        $board->log('Automation moved item to '.$group->title, $item);

        return 'Moved to '.$group->title.'.';
    }

    private function assign(Board $board, ?BoardItem $item, array $config): ?string
    {
        $column = $board->columns->firstWhere('type', 'person');
        $user = User::find($config['user_id'] ?? 0);
        if (! $item || ! $column || ! $user) {
            return null;
        }
        $item->setValue($column, $user->id);
        Notify::send($user, 'You were assigned: '.$item->title, $board->name, route('boards.show', ['board' => $board, 'item' => $item->id]), 'board', skipSelf: false);

        return 'Assigned '.$user->name.'.';
    }

    private function createItem(Board $board, array $config): ?string
    {
        $group = $board->groups()->find($config['group_id'] ?? 0) ?? $board->groups()->first();
        if (! $group) {
            return null;
        }
        $title = str_replace('{date}', now()->format('M j'), $config['title'] ?? 'New item');
        $item = $board->items()->create(['board_group_id' => $group->id, 'title' => $title, 'position' => (int) $group->items()->max('position') + 1]);
        $board->log('Automation created "'.$title.'"', $item);

        return 'Created "'.$title.'".';
    }

    private function assignees(Board $board, BoardItem $item)
    {
        $item->loadMissing('values');
        $ids = $board->columns->where('type', 'person')->map(fn ($c) => $item->value($c))->filter();

        return User::whereIn('id', $ids)->get();
    }
}
