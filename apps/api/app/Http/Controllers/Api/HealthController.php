<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Health check publik (PRD SYS-07).
 *
 * Endpoint ini tidak boleh membocorkan rahasia: hanya nama komponen,
 * status, versi teknologi, dan waktu server.
 */
class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $components = [
            'database' => $this->checkDatabase(),
            'storage' => $this->checkStorage(),
        ];

        $healthy = collect($components)->every(
            fn (array $component): bool => $component['status'] === 'ok'
        );

        return ApiResponse::success([
            'status' => $healthy ? 'ok' : 'degraded',
            'application' => config('app.name'),
            'environment' => app()->environment(),
            'php' => PHP_VERSION,
            'laravel' => app()->version(),
            'timezone' => config('app.timezone'),
            'server_time' => now()->toIso8601String(),
            'components' => $components,
        ], message: $healthy ? 'Sistem sehat.' : 'Sebagian komponen bermasalah.');
    }

    /**
     * @return array{status: string, driver: string|null, version?: string}
     */
    private function checkDatabase(): array
    {
        $driver = config('database.default');

        try {
            DB::connection()->getPdo();

            $result = [
                'status' => 'ok',
                'driver' => (string) $driver,
            ];

            // MySQL adalah satu-satunya database yang didukung (ADR-0002).
            if ($driver === 'mysql') {
                $version = DB::selectOne('SELECT VERSION() AS version')->version ?? null;
                if (is_string($version)) {
                    $result['version'] = $version;
                }
            }

            return $result;
        } catch (Throwable) {
            // Pesan error asli tidak dikembalikan ke publik (bisa memuat host/user).
            return [
                'status' => 'error',
                'driver' => (string) $driver,
            ];
        }
    }

    /**
     * @return array{status: string}
     */
    private function checkStorage(): array
    {
        $paths = [storage_path(), base_path('bootstrap/cache')];

        foreach ($paths as $path) {
            if (! is_dir($path) || ! is_writable($path)) {
                return ['status' => 'error'];
            }
        }

        return ['status' => 'ok'];
    }
}
