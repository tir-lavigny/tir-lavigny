<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applies the application's named rate limiters to Fortify routes that
 * Fortify does not let us throttle through its own configuration.
 */
class ThrottleFortifyRoutes
{
    /**
     * Fortify route names mapped to the named rate limiter guarding them.
     *
     * @var array<string, string>
     */
    private const LIMITERS = [
        'password.email' => 'forgot-password',
        'password.update' => 'reset-password',
    ];

    public function __construct(private ThrottleRequests $throttle) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $limiter = self::LIMITERS[$request->route()?->getName() ?? ''] ?? null;

        if ($limiter === null) {
            return $next($request);
        }

        return $this->throttle->handle($request, $next, $limiter);
    }
}
