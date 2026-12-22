<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuizQuestion extends Model
{
    public const TYPES = ['multiple_choice' => 'Multiple choice', 'true_false' => 'True / false', 'short_answer' => 'Short answer'];

    protected $fillable = ['quiz_id', 'type', 'prompt', 'options', 'answer', 'points', 'position', 'ai_generated'];

    protected function casts(): array
    {
        return ['options' => 'array', 'ai_generated' => 'boolean'];
    }

    public function quiz(): BelongsTo { return $this->belongsTo(Quiz::class); }

    /** The answer as shown to people: short answers list their accepted forms. */
    public function answerLabel(): string
    {
        return $this->type === 'short_answer' ? str_replace('|', ' / ', $this->answer) : $this->answer;
    }

    public function isCorrect(?string $given): bool
    {
        $normalize = fn (?string $s) => mb_strtolower(trim(preg_replace('/\s+/', ' ', (string) $s)));
        if ($this->type === 'short_answer') {
            // Several accepted answers may be separated by "|".
            return collect(explode('|', $this->answer))->map($normalize)->contains($normalize($given));
        }

        return $normalize($given) === $normalize($this->answer);
    }
}
