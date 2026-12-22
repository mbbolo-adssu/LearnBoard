<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

/**
 * Sign in with Google (OAuth 2.0 / OpenID Connect through Socialite).
 *
 * - An existing account is found by its linked Google id, or else by the same email address (Google must have verified it);
 *   the Google id is then linked so later sign-ins match even if the email changes.
 * - A new account is made only when self sign-up is on and the address is on the school's domain
 *   (GOOGLE_ALLOWED_DOMAIN, default adssu.edu.ph). It is a student account; staff accounts come from the registrar.
 * - The usual checks still apply: inactive accounts are refused, two-factor users get their code prompt,
 *   and new users accept the privacy notice on their first visit.
 */
class GoogleController extends Controller
{
    public static function enabled(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    public function redirect()
    {
        abort_unless(self::enabled(), 404);
        $domain = config('services.google.allowed_domain');

        return $this->driver()->scopes(['openid', 'email', 'profile'])
            ->with(array_filter(['prompt' => 'select_account', 'hd' => $domain ?: null]))
            ->redirect();
    }

    public function callback(Request $request)
    {
        abort_unless(self::enabled(), 404);
        if ($request->filled('error')) {
            return $this->fail('Google sign-in was cancelled.');
        }
        try {
            $google = $this->driver()->user();
        } catch (\Throwable $e) {
            report($e);

            return $this->fail('We could not sign you in with Google. Please try again.');
        }

        $email = Str::lower((string) $google->getEmail());
        if (! $email || ! ($google->user['email_verified'] ?? false)) {
            return $this->fail('Your Google account has no verified email address.');
        }

        $user = User::where('google_id', $google->getId())->first() ?? User::where('email', $email)->first();
        if ($user && $user->google_id && $user->google_id !== (string) $google->getId()) {
            // The email belongs to an account already linked to a different Google account
            AuditLog::record('login.failed', $user, ['method' => 'google', 'reason' => 'linked to another Google account']);

            return $this->fail('This LearnBoard account is linked to a different Google account.');
        }

        if (! $user) {
            $domain = Str::lower((string) config('services.google.allowed_domain'));
            if (Setting::get('auth.allow_registration', '1') !== '1' || ($domain && ! Str::endsWith($email, '@'.$domain))) {
                AuditLog::record('login.failed', null, ['email' => $email, 'method' => 'google', 'reason' => 'no account']);

                return $this->fail($domain
                    ? 'No LearnBoard account uses '.$email.'. Sign in with your @'.$domain.' Google account, or ask the registrar for an account.'
                    : 'No LearnBoard account uses '.$email.'. Ask the registrar for an account.');
            }
            $given = trim((string) ($google->user['given_name'] ?? ''));
            $family = trim((string) ($google->user['family_name'] ?? ''));
            $user = User::create([
                'name' => Str::limit($google->getName() ?: trim($given.' '.$family) ?: Str::before($email, '@'), 120, ''),
                'first_name' => $given ?: null, 'last_name' => $family ?: null,
                'email' => $email, 'password' => Str::password(40), // no password: they sign in with Google or reset one by email
                'role' => 'student', 'status' => 'active',
            ]);
            AuditLog::record('user.registered', $user, ['method' => 'google']);
        }

        if ($user->status !== 'active') {
            return $this->fail('Your account is not active. Contact the registrar.');
        }

        $user->forceFill(['google_id' => (string) $google->getId(), 'email_verified_at' => $user->email_verified_at ?? now(), 'last_login_at' => now()])->save();
        Auth::login($user);
        $request->session()->regenerate();
        AuditLog::record('login', $user, ['method' => 'google']);

        return $user->hasTwoFactor() ? redirect()->route('two-factor.challenge') : redirect()->intended(route('dashboard'));
    }

    private function driver()
    {
        return Socialite::driver('google')->redirectUrl(config('services.google.redirect') ?: route('auth.google.callback'));
    }

    private function fail(string $message)
    {
        return redirect()->route('login')->withErrors(['email' => $message]);
    }
}
