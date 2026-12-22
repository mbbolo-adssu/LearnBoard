<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LiveSession extends Model
{
    public const PROVIDERS = ['zoom' => 'Zoom', 'meet' => 'Google Meet', 'teams' => 'Microsoft Teams', 'other' => 'Other'];

    protected $fillable = ['course_id', 'title', 'provider', 'join_url', 'starts_at', 'duration_minutes', 'recording_url'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime'];
    }

    public function course(): BelongsTo { return $this->belongsTo(Course::class); }

    public function endsAt(): \Illuminate\Support\Carbon
    {
        return $this->starts_at->copy()->addMinutes($this->duration_minutes);
    }

    public function isJoinable(): bool
    {
        return now()->between($this->starts_at->copy()->subMinutes(15), $this->endsAt());
    }
}
