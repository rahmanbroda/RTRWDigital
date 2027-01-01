<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bootstrap khusus route installer agar halaman instalasi dapat dibuka pada
 * instalasi bersih:
 *  - sebelum APP_KEY tersedia (memakai kunci sementara installer, 0600, di luar
 *    web root — tidak pernah dipakai untuk request non-installer);
 *  - sebelum tabel `sessions` tersedia (session driver database dialihkan ke
 *    file untuk request installer saja).
 *
 * CSRF tetap aktif (route installer tetap memakai grup `web`).
 */
final class BootstrapInstaller
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->isInstallerRequest($request)) {
            return $next($request);
        }

        $this->ensureApplicationKey();
        $this->ensureNonDatabaseSession();

        return $next($request);
    }

    private function isInstallerRequest(Request $request): bool
    {
        return $request->is('install') || $request->is('install/*');
    }

    private function ensureApplicationKey(): void
    {
        $current = config('app.key');

        if (is_string($current) && trim($current) !== '') {
            return;
        }

        $path = (string) config('installer.bootstrap_key_path', storage_path('framework/installer.key'));
        $stored = is_file($path) ? trim((string) @file_get_contents($path)) : '';

        if (preg_match('/^base64:[A-Za-z0-9+\/]{40,}={0,2}$/', $stored) !== 1) {
            $stored = 'base64:'.base64_encode(random_bytes(32));

            $directory = dirname($path);

            if (! is_dir($directory)) {
                @mkdir($directory, 0700, true);
            }

            $temporary = @tempnam($directory, 'installer-key-');

            if ($temporary !== false) {
                $written = @file_put_contents($temporary, $stored) !== false;

                if ($written) {
                    @chmod($temporary, 0600);
                }

                if (! $written || ! @rename($temporary, $path)) {
                    @unlink($temporary);
                }
            }
        }

        config(['app.key' => $stored]);
    }

    private function ensureNonDatabaseSession(): void
    {
        $driver = (string) config('session.driver', 'file');

        if (in_array($driver, ['database', 'redis', 'dynamodb'], true)) {
            config([
                'session.driver' => 'file',
                'session.connection' => null,
            ]);
        }

        $files = (string) config('session.files', storage_path('framework/sessions'));

        if (! is_dir($files)) {
            @mkdir($files, 0700, true);
        }
    }
}
