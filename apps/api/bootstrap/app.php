<?php

use App\Http\Middleware\AssignRequestId;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Laravel Sanctum SPA (cookie/session, satu top-level domain — ADR-0001):
        // menambahkan EnsureFrontendRequestsAreStateful ke grup middleware `api`
        // sehingga request dari domain frontend (SANCTUM_STATEFUL_DOMAINS) memakai
        // session + CSRF cookie. Tanpa ini, autentikasi SPA Sanctum tidak berjalan.
        $middleware->statefulApi();

        // Request ID/correlation ID untuk penelusuran API (PRD 11).
        $middleware->api(append: [
            AssignRequestId::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
