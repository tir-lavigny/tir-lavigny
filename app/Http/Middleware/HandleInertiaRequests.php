<?php

namespace App\Http\Middleware;

use App\Support\Feature;
use App\Support\Seo;
use Closure;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Middleware;
use Symfony\Component\HttpFoundation\Response;
use Tighten\Ziggy\Ziggy;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    public function __construct(private Feature $features) {}

    /**
     * Session keys holding the result of an action, shown as toasts.
     */
    private const MESSAGE_KEYS = ['success', 'warning', 'error'];

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $this->flashMessages($request);

        return parent::handle($request, $next);
    }

    /**
     * Hand the messages set with `->with('success', ...)` over to Inertia.
     *
     * Inertia's flash data is delivered once: unlike a shared prop, it is not
     * shown again after a partial reload or when going back in the history.
     */
    private function flashMessages(Request $request): void
    {
        $messages = array_filter($request->session()->only(self::MESSAGE_KEYS), is_string(...));

        if ($messages !== []) {
            Inertia::flash($messages);
        }
    }

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'quote' => ['message' => trim($message), 'author' => trim($author)],
            'auth' => [
                'user' => $request->user()?->load('roles', 'roles.permissions'),
            ],
            'ziggy' => [
                ...(new Ziggy)->filter($this->ziggyRouteNames($request))->toArray(),
                'location' => $request->url(),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'features' => $this->features->all(),
            'head' => Seo::defaultHead(),
        ];
    }

    /**
     * Named routes that are safe to expose to the Inertia client.
     *
     * Guests only receive routes they can reach without signing in, so the
     * back-office, API and tooling surface is not disclosed anonymously.
     *
     * @return array<int, string>
     */
    private function ziggyRouteNames(Request $request): array
    {
        $isAuthenticated = $request->user() !== null;

        return collect(app('router')->getRoutes()->getRoutesByName())
            ->reject(fn (Route $route, string $name): bool => str_starts_with($name, 'generated::')
                || Str::startsWith($name, ['telescope', 'scramble.', 'boost.', 'sanctum.', 'storage.']))
            ->filter(fn (Route $route, string $name): bool => $isAuthenticated
                || $name === 'dashboard'
                || $this->isPublicRoute($route))
            ->keys()
            ->values()
            ->all();
    }

    /**
     * Determine whether a route is reachable without an authenticated user.
     */
    private function isPublicRoute(Route $route): bool
    {
        foreach ($route->gatherMiddleware() as $middleware) {
            if (! is_string($middleware)) {
                continue;
            }

            if (in_array($middleware, ['auth', 'verified'], true)
                || Str::startsWith($middleware, ['auth:', 'permission:', 'role:', 'can:', 'role_or_permission:'])) {
                return false;
            }
        }

        return true;
    }
}
