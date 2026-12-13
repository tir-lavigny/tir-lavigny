<?php

namespace App\Actions\Fortify;

use Closure;
use Illuminate\Http\Request;

/**
 * Login pipeline step marking the password as freshly confirmed.
 *
 * The user has just typed their password, so password-protected screens such
 * as the mandatory two-factor setup should not ask for it again right away.
 */
class MarkPasswordAsConfirmed
{
    public function handle(Request $request, Closure $next): mixed
    {
        if ($request->hasSession()) {
            $request->session()->passwordConfirmed();
        }

        return $next($request);
    }
}
