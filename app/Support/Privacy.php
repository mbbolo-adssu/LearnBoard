<?php

namespace App\Support;

use App\Models\ConsentRecord;
use App\Models\Setting;
use App\Models\User;

/** Consent and privacy-notice helpers for RA 10173 (Data Privacy Act of 2012). */
class Privacy
{
    public const PURPOSES = [
        'ai' => 'Use AI features (tutor and drafting). Your questions are sent to the AI provider outside the Philippines after emails and phone numbers are removed. Not used to train AI models.',
    ];

    public static function noticeVersion(): string
    {
        return Setting::get('privacy.notice_version', '2026-01-01');
    }

    public static function needsAcknowledgement(User $user): bool
    {
        return $user->privacy_ack_version !== self::noticeVersion();
    }

    public static function acknowledge(User $user): void
    {
        $user->forceFill(['privacy_ack_version' => self::noticeVersion(), 'privacy_ack_at' => now()])->save();
        self::record($user, 'privacy_notice', true, $user);
    }

    public static function record(User $user, string $purpose, bool $granted, ?User $givenBy = null): ConsentRecord
    {
        return ConsentRecord::create([
            'user_id' => $user->id,
            'given_by' => $givenBy?->id ?? $user->id,
            'purpose' => $purpose,
            'version' => self::noticeVersion(),
            'granted' => $granted,
            'ip_address' => request()?->ip(),
            'user_agent' => mb_substr((string) request()?->userAgent(), 0, 255),
            'created_at' => now(),
        ]);
    }

    public static function latest(User $user, string $purpose): ?ConsentRecord
    {
        return ConsentRecord::where('user_id', $user->id)->where('purpose', $purpose)->latest('id')->first();
    }

    /** Minors need the latest consent to come from a linked guardian. */
    public static function hasConsent(User $user, string $purpose): bool
    {
        $latest = self::latest($user, $purpose);
        if (! $latest || ! $latest->granted) {
            return false;
        }

        return ! $user->is_minor || $user->guardians()->whereKey($latest->given_by)->exists();
    }

    /** Who may grant or withdraw consent for this user. */
    public static function canDecide(User $actor, User $subject): bool
    {
        if ($subject->is_minor) {
            return $actor->children()->whereKey($subject->id)->exists() || ($actor->id === $subject->id);
        }

        return $actor->id === $subject->id;
    }

    public static function dpo(): array
    {
        return [
            'name' => Setting::get('privacy.dpo_name', 'Data Protection Officer'),
            'email' => Setting::get('privacy.dpo_email', ''),
            'phone' => Setting::get('privacy.dpo_phone', ''),
            'address' => Setting::get('privacy.pic_address', ''),
        ];
    }

    public static function setting(string $key, string $default): string
    {
        return Setting::get('privacy.'.$key, $default);
    }
}
