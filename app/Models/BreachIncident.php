<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** NPC Circular 16-03: notify the NPC and affected data subjects within 72 hours of knowledge of a breach. */
class BreachIncident extends Model
{
    public const STATUSES = ['open' => ['Open', '#E5484D'], 'contained' => ['Contained', '#F5A623'], 'closed' => ['Closed', '#22A06B']];

    protected $fillable = ['title', 'description', 'discovered_at', 'occurred_at', 'data_involved', 'involves_sensitive', 'affected_count', 'cause', 'measures', 'npc_notified_at', 'subjects_notified_at', 'status', 'reported_by'];

    protected function casts(): array
    {
        return ['discovered_at' => 'datetime', 'occurred_at' => 'datetime', 'npc_notified_at' => 'datetime', 'subjects_notified_at' => 'datetime', 'involves_sensitive' => 'boolean'];
    }

    public function reporter(): BelongsTo { return $this->belongsTo(User::class, 'reported_by'); }

    public function notificationDeadline(): Carbon
    {
        return $this->discovered_at->copy()->addHours(72);
    }

    public function notificationOverdue(): bool
    {
        return (! $this->npc_notified_at || ! $this->subjects_notified_at) && $this->notificationDeadline()->isPast();
    }
}
