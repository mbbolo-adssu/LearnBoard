<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Quiz extends Model
{
    use SoftDeletes, \App\Models\Concerns\HasAttachments;

    protected $fillable = ['course_id', 'title', 'description', 'category', 'term', 'time_limit_minutes', 'max_attempts', 'due_at', 'shuffle_questions', 'feedback', 'shuffle_options', 'published'];

    public const CATEGORIES = ['quiz' => 'Quiz', 'exam' => 'Term exam'];

    /** When students see which answers were right. */
    public const FEEDBACK = [
        'after_submit' => 'After they submit',
        'instant' => 'After each question (practice mode)',
        'after_close' => 'Only after the quiz closes',
    ];

    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'shuffle_questions' => 'boolean', 'shuffle_options' => 'boolean', 'published' => 'boolean'];
    }

    public function course(): BelongsTo { return $this->belongsTo(Course::class); }
    public function questions(): HasMany { return $this->hasMany(QuizQuestion::class)->orderBy('position'); }
    public function attempts(): HasMany { return $this->hasMany(QuizAttempt::class); }

    public function totalPoints(): int
    {
        return (int) $this->questions()->sum('points');
    }

    public function isOpen(): bool
    {
        return $this->published && (! $this->due_at || $this->due_at->isFuture());
    }

    /**
     * May this student see the correct answers of a submitted attempt?
     * "Only after the quiz closes": after the closing date, or (without one) once they have used every attempt.
     */
    public function revealsAnswersTo(User $user): bool
    {
        if ($this->feedback !== 'after_close') {
            return true;
        }

        return $this->due_at
            ? $this->due_at->isPast()
            : $this->attempts()->where('user_id', $user->id)->whereNotNull('submitted_at')->count() >= $this->max_attempts;
    }

    /** Best submitted score for a student, as [score, max]. */
    public function bestFor(User $user): ?QuizAttempt
    {
        return $this->attempts()->where('user_id', $user->id)->whereNotNull('submitted_at')->orderByDesc('score')->first();
    }
}
