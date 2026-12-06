<?php

use App\Http\Api\ApiErrorRenderer;
use App\Http\Api\InvalidDocument;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use Bathys\Application\BookAlreadyInCatalog;
use Bathys\Application\BookNotFound;
use Bathys\Application\CategoryNameTaken;
use Bathys\Application\CategoryNotFound;
use Bathys\Domain\InvalidValue;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // The API rides the web group: it signs in with the session cookie, so it needs the session and forgery checks.
            Route::middleware('web')->prefix('api')->name('api.')->group(base_path('routes/api.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['sidebar_state']);

        // Global and first, so the API, the docs, and every response (even a maintenance page or a 413 from an earlier middleware) carry the headers.
        $middleware->prepend(SecurityHeaders::class);

        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // These are the API answering "no" to a request, not failures: a log line with a trace for each would bury the real errors.
        $exceptions->dontReport([
            InvalidDocument::class,
            BookNotFound::class,
            CategoryNotFound::class,
            BookAlreadyInCatalog::class,
            CategoryNameTaken::class,
            InvalidValue::class,
        ]);

        // Every exception under /api becomes the contract's error document. Returning null leaves other requests alone.
        $exceptions->render(fn (Throwable $e, Request $request) => (new ApiErrorRenderer)->render($e, $request));
    })->create();
