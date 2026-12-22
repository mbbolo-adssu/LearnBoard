<?php

namespace App\Support;

use Carbon\Carbon;

/**
 * Deadlines (assignment due, quiz closes, online class start) cannot be set in the past.
 * An item whose saved deadline has already passed can still be edited as long as that date is kept.
 */
class Deadline
{
    public const FORMAT = 'Y-m-d\TH:i';

    /** Validation rule; $current is the saved deadline when editing. */
    public static function rule(?Carbon $current = null): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($current) {
            if (blank($value)) {
                return;
            }
            try {
                $at = Carbon::parse($value);
            } catch (\Throwable) {
                return; // the 'date' rule reports it
            }
            $unchanged = $current && $current->format(self::FORMAT) === $at->format(self::FORMAT);
            if (! $unchanged && $at->lt(now()->startOfMinute())) {
                $fail('Pick a date and time from now on. Past dates are not allowed.');
            }
        };
    }

    /** Earliest value for the date picker: now, or the saved deadline if that has already passed. */
    public static function min(?Carbon $current = null): string
    {
        $now = now()->startOfMinute();

        return ($current && $current->lt($now) ? $current : $now)->format(self::FORMAT);
    }
}
