<?php

use App\Domains\Register\Exceptions\TicketAlreadyRefunded;
use App\Http\Middleware\EnsureFeatureEnabled;
use App\Http\Middleware\ForceJson;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Support\Seo;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Laravel\Nightwatch\Http\Middleware\Sample;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        then: function () {
            Route::middleware([Sample::never()])
                ->group(base_path('routes/health.php'));
            Route::group([], base_path('routes/static.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->trustProxies(at: '172.16.0.0/12');
        $middleware->trustHosts();
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);
        $middleware->preventRequestsDuringMaintenance(except: ['/up', '/health', '/api/health']);

        $middleware->api(prepend: [
            ForceJson::class,
        ]);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->alias([
            'feature' => EnsureFeatureEnabled::class,
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->map(
            TicketAlreadyRefunded::class,
            fn (TicketAlreadyRefunded $e) => new UnprocessableEntityHttpException('Ticket is already refunded.', $e),
        );

        $exceptions->respond(function ($response, Throwable $exception, Request $request) {
            if ($response instanceof Response) {
                if ($request->is('api/*')) {
                    $headers = $response->headers->has('Retry-After')
                        ? ['Retry-After' => $response->headers->get('Retry-After')]
                        : [];

                    return response()->json([
                        'message' => $exception->getMessage(),
                    ], $response->getStatusCode(), $headers);
                }
                if (! app()->environment(['local', 'testing']) && in_array($response->getStatusCode(), [500, 503, 404, 403, 429])) {
                    return Inertia::render('ErrorPage', [
                        'status' => $response->getStatusCode(),
                        'head' => Seo::errorHead($response->getStatusCode()),
                    ])
                        ->toResponse($request)
                        ->setStatusCode($response->getStatusCode());
                } elseif ($response->getStatusCode() === 419) {
                    return back()->with([
                        'message' => 'The page expired, please try again.',
                    ]);
                }
            }

            return $response;
        });
    })->create();
