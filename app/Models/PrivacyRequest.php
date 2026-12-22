<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class PrivacyRequest extends Model
{
    public const STATUSES = ['open' => ['Open', '#F5A623'], 'in_progress' => ['In progress', '#7C5CFF'], 'completed' => ['Completed', '#22A06B'], 'denied' => ['Denied', '#9AA3B2']];

    protected $fillable = ['user_id', 'reference', 'type', 'details', 'status', 'response', 'handled_by', 'due_at', 'resolved_at'];

    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (PrivacyRequest $r) {
            $r->reference ??= 'DPR-'.now()->format('ymd').'-'.Str::upper(Str::random(4));
        });
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class)->withTrashed(); }
    public function handler(): BelongsTo { return $this->belongsTo(User::class, 'handled_by'); }

    public function isOverdue(): bool
    {
        return in_array($this->status, ['open', 'in_progress'], true) && $this->due_at->isPast();
    }

    public function typeLabel(): string
    {
        return ucfirst($this->type);
    }
}
