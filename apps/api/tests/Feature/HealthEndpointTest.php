<?php

namespace Tests\Feature;

use Tests\TestCase;

class HealthEndpointTest extends TestCase
{
    public function test_health_endpoint_returns_structured_success_response(): void
    {
        $response = $this->getJson('/api/health');

        $response
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.components.database.status', 'ok')
            ->assertJsonPath('data.components.storage.status', 'ok')
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'status',
                    'application',
                    'environment',
                    'php',
                    'laravel',
                    'timezone',
                    'server_time',
                    'components' => [
                        'database' => ['status', 'driver'],
                        'storage' => ['status'],
                    ],
                ],
            ]);
    }

    public function test_health_endpoint_returns_request_id_header(): void
    {
        $response = $this->getJson('/api/health', ['X-Request-ID' => 'test-request-0001']);

        $response->assertOk()->assertHeader('X-Request-ID', 'test-request-0001');
    }

    public function test_health_endpoint_generates_request_id_when_missing(): void
    {
        $response = $this->getJson('/api/health');

        $this->assertNotEmpty($response->headers->get('X-Request-ID'));
    }

    public function test_unknown_api_route_returns_json_not_found(): void
    {
        $response = $this->getJson('/api/v1/rute-tidak-ada');

        $response->assertNotFound()->assertJsonStructure(['message']);
    }
}
