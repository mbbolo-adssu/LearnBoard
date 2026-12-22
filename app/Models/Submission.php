<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Submission extends Model
{
    protected $fillable = ['assignment_id', 'user_id', 'body', 'link', 'file_path', 'file_name', 'submitted_at', 'is_late', 'score', 'feedback', 'graded_at', 'graded_by', 'offline_saved_at'];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'graded_at' => 'datetime', 'offline_saved_at' => 'datetime', 'is_late' => 'boolean', 'score' => 'float'];
    }

    public function assignment(): BelongsTo { return $this->belongsTo(Assignment::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function grader(): BelongsTo { return $this->belongsTo(User::class, 'graded_by'); }

    public function status(): string
    {
        return match (true) {
            $this->graded_at !== null => 'done',
            $this->submitted_at !== null && $this->is_late => 'late',
            $this->submitted_at !== null => 'review',
            default => 'not_started',
        };
    }
}
