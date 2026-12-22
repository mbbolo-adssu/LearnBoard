<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Assignment extends Model
{
    use SoftDeletes, \App\Models\Concerns\HasAttachments;

    public const CATEGORIES = ['quiz' => 'Quiz', 'assignment' => 'Assignment', 'performance_task' => 'Performance task', 'project' => 'Project / requirement', 'exam' => 'Exam'];

    protected $fillable = ['course_id', 'title', 'instructions', 'category', 'term', 'due_at', 'points', 'allow_late', 'late_penalty_percent', 'attachment_path', 'attachment_name', 'published', 'record_only'];

    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'allow_late' => 'boolean', 'published' => 'boolean', 'record_only' => 'boolean'];
    }

    public function course(): BelongsTo { return $this->belongsTo(Course::class); }
    public function submissions(): HasMany { return $this->hasMany(Submission::class); }

    public function submissionFor(User $user): ?Submission
    {
        return $this->submissions()->where('user_id', $user->id)->first();
    }

    public function isPastDue(): bool
    {
        return $this->due_at !== null && $this->due_at->isPast();
    }
}
