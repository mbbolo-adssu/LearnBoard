<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Requires a passed 2FA challenge, and forces staff to set 2FA up when policy requires it (#90). */
class EnsureTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return $next($request);
        }
        if ($user->hasTwoFactor() && ! $request->session()->get('2fa_passed')) {
            return redirect()->route('two-factor.challenge');
        }
        if (! $user->hasTwoFactor() && $user->requiresTwoFactor() && ! $request->routeIs('two-factor.*', 'logout')) {
            return redirect()->route('two-factor.setup')->with('status', 'Your role requires two-factor sign-in. Set it up to continue.');
        }

        return $next($request);
    }
}
