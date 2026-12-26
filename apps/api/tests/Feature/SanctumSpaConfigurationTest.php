<?php

namespace Tests\Feature;

use App\Http\Middleware\AssignRequestId;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Tests\TestCase;

/**
 * Verifikasi konfigurasi Sanctum SPA (cookie/session) — Phase 0.1.
 *
 * Arsitektur proyek memakai Sanctum stateful (ADR-0001): middleware
 * EnsureFrontendRequestsAreStateful harus terdaftar di grup `api`
 * melalui $middleware->statefulApi() (cara Laravel 13), dan endpoint
 * /sanctum/csrf-cookie harus mengeluarkan cookie XSRF-TOKEN.
 */
class SanctumSpaConfigurationTest extends TestCase
{
    public function test_api_middleware_group_includes_sanctum_stateful_middleware(): void
    {
        $groups = $this->app['router']->getMiddlewareGroups();

        $this->assertArrayHasKey('api', $groups);
        $this->assertContains(EnsureFrontendRequestsAreStateful::class, $groups['api']);
    }

    public function test_api_middleware_group_still_contains_request_id_middleware(): void
    {
        $groups = $this->app['router']->getMiddlewareGroups();

        $this->assertContains(AssignRequestId::class, $groups['api']);
    }

    public function test_csrf_cookie_endpoint_returns_no_content_with_xsrf_cookie(): void
    {
        $response = $this->get('/sanctum/csrf-cookie');

        $response->assertNoContent();
        $response->assertCookie('XSRF-TOKEN');
    }

    public function test_stateful_api_request_from_frontend_domain_starts_session(): void
    {
        // Domain frontend stateful (config sanctum.stateful; default memuat localhost:3000).
        $statefulDomain = collect(config('sanctum.stateful'))
            ->first(fn (string $domain): bool => str_contains($domain, 'localhost'));

        $this->assertNotNull($statefulDomain, 'Domain stateful localhost tidak ditemukan di config sanctum.stateful.');

        $response = $this->withHeaders([
            'Referer' => 'http://'.$statefulDomain.'/',
            'Origin' => 'http://'.$statefulDomain,
        ])->getJson('/api/health');

        $response->assertOk();
        // Request stateful memulai session → cookie session dikirim pada respons.
        $response->assertCookie(config('session.cookie'));
    }
}
