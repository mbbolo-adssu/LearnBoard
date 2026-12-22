<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Automation extends Model
{
    public const TRIGGERS = [
        'item_created' => 'When an item is created',
        'status_changed' => 'When status changes to…',
        'date_arrived' => 'When a date arrives (or is N days away)',
        'schedule' => 'Every day / every week (recurring)',
    ];

    public const ACTIONS = [
        'notify' => 'Notify someone',
        'set_status' => 'Set status to…',
        'move_to_group' => 'Move item to group…',
        'assign_person' => 'Assign a person',
        'create_item' => 'Create an item',
    ];

    protected $fillable = ['board_id', 'created_by', 'name', 'trigger_type', 'trigger_config', 'action_type', 'action_config', 'active', 'last_run_at'];

    protected function casts(): array
    {
        return ['trigger_config' => 'array', 'action_config' => 'array', 'active' => 'boolean', 'last_run_at' => 'datetime'];
    }

    public function board(): BelongsTo { return $this->belongsTo(Board::class); }
    public function logs(): HasMany { return $this->hasMany(AutomationLog::class)->latest('created_at'); }

    public function describe(): string
    {
        $t = $this->trigger_config ?? [];
        $a = $this->action_config ?? [];
        $when = match ($this->trigger_type) {
            'item_created' => 'When an item is created',
            'status_changed' => 'When status changes to "'.($t['status'] ?? 'any').'"',
            'date_arrived' => ($t['offset_days'] ?? 0) == 0 ? 'When the date arrives' : 'When the date is '.abs((int) $t['offset_days']).' day(s) '.((int) $t['offset_days'] < 0 ? 'away' : 'past'),
            'schedule' => ($t['frequency'] ?? 'daily') === 'weekly' ? 'Every week' : 'Every day',
            default => $this->trigger_type,
        };
        $then = match ($this->action_type) {
            'notify' => 'notify '.match ($a['target'] ?? 'person') { 'owner' => 'the board owner', 'everyone' => 'everyone on the board', default => 'the assigned person' },
            'set_status' => 'set status to "'.($a['status'] ?? '').'"',
            'move_to_group' => 'move it to "'.(BoardGroup::find($a['group_id'] ?? 0)?->title ?? '?').'"',
            'assign_person' => 'assign '.(User::find($a['user_id'] ?? 0)?->name ?? '?'),
            'create_item' => 'create item "'.($a['title'] ?? '').'"',
            default => $this->action_type,
        };

        return $when.', then '.$then.'.';
    }
}
