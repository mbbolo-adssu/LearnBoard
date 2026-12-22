<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuizAttempt extends Model
{
    protected $fillable = ['quiz_id', 'user_id', 'question_order', 'answers', 'started_at', 'submitted_at', 'score', 'max_score'];

    protected function casts(): array
    {
        return ['question_order' => 'array', 'answers' => 'array', 'started_at' => 'datetime', 'submitted_at' => 'datetime', 'score' => 'float', 'max_score' => 'float'];
    }

    public function quiz(): BelongsTo { return $this->belongsTo(Quiz::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }

    public function deadline(): ?\Illuminate\Support\Carbon
    {
        return $this->quiz->time_limit_minutes ? $this->started_at->copy()->addMinutes($this->quiz->time_limit_minutes) : null;
    }

    /** Choices in the order this student sees them (shuffled per attempt when the quiz asks for it, the same on every visit). */
    public function optionsFor(QuizQuestion $q): array
    {
        $options = $q->options ?? [];
        if ($q->type !== 'multiple_choice' || ! $this->quiz->shuffle_options || ! $this->id) {
            return $options;
        }

        return (new \Random\Randomizer(new \Random\Engine\Mt19937(crc32($this->id.'-'.$q->id))))->shuffleArray($options);
    }

    /** Minutes and seconds from start to submit. */
    public function duration(): ?string
    {
        if (! $this->started_at || ! $this->submitted_at) {
            return null;
        }
        $s = max(0, (int) $this->started_at->diffInSeconds($this->submitted_at));

        return intdiv($s, 60).':'.str_pad((string) ($s % 60), 2, '0', STR_PAD_LEFT);
    }

    public function percent(): ?float
    {
        return $this->max_score ? round($this->score / $this->max_score * 100, 1) : null;
    }
}
