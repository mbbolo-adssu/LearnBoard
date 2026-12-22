<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BoardColumn extends Model
{
    public const TYPES = [
        'status' => 'Status', 'person' => 'Person', 'date' => 'Date', 'number' => 'Number',
        'text' => 'Text', 'link' => 'Link', 'rating' => 'Rating', 'progress' => 'Progress',
    ];

    /** Brand status colours: keep them identical everywhere. */
    public const DEFAULT_LABELS = [
        ['label' => 'Not started', 'color' => '#9AA3B2'],
        ['label' => 'In progress', 'color' => '#F5A623'],
        ['label' => 'In review', 'color' => '#7C5CFF'],
        ['label' => 'Stuck', 'color' => '#E5484D'],
        ['label' => 'Done', 'color' => '#22A06B'],
    ];

    protected $fillable = ['board_id', 'title', 'type', 'settings', 'position'];

    protected function casts(): array
    {
        return ['settings' => 'array'];
    }

    protected static function booted(): void
    {
        static::creating(function (BoardColumn $column) {
            if ($column->type === 'status' && empty($column->settings['labels'])) {
                $column->settings = ['labels' => self::DEFAULT_LABELS];
            }
        });
    }

    public function board(): BelongsTo { return $this->belongsTo(Board::class); }

    public function labels(): array
    {
        return $this->settings['labels'] ?? [];
    }

    public function colorFor(?string $label): string
    {
        return collect($this->labels())->firstWhere('label', $label)['color'] ?? '#9AA3B2';
    }

    /** Validate and normalise a raw input value for this column type. */
    /** A date column that holds deadlines ("Due date", "Deadline"…): it cannot be set to a past day. */
    public function isDeadline(): bool
    {
        return $this->type === 'date' && (bool) preg_match('/\b(due|deadline)/i', (string) $this->title);
    }

    public function normalize(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $value = trim((string) $value);

        return match ($this->type) {
            'status' => collect($this->labels())->pluck('label')->contains($value) ? $value : null,
            'person' => User::whereKey((int) $value)->exists() ? (string) (int) $value : null,
            'date' => strtotime($value) ? date('Y-m-d', strtotime($value)) : null,
            'number' => is_numeric($value) ? (string) (0 + $value) : null,
            'rating' => (string) max(0, min(5, (int) $value)),
            'progress' => (string) max(0, min(100, (int) $value)),
            'link' => filter_var($value, FILTER_VALIDATE_URL) && preg_match('~^https?://~i', $value) ? $value : null,
            default => mb_substr($value, 0, 2000),
        };
    }
}
