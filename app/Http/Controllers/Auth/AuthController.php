<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            AuditLog::record('login.failed', null, ['email' => $credentials['email']]);

            return back()->withErrors(['email' => 'Those details do not match our records.'])->onlyInput('email');
        }

        $user = Auth::user();
        if ($user->status !== 'active') {
            Auth::logout();

            return back()->withErrors(['email' => 'Your account is not active. Contact the registrar.'])->onlyInput('email');
        }

        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        AuditLog::record('login', $user);

        if ($user->hasTwoFactor()) {
            return redirect()->route('two-factor.challenge');
        }

        return redirect()->intended(route('dashboard'));
    }

    public function showRegister()
    {
        abort_if(Setting::get('auth.allow_registration', '1') !== '1', 404);

        return view('auth.register');
    }

    /** Self sign-up creates a student account. Staff accounts are created by administrators. */
    public function register(Request $request)
    {
        abort_if(Setting::get('auth.allow_registration', '1') !== '1', 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'privacy' => ['accepted'],
        ], ['privacy.accepted' => 'Please confirm you have read the privacy notice.']);
        unset($data['privacy']);

        $user = User::create($data + ['role' => 'student', 'status' => 'active', 'is_minor' => $request->boolean('is_minor')]);
        \App\Support\Privacy::acknowledge($user);
        event(new Registered($user));
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('verification.notice');
    }

    public function logout(Request $request)
    {
        AuditLog::record('logout', $request->user());
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Remove pages, files and saved work this account kept on the device for offline use
        return redirect()->route('login')->header('Clear-Site-Data', '"cache", "storage"');
    }

    public function verifyNotice(Request $request)
    {
        return $request->user()->hasVerifiedEmail() ? redirect()->route('dashboard') : view('auth.verify-email');
    }

    public function verify(EmailVerificationRequest $request)
    {
        $request->fulfill();

        return redirect()->route('dashboard')->with('status', 'Email verified. Welcome to LearnBoard.');
    }

    public function resendVerification(Request $request)
    {
        $request->user()->sendEmailVerificationNotification();

        return back()->with('status', 'A new verification link is on its way.');
    }
}
