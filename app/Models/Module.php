<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Module extends Model
{
    protected $fillable = ['course_id', 'title', 'summary', 'position', 'available_from'];

    protected function casts(): array
    {
        return ['available_from' => 'datetime'];
    }

    public function course(): BelongsTo { return $this->belongsTo(Course::class); }
    public function lessons(): HasMany { return $this->hasMany(Lesson::class)->orderBy('position'); }

    public function isAvailable(): bool
    {
        return $this->available_from === null || $this->available_from->isPast();
    }
}
