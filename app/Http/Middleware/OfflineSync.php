<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\ViewErrorBag;
use Symfony\Component\HttpFoundation\Response;

/**
 * Work saved on a phone while offline is sent later by the page in the background (header X-LB-Offline: 1).
 * Those requests get a short JSON answer instead of the usual redirect, so the page knows whether it was accepted.
 */
class OfflineSync
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if ($request->header('X-LB-Offline') !== '1' || ! $response instanceof RedirectResponse) {
            return $response;
        }
        $session = $request->session();
        $errors = $session->get('errors');
        $message = $errors instanceof ViewErrorBag && $errors->any() ? $errors->first() : null;
        $status = $session->get('status');
        $session->forget(['errors', 'status']); // already shown on the phone; don't show again on the next page

        return $message
            ? response()->json(['ok' => false, 'message' => $message], 422)
            : response()->json(['ok' => true, 'message' => $status]);
    }
}
