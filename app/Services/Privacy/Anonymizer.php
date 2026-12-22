<?php

namespace App\Services\Privacy;

use App\Models\AiRequest;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Erasure under Sec. 16(e) RA 10173: removes everything that identifies the person.
 * Academic records the school must keep (grades, submissions, attendance) stay, but are no longer linked to a name.
 */
class Anonymizer
{
    public function anonymize(User $user, string $reason): void
    {
        DB::transaction(function () use ($user, $reason) {
            $oldEmail = $user->email;
            if ($user->avatar_path) {
                Storage::disk('local')->delete($user->avatar_path);
            }
            $user->forceFill([
                'name' => 'Former user #'.$user->id,
                'email' => 'erased-'.$user->id.'-'.Str::lower(Str::random(6)).'@invalid.local',
                'password' => Str::password(40),
                'phone' => null,
                'student_number' => null,
                'last_name' => null,
                'first_name' => null,
                'middle_initial' => null,
                'sex' => null,
                'year_section' => null,
                'avatar_path' => null,
                'two_factor_secret' => null,
                'two_factor_confirmed_at' => null,
                'notification_prefs' => null,
                'calendar_token' => null,
                'remember_token' => null,
                'status' => 'archived',
                'anonymized_at' => now(),
            ])->save();

            $user->notifications()->delete();
            $user->children()->detach();
            $user->guardians()->detach();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            DB::table('password_reset_tokens')->where('email', $oldEmail)->delete();
            AiRequest::where('user_id', $user->id)->update(['prompt' => '[erased]', 'response' => null]);
            AuditLog::where('user_id', $user->id)->update(['ip_address' => null]);

            AuditLog::record('privacy.anonymized', $user, ['reason' => $reason]);
            $user->delete();
        });
    }
}
