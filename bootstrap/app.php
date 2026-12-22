<?php

use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\EnsureOperator;
use App\Http\Middleware\RequireRecentPassword;
use App\Http\Middleware\RequireSecureTransport;
use App\Http\Middleware\ResolveWorkspace;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\TrustConfiguredProxies;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(
            prepend: [RequireSecureTransport::class, EnsureInstalled::class],
            append: ['auth.session', SecurityHeaders::class],
        );
        $middleware->trimStrings(except: ['db_password', 'mail_password', 'owner_password', 'owner_password_confirmation']);
        $middleware->replace(TrustProxies::class, TrustConfiguredProxies::class);
        $middleware->alias([
            'workspace' => ResolveWorkspace::class,
            'operator' => EnsureOperator::class,
            'recent.password' => RequireRecentPassword::class,
        ]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->respond(fn (Response $response) => SecurityHeaders::apply(request(), $response));
        $exceptions->report(function (QueryException $exception): bool {
            Log::error('Database query failed', ['connection' => $exception->getConnectionName(), 'code' => $exception->getCode()]);

            return false;
        });
        // Do not store form secrets as old input in the session.
        $exceptions->dontFlash(['current_password', 'password', 'password_confirmation', 'owner_password', 'owner_password_confirmation', 'db_password', 'mail_password', 'secret']);
    })->create();
