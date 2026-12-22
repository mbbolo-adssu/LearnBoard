<?php

namespace App\Services\Ai;

use App\Models\AiRequest;
use App\Models\Course;
use App\Models\Setting;
use App\Models\User;

/** Every AI call goes through here: access rules (#109), limits and cost (#108, #110), audit log (#111), masking (#112). */
class AiService
{
    public const FEATURES = ['tutor' => 'Course tutor', 'quiz_generation' => 'Quiz generation', 'drafting' => 'Message drafting'];

    public function enabled(): bool
    {
        return Setting::get('ai.enabled', '0') === '1' && $this->apiKey() !== null;
    }

    public function allowedFor(User $user, ?Course $course = null): bool
    {
        if (! $this->enabled()) {
            return false;
        }
        $roles = array_filter(explode(',', Setting::get('ai.roles', 'super_admin,admin,instructor,student')));
        if (! in_array($user->role, $roles, true)) {
            return false;
        }

        if ($course !== null && ! $course->setting('ai_enabled', true)) {
            return false;
        }

        // RA 10173 Sec. 12(a): AI use is optional and runs only with the person's (or guardian's) consent.
        return \App\Support\Privacy::hasConsent($user, 'ai');
    }

    /** AI is on here, and only the person's consent is missing. */
    public function needsConsent(User $user, ?Course $course = null): bool
    {
        return ! $this->allowedFor($user, $course) && $this->enabled()
            && in_array($user->role, array_filter(explode(',', Setting::get('ai.roles', 'super_admin,admin,instructor,student'))), true)
            && ($course === null || $course->setting('ai_enabled', true))
            && ! \App\Support\Privacy::hasConsent($user, 'ai');
    }

    /**
     * @return array{text: string, json: ?array}
     */
    public function ask(User $user, string $feature, string $system, array $messages, ?Course $course = null, ?array $jsonSchema = null): array
    {
        if (! $this->allowedFor($user, $course)) {
            throw new AiUnavailable('AI is turned off for you here.');
        }
        $this->checkLimits($user);

        $messages = array_map(fn ($m) => ['role' => $m['role'], 'content' => self::mask($m['content'])], $messages);
        $system = self::mask($system);
        $log = AiRequest::create([
            'user_id' => $user->id,
            'course_id' => $course?->id,
            'feature' => $feature,
            'model' => $this->model(),
            'prompt' => mb_substr(end($messages)['content'] ?? '', 0, 20000),
            'status' => 'pending',
        ]);

        try {
            $result = (new ClaudeDriver($this->apiKey(), $this->model()))->complete($system, $messages, $jsonSchema);
        } catch (AiUnavailable $e) {
            $log->update(['status' => 'failed', 'response' => $e->getMessage()]);
            throw $e;
        }

        $log->update([
            'status' => 'ok',
            'model' => $result['model'],
            'response' => $result['text'],
            'input_tokens' => $result['input_tokens'],
            'output_tokens' => $result['output_tokens'],
            'cost_usd' => $result['cost'],
        ]);

        $json = null;
        if ($jsonSchema) {
            $json = json_decode($result['text'], true);
            if (! is_array($json)) {
                throw new AiUnavailable('The AI returned an answer in an unexpected format. Try again.');
            }
        }

        return ['text' => $result['text'], 'json' => $json];
    }

    /** Remove personal data before it leaves the system: emails, phone numbers, ID numbers. */
    public static function mask(string $text): string
    {
        $text = preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[email]', $text);
        $text = preg_replace('/(?<!\d)(\+?\d[\d\s().-]{8,}\d)(?!\d)/', '[number]', $text);

        return $text;
    }

    private function checkLimits(User $user): void
    {
        $daily = (int) Setting::get('ai.daily_user_limit', '50');
        if ($daily > 0 && AiRequest::where('user_id', $user->id)->where('created_at', '>=', now()->startOfDay())->count() >= $daily) {
            throw new AiUnavailable('You have reached today\'s AI limit. It resets tomorrow.');
        }
        $budget = (float) Setting::get('ai.monthly_budget_usd', '0');
        if ($budget > 0 && AiRequest::where('created_at', '>=', now()->startOfMonth())->sum('cost_usd') >= $budget) {
            throw new AiUnavailable('The school\'s AI budget for this month is used up.');
        }
    }

    private function apiKey(): ?string
    {
        return Setting::get('ai.api_key') ?: config('learnboard.ai.api_key') ?: null;
    }

    private function model(): string
    {
        return Setting::get('ai.model') ?: config('learnboard.ai.model');
    }
}
