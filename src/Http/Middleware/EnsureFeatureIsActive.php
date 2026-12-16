<?php

declare(strict_types=1);

namespace AsimCreative\FeatureFlags\Http\Middleware;

use AsimCreative\FeatureFlags\FeatureManager;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware: ->middleware('feature:new-checkout') or 'feature:a,b'
 * (every listed feature must be on).
 */
class EnsureFeatureIsActive
{
    public function __construct(private readonly FeatureManager $features) {}

    /**
     * Build the middleware string for a route: EnsureFeatureIsActive::using('a', 'b').
     */
    public static function using(string ...$features): string
    {
        return static::class.':'.implode(',', $features);
    }

    public function handle(Request $request, Closure $next, string ...$features): Response
    {
        if ($features === [] || $this->features->allActive($features, $request->user())) {
            return $next($request);
        }

        $redirect = config('feature-flags.middleware.redirect');

        if (is_string($redirect) && $redirect !== '') {
            $router = app(Router::class);
            $target = $router->has($redirect) ? route($redirect) : url($redirect);

            return $request->expectsJson()
                ? response()->json(['message' => 'This feature is not available.'], 403)
                : redirect()->to($target);
        }

        abort((int) config('feature-flags.middleware.status', 404));
    }
}
