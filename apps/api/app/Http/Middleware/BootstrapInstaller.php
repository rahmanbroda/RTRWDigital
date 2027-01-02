<?php

namespace App\Http\Middleware;

use App\Support\Installer\InstallerLock;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keep installer requests independent of production database-backed cache and sessions.
 */
final class BootstrapInstaller
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->isInstallerRequest($request)) {
            return $next($request);
        }

        $originalCacheDefault = config('cache.default');
        $originalSessionDriver = config('session.driver');
        $originalSessionConnection = config('session.connection');
        $lock = InstallerLock::fromConfig();
        $wasFinal = $lock->isFinal();
        $bootstrapKey = null;
        $permanentKey = (string) config('app.key', '');

        try {
            if (
                ! $wasFinal
                && ! $this->isValidApplicationKey(config('installer.pending_app_key'))
                && $this->isValidApplicationKey($permanentKey)
            ) {
                config(['installer.pending_app_key' => $permanentKey]);
            }

            $this->ensureInstallerCache();
            $this->ensurePersistentSession();

            if (! $wasFinal) {
                $bootstrapKey = $this->ensureApplicationKey();
            }

            $response = $next($request);

            if (! $wasFinal && ! $lock->isFinal()) {
                config(['app.key' => $bootstrapKey]);

                return $response;
            }

            if (! $wasFinal) {
                $permanentKey = (string) config('installer.pending_app_key', $permanentKey);
                config(['app.key' => $permanentKey]);
                app()->forgetInstance('encrypter');
                Facade::clearResolvedInstance('encrypter');
            }

            if (! $lock->removePendingLock()) {
                Log::warning('Installer recovery marker remains after finalization because it could not be removed.');
            }

            $this->removeBootstrapKey();

            return $response;
        } finally {
            config([
                'cache.default' => $originalCacheDefault,
                'session.driver' => $originalSessionDriver,
                'session.connection' => $originalSessionConnection,
            ]);

            if (app()->bound('session')) {
                app('session')->forgetDrivers();
            }

            app()->forgetInstance('session.store');
            app()->forgetInstance('cache.store');
        }
    }

    private function isInstallerRequest(Request $request): bool
    {
        return $request->is('install') || $request->is('install/*');
    }

    private function ensureApplicationKey(): string
    {
        $path = (string) config('installer.bootstrap_key_path', storage_path('framework/installer.key'));
        $stored = $this->readBootstrapKey($path);

        if (! $this->isValidApplicationKey($stored)) {
            $configured = (string) config('app.key', '');
            $stored = $this->isValidApplicationKey($configured)
                ? $configured
                : 'base64:'.base64_encode(random_bytes(32));

            $directory = dirname($path);
            $this->ensureWritableDirectory($directory, 'kunci bootstrap installer');

            if (is_file($path) && ! @unlink($path)) {
                throw new RuntimeException('Kunci bootstrap installer yang rusak tidak dapat diganti.');
            }

            $handle = @fopen($path, 'x');

            if ($handle === false) {
                $existing = $this->readBootstrapKey($path);

                if ($this->isValidApplicationKey($existing)) {
                    $stored = $existing;
                } else {
                    throw new RuntimeException('Kunci bootstrap installer tidak dapat dibuat.');
                }
            } else {
                try {
                    if (! flock($handle, LOCK_EX) || ! $this->writeAll($handle, $stored) || ! fflush($handle)) {
                        throw new RuntimeException('Kunci bootstrap installer tidak dapat disimpan.');
                    }

                    if (function_exists('fsync') && ! fsync($handle)) {
                        throw new RuntimeException('Kunci bootstrap installer tidak dapat disimpan ke disk.');
                    }

                    if (! @chmod($path, 0600)) {
                        throw new RuntimeException('Permission kunci bootstrap installer tidak dapat dibatasi.');
                    }
                } catch (\Throwable $exception) {
                    @unlink($path);

                    throw $exception;
                } finally {
                    flock($handle, LOCK_UN);
                    fclose($handle);
                }
            }
        }

        config(['app.key' => $stored]);

        return $stored;
    }

    private function readBootstrapKey(string $path): ?string
    {
        if (! is_file($path)) {
            return null;
        }

        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            throw new RuntimeException('Kunci bootstrap installer tidak dapat dibaca.');
        }

        try {
            if (! flock($handle, LOCK_SH)) {
                throw new RuntimeException('Kunci bootstrap installer tidak dapat dibaca.');
            }

            $contents = stream_get_contents($handle);

            if ($contents === false) {
                throw new RuntimeException('Kunci bootstrap installer tidak dapat dibaca.');
            }

            $key = trim($contents);

            return $this->isValidApplicationKey($key) ? $key : null;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    private function isValidApplicationKey(?string $key): bool
    {
        if (! is_string($key) || ! str_starts_with($key, 'base64:')) {
            return false;
        }

        $decoded = base64_decode(substr($key, 7), true);

        return is_string($decoded) && strlen($decoded) === 32;
    }

    private function ensureInstallerCache(): void
    {
        $store = (array) config('cache.stores.installer', []);

        if (($store['driver'] ?? null) !== 'file') {
            throw new RuntimeException('Cache limiter installer harus menggunakan file store.');
        }

        $this->ensureWritableDirectory((string) ($store['path'] ?? ''), 'cache limiter installer');
        $this->ensureWritableDirectory((string) ($store['lock_path'] ?? ''), 'lock cache limiter installer');
        $this->ensureWritableDirectory((string) config('cache.stores.file.path', ''), 'cache aplikasi installer');
        $this->ensureWritableDirectory((string) config('cache.stores.file.lock_path', ''), 'lock cache aplikasi installer');

        config(['cache.default' => 'file']);
    }

    private function ensurePersistentSession(): void
    {
        $files = (string) config('session.files', storage_path('framework/sessions'));
        $this->ensureWritableDirectory($files, 'session installer');

        config([
            'session.driver' => 'file',
            'session.connection' => null,
        ]);
    }

    private function ensureWritableDirectory(string $directory, string $description): void
    {
        if ($directory === '') {
            throw new RuntimeException('Direktori '.$description.' tidak dikonfigurasi.');
        }

        if (! is_dir($directory) && ! @mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new RuntimeException('Direktori '.$description.' tidak dapat dibuat.');
        }

        if (! is_writable($directory)) {
            throw new RuntimeException('Direktori '.$description.' tidak dapat ditulis.');
        }

        $probe = @tempnam($directory, '.installer-write-');

        if ($probe === false) {
            throw new RuntimeException('Direktori '.$description.' tidak dapat ditulis.');
        }

        if (! @unlink($probe)) {
            throw new RuntimeException('File sementara '.$description.' tidak dapat dibersihkan.');
        }
    }

    private function writeAll(mixed $handle, string $contents): bool
    {
        $offset = 0;
        $length = strlen($contents);

        while ($offset < $length) {
            $written = @fwrite($handle, substr($contents, $offset));

            if ($written === false || $written === 0) {
                return false;
            }

            $offset += $written;
        }

        return true;
    }

    private function removeBootstrapKey(): void
    {
        $path = (string) config('installer.bootstrap_key_path', storage_path('framework/installer.key'));

        if (is_file($path) && ! @unlink($path)) {
            Log::warning('Installer bootstrap key remains after finalization because it could not be removed.');
        }
    }
}
