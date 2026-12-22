<?php

namespace App\Http\Middleware;

use App\Support\Privacy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Users must read the current privacy notice before using the app (Sec. 16(a): right to be informed). */
class RequirePrivacyAcknowledgement
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && Privacy::needsAcknowledgement($user) && ! $request->routeIs('privacy.*', 'logout', 'two-factor.*', 'verification.*')) {
            if ($request->expectsJson()) {
                abort(403, 'Please read and acknowledge the privacy notice first.');
            }

            return redirect()->route('privacy.acknowledge');
        }

        return $next($request);
    }
}
