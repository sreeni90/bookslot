<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireSecureTransport
{
    public function handle(Request $request, Closure $next): Response
    {
        $installer = $request->routeIs('install.*');
        $origin = rtrim((string) config('app.url'), '/');
        $productionHttps = app()->environment('production') && str_starts_with($origin, 'https://');

        if ($request->isSecure() && ($installer || $productionHttps)) {
            config(['session.secure' => true]);
        }

        if (! $request->isSecure() && $installer && ! self::isLoopback($request)) {
            abort(403, 'Open the installer using HTTPS.');
        }

        if ($productionHttps && $request->getSchemeAndHttpHost() !== $origin) {
            abort_unless($request->isMethodSafe(), 403, 'Use the configured HTTPS address to submit this form.');

            return redirect()->away($origin.$request->getRequestUri(), 308);
        }

        return $next($request);
    }

    public static function isLoopback(Request $request): bool
    {
        $loopback = ['localhost', '127.0.0.1', '[::1]', '::1'];

        return in_array($request->getHost(), $loopback, true)
            && in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true);
    }
}
