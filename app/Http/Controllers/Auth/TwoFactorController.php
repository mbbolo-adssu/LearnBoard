<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\Totp;
use Illuminate\Http\Request;

class TwoFactorController extends Controller
{
    public function challenge(Request $request)
    {
        if (! $request->user()->hasTwoFactor() || $request->session()->get('2fa_passed')) {
            return redirect()->route('dashboard');
        }

        return view('auth.two-factor-challenge');
    }

    public function verifyChallenge(Request $request)
    {
        $request->validate(['code' => ['required', 'string']]);
        if (! Totp::verify($request->user()->two_factor_secret, $request->input('code'))) {
            AuditLog::record('2fa.failed', $request->user());

            return back()->withErrors(['code' => 'That code is not right. Check your authenticator app and try again.']);
        }
        $request->session()->put('2fa_passed', true);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function setup(Request $request)
    {
        $user = $request->user();
        if ($user->hasTwoFactor() && ! $request->session()->get('2fa_passed')) {
            return redirect()->route('two-factor.challenge');
        }
        $secret = $request->session()->get('2fa_pending') ?? Totp::generateSecret();
        $request->session()->put('2fa_pending', $secret);

        return view('auth.two-factor-setup', ['secret' => $secret, 'uri' => Totp::uri($secret, $user->email)]);
    }

    public function confirm(Request $request)
    {
        $request->validate(['code' => ['required', 'string']]);
        $secret = $request->session()->get('2fa_pending');
        if (! $secret || ! Totp::verify($secret, $request->input('code'))) {
            return back()->withErrors(['code' => 'That code is not right. Try the newest code in your app.']);
        }
        $request->user()->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now()])->save();
        $request->session()->forget('2fa_pending');
        $request->session()->put('2fa_passed', true);
        AuditLog::record('2fa.enabled', $request->user());

        return redirect()->route('profile.edit')->with('status', 'Two-factor sign-in is on.');
    }

    public function disable(Request $request)
    {
        $request->validate(['password' => ['required', 'current_password']]);
        $user = $request->user();
        if ($user->requiresTwoFactor()) {
            return back()->withErrors(['password' => 'Your role requires two-factor sign-in, so it cannot be turned off.']);
        }
        $user->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null])->save();
        AuditLog::record('2fa.disabled', $user);

        return back()->with('status', 'Two-factor sign-in is off.');
    }
}
