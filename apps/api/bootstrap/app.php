<?php

use App\Exceptions\ApiException;
use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\BootstrapInstaller;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Support\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Bootstrap terisolasi untuk route installer (fresh install tanpa
        // APP_KEY dan tanpa tabel sessions). Berlaku hanya untuk path /install.
        $middleware->prepend(BootstrapInstaller::class);

        // Laravel Sanctum SPA (cookie/session, satu top-level domain — ADR-0001):
        // menambahkan EnsureFrontendRequestsAreStateful ke grup middleware `api`
        // sehingga request dari domain frontend (SANCTUM_STATEFUL_DOMAINS) memakai
        // session + CSRF cookie. Tanpa ini, autentikasi SPA Sanctum tidak berjalan.
        $middleware->statefulApi();

        // Request ID/correlation ID untuk penelusuran API (PRD 11).
        $middleware->api(append: [
            AssignRequestId::class,
        ]);

        $middleware->alias([
            'account.active' => EnsureAccountIsActive::class,
            'password.changed' => EnsurePasswordChanged::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (ApiException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ApiResponse::error(
                $e->getMessage(),
                $e->errors,
                $e->status,
                $e->errorCode,
                headers: $e->headers,
            );
        });

        $exceptions->render(function (ValidationException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ApiResponse::error(
                'Data yang dikirim tidak valid.',
                $e->errors(),
                422,
                'VALIDATION_ERROR',
            );
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ApiResponse::error(
                'Sesi tidak valid atau belum masuk.',
                [],
                401,
                'UNAUTHENTICATED',
            );
        });

        // Laravel mengubah AuthorizationException menjadi AccessDeniedHttpException
        // sebelum render callback dijalankan, sehingga keduanya ditangani.
        $exceptions->render(function (AuthorizationException|AccessDeniedHttpException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ApiResponse::error(
                'Anda tidak berwenang melakukan tindakan ini.',
                [],
                403,
                'FORBIDDEN',
            );
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return ApiResponse::error(
                'Data tidak ditemukan.',
                [],
                404,
                'NOT_FOUND',
            );
        });
    })->create();
