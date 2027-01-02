<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\Rw;
use App\Models\User;
use App\Models\UserRole;
use App\Support\Installer\EnvFileWriter;
use App\Support\Installer\InstallerConflictException;
use App\Support\Installer\InstallerDatabaseValidator;
use App\Support\Installer\InstallerFinalizationException;
use App\Support\Installer\InstallerLock;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class InstallController extends Controller
{
    public function __construct(
        private readonly InstallerDatabaseValidator $databaseValidator,
    ) {}

    public function show(Request $request): View
    {
        $this->abortWhenFinalLocked();

        $lock = InstallerLock::fromConfig();

        return view('install.index', [
            'nonce' => $this->currentNonce($request),
            'checks' => $this->runCompatChecks(),
            'processLocked' => $lock->isProcessLocked(),
        ]);
    }

    public function compat(Request $request): JsonResponse
    {
        $this->abortWhenFinalLocked();

        return response()->json(['checks' => $this->runCompatChecks()]);
    }

    public function configure(Request $request): JsonResponse
    {
        $this->abortWhenFinalLocked();

        if (! $this->consumeNonce($request, $request->input('nonce'))) {
            return $this->invalidNonceResponse();
        }

        $lock = InstallerLock::fromConfig();

        if ($lock->isProcessLocked() || ! $lock->acquireProcessLock()) {
            return $this->lockedResponse();
        }

        try {
            return $this->performConfigure($request);
        } finally {
            $lock->releaseProcessLock();
        }
    }

    private function performConfigure(Request $request): JsonResponse
    {
        $data = $request->validate(array_merge($this->databaseRules(), [
            'app_url' => ['nullable', 'string', 'max:255', $this->urlRule()],
            'frontend_url' => ['nullable', 'string', 'max:255', $this->urlRule()],
            'smtp_host' => ['nullable', 'string', 'max:255', $this->noControlCharsRule()],
            'smtp_port' => ['nullable', 'integer', 'between:1,65535'],
            'smtp_username' => ['nullable', 'string', 'max:255', $this->noControlCharsRule()],
            'smtp_password' => ['nullable', 'string', 'max:255', $this->noControlCharsRule()],
            'smtp_encryption' => ['nullable', 'string', 'in:tls,ssl'],
        ]));

        $params = $this->databaseParamsFrom($data);

        $validation = $this->databaseValidator->validate($params);

        if (! $validation['ok']) {
            return response()->json([
                'status' => 'rejected',
                'message' => $validation['message'],
            ], 422);
        }

        $appUrl = $this->resolveAppUrl($data['app_url'] ?? null);
        $frontendUrl = $this->resolveFrontendUrl($data['frontend_url'] ?? null, $appUrl);

        $secrets = $this->generateSecrets();
        $appKey = $secrets['app_key'];
        $identityKey = $secrets['identity_key'];
        $hmacKey = $secrets['hmac_key'];

        $envValues = $this->buildEnvValues($data, $params, $appUrl, $frontendUrl, $appKey, $identityKey, $hmacKey);

        // Drop any previously cached configuration BEFORE persisting the new
        // .env: bootstrap/cache/config.php (when present) is loaded instead
        // of config/*.php + .env on the next bootstrap, so a stale cache
        // would make the admin stage read pre-installation database settings
        // and fail its runtime-target validation. Failing here leaves the
        // existing .env untouched and makes no database changes.
        try {
            $this->dropStaleConfigCache();
        } catch (Throwable) {
            return response()->json([
                'status' => 'error',
                'message' => 'Cache konfigurasi lama tidak dapat dibersihkan. Jalankan config:clear lalu ulangi konfigurasi.',
            ], 500);
        }

        try {
            (new EnvFileWriter((string) config('installer.env_path')))->write($envValues);
        } catch (Throwable) {
            return response()->json([
                'status' => 'error',
                'message' => 'Konfigurasi tidak dapat disimpan. Periksa izin tulis server.',
            ], 500);
        }

        $this->applyRuntimeConfig($data, $params, $appUrl, $appKey, $identityKey, $hmacKey);

        $this->reloadRuntimeConfig($envValues);

        try {
            $this->verifyRuntimeDatabaseConnection($params['database']);
        } catch (Throwable) {
            return response()->json([
                'status' => 'error',
                'message' => 'Koneksi database tidak dapat diverifikasi setelah konfigurasi disimpan.',
            ], 500);
        }

        $request->session()->put('installer.database_configuration', [
            'fingerprint' => $this->databaseFingerprint($params, $request->session()->getId()),
        ]);

        $nonce = $this->issueNonce($request);

        return response()->json([
            'status' => 'configured',
            'nonce' => $nonce,
            'app_url' => $appUrl,
        ]);
    }

    public function verifyConnection(Request $request): JsonResponse
    {
        $this->abortWhenFinalLocked();

        if (! $this->consumeNonce($request, $request->input('nonce'))) {
            return $this->invalidNonceResponse();
        }

        $data = $request->validate($this->databaseRules());

        $validation = $this->databaseValidator->validate($this->databaseParamsFrom($data));

        if (! $validation['ok']) {
            return response()->json([
                'status' => 'rejected',
                'message' => $validation['message'],
            ], 422);
        }

        return response()->json([
            'status' => 'connected',
            'nonce' => $this->issueNonce($request),
        ]);
    }

    public function createAdmin(Request $request): JsonResponse
    {
        $this->abortWhenFinalLocked();

        $lock = InstallerLock::fromConfig();

        if ($lock->isProcessLocked()) {
            return $this->lockedResponse();
        }

        if (! $this->databaseConfigurationMatchesRuntime($request)) {
            return response()->json([
                'status' => 'rejected',
                'message' => 'Selesaikan konfigurasi database pada sesi installer ini sebelum membuat administrator.',
            ], 422);
        }

        if (! $this->consumeNonce($request, $request->input('nonce'))) {
            return $this->invalidNonceResponse();
        }

        try {
            $processLockAcquired = $lock->acquireProcessLock();
        } catch (Throwable) {
            return response()->json([
                'status' => 'error',
                'message' => 'Direktori lock installer tidak dapat digunakan.',
            ], 500);
        }

        if (! $processLockAcquired) {
            return $this->lockedResponse();
        }

        try {
            $database = $this->validateCurrentDatabase($request);

            if (! $database['ok']) {
                return response()->json([
                    'status' => 'rejected',
                    'message' => $database['message'],
                ], 422);
            }

            $this->runMigrations();

            $this->runRoleSeeder();

            $role = Role::query()->where('code', Role::CODE_KETUA_RW)->first();

            if ($role === null) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Role instalasi tidak tersedia.',
                ], 500);
            }

            $pending = $lock->pendingState();

            if ($pending !== null) {
                $recovered = $this->verifyPendingInstallation($role, $pending);

                if ($recovered !== null) {
                    if (! $lock->createFinalLock()) {
                        return $this->finalLockRecoveryResponse();
                    }

                    $this->removePendingLock($lock);

                    return response()->json([
                        'status' => 'installed',
                        'username' => $recovered['user']->username,
                        'rw_code' => $recovered['rw']->code,
                    ]);
                }

                if (! $lock->removePendingLock()) {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Status pemulihan installer tidak dapat dibersihkan. Periksa izin direktori lock.',
                    ], 500);
                }
            }

            if ($this->initialAdminExists($role)) {
                return response()->json([
                    'status' => 'already_installed',
                    'message' => 'Akun Ketua RW awal sudah tersedia. Instalasi tidak diulang.',
                ], 409);
            }

            $minPassword = max(8, (int) config('auth.login.min_password_length', 8));

            $data = Validator::make($request->all(), [
                'username' => ['required', 'string', 'min:3', 'max:60', 'regex:/^[A-Za-z0-9._-]+$/', 'unique:users,username'],
                'email' => ['nullable', 'string', 'email', 'max:190', 'unique:users,email'],
                'password' => ['required', 'string', 'confirmed', Password::min($minPassword)],
                'rw_code' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9._-]+$/', 'unique:rws,code'],
                'rw_name' => ['required', 'string', 'max:100', $this->noControlCharsRule()],
            ])->validate();

            if (! $lock->createPendingLock((string) $data['username'], (string) $data['rw_code'])) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Status pemulihan instalasi tidak dapat disimpan; administrator dan RW belum dibuat.',
                ], 500);
            }

            DB::transaction(function () use ($data, $role): void {
                $existingAdmin = UserRole::query()
                    ->where('role_id', $role->getKey())
                    ->where('assignment_status', UserRole::STATUS_ACTIVE)
                    ->lockForUpdate()
                    ->exists();

                if ($existingAdmin) {
                    throw new InstallerConflictException('Akun Ketua RW awal sudah tersedia.');
                }

                if (Rw::query()->where('code', $data['rw_code'])->exists()) {
                    throw new InstallerConflictException('Kode RW sudah digunakan.');
                }

                $rw = Rw::create([
                    'code' => $data['rw_code'],
                    'name' => $data['rw_name'],
                    'is_active' => true,
                ]);

                $email = isset($data['email']) && trim((string) $data['email']) !== ''
                    ? (string) $data['email']
                    : null;

                $user = User::create([
                    'username' => $data['username'],
                    'email' => $email,
                    'password' => Hash::make($data['password']),
                    'account_status' => User::STATUS_ACTIVE,
                    'must_change_password' => false,
                ]);

                UserRole::create([
                    'user_id' => $user->getKey(),
                    'role_id' => $role->getKey(),
                    'rw_id' => $rw->getKey(),
                    'rt_id' => null,
                    'assignment_status' => UserRole::STATUS_ACTIVE,
                    'valid_from' => now()->toDateString(),
                ]);
            });

            $pending = $lock->pendingState();

            if ($pending === null) {
                throw new InstallerFinalizationException('Status pemulihan instalasi tidak ditemukan setelah commit.');
            }

            $result = $this->verifyPendingInstallation($role, $pending);

            if ($result === null) {
                throw new InstallerFinalizationException('Data hasil instalasi tidak dapat diverifikasi setelah commit.');
            }

            if (! $lock->createFinalLock()) {
                return $this->finalLockRecoveryResponse();
            }

            $this->removePendingLock($lock);

            return response()->json([
                'status' => 'installed',
                'username' => $result['user']->username,
                'rw_code' => $result['rw']->code,
            ]);
        } catch (ValidationException $e) {
            throw $e;
        } catch (InstallerFinalizationException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Penyelesaian instalasi tidak dapat dikonfirmasi. Periksa status administrator dan RW; status pemulihan dipertahankan agar percobaan ulang tidak membuat duplikasi.',
            ], 500);
        } catch (InstallerConflictException $e) {
            return response()->json([
                'status' => 'conflict',
                'message' => $e->getMessage(),
            ], 409);
        } catch (Throwable) {
            return response()->json([
                'status' => 'error',
                'message' => 'Penyelesaian instalasi tidak dapat dikonfirmasi. Migrasi atau seeder mungkin sudah diterapkan; status pemulihan dipertahankan agar percobaan ulang tidak membuat duplikasi.',
            ], 500);
        } finally {
            if ($processLockAcquired) {
                $lock->releaseProcessLock();
            }
        }
    }

    private function abortWhenFinalLocked(): void
    {
        if (InstallerLock::fromConfig()->isFinal()) {
            abort(404);
        }
    }

    /**
     * Hapus cache konfigurasi lama agar request berikutnya tidak lagi membaca
     * konfigurasi pra-instalasi dari bootstrap/cache/config.php.
     */
    private function dropStaleConfigCache(): void
    {
        $path = (string) config('installer.config_cache_path', base_path('bootstrap/cache/config.php'));

        if (! is_file($path)) {
            return;
        }

        if (! @unlink($path)) {
            throw new RuntimeException('Cache konfigurasi lama tidak dapat dihapus.');
        }
    }

    /**
     * Refresh the in-process values that applyRuntimeConfig() does not set
     * from the just-written .env, so the remainder of this request and any
     * subsequent request in the same process observe the new configuration.
     * Database connection, APP_KEY, and identity keys are already applied
     * (with connection purge/change detection) by applyRuntimeConfig();
     * session/cache/queue drivers are intentionally left alone here because
     * the installer middleware owns them for the current request and the
     * next bootstrap reads them from .env now that the stale cache is gone.
     *
     * @param  array<string, string|int|bool|null>  $envValues
     */
    private function reloadRuntimeConfig(array $envValues): void
    {
        $mapping = [
            'APP_NAME' => 'app.name',
            'APP_ENV' => 'app.env',
            'FRONTEND_URL' => 'installer.frontend_url',
            'SANCTUM_STATEFUL_DOMAINS' => 'sanctum.stateful',
            'MAIL_MAILER' => 'mail.default',
            'MAIL_HOST' => 'mail.mailers.smtp.host',
            'MAIL_PORT' => 'mail.mailers.smtp.port',
            'MAIL_USERNAME' => 'mail.mailers.smtp.username',
            'MAIL_PASSWORD' => 'mail.mailers.smtp.password',
            'MAIL_ENCRYPTION' => 'mail.mailers.smtp.encryption',
        ];

        $config = [];

        foreach ($mapping as $envKey => $configKey) {
            if (! array_key_exists($envKey, $envValues)) {
                continue;
            }

            $value = $envValues[$envKey];

            if ($envKey === 'SANCTUM_STATEFUL_DOMAINS') {
                $config[$configKey] = $value === null
                    ? []
                    : array_values(array_filter(array_map('trim', explode(',', (string) $value))));

                continue;
            }

            $config[$configKey] = $value === null ? null : (string) $value;
        }

        if (array_key_exists('FRONTEND_URL', $envValues)) {
            $frontendUrl = $envValues['FRONTEND_URL'];
            $config['cors.allowed_origins'] = $frontendUrl === null || trim((string) $frontendUrl) === ''
                ? []
                : [(string) $frontendUrl];
        }

        config($config);
    }

    private function runMigrations(): void
    {
        if (is_file(base_path('bootstrap/cache/config.php'))) {
            $clearExit = Artisan::call('config:clear');

            if ($clearExit !== 0) {
                throw new InstallerConflictException('Konfigurasi cache tidak dapat dibersihkan.');
            }
        }

        $migrateExit = Artisan::call('migrate', ['--force' => true]);

        if ($migrateExit !== 0) {
            throw new InstallerConflictException('Migrasi database gagal.');
        }
    }

    private function runRoleSeeder(): void
    {
        $seedExit = Artisan::call('db:seed', ['--class' => RoleSeeder::class, '--force' => true]);

        if ($seedExit !== 0) {
            throw new InstallerConflictException('Seeder role gagal.');
        }
    }

    /**
     * @return array{ok: bool, message: string}
     */
    private function validateCurrentDatabase(Request $request): array
    {
        if (! $this->databaseConfigurationMatchesRuntime($request)) {
            return [
                'ok' => false,
                'message' => 'Konfigurasi database runtime tidak sama dengan tahap konfigurasi yang telah diverifikasi.',
            ];
        }

        $config = (array) config('database.connections.mysql', []);

        $params = [
            'host' => (string) ($config['host'] ?? ''),
            'port' => (int) ($config['port'] ?? 3306),
            'database' => (string) ($config['database'] ?? ''),
            'username' => (string) ($config['username'] ?? ''),
            'password' => (string) ($config['password'] ?? ''),
        ];

        $validation = $this->databaseValidator->validate($params);

        if (! $validation['ok']) {
            return $validation;
        }

        try {
            $this->verifyRuntimeDatabaseConnection($params['database']);
        } catch (Throwable) {
            return [
                'ok' => false,
                'message' => 'Koneksi database runtime tidak dapat diverifikasi terhadap target yang dikonfigurasi.',
            ];
        }

        return $validation;
    }

    private function databaseConfigurationMatchesRuntime(Request $request): bool
    {
        $databaseConfig = (array) config('database.connections.mysql', []);

        if (
            config('database.default') !== 'mysql'
            || ($databaseConfig['driver'] ?? null) !== 'mysql'
            || ! in_array($databaseConfig['url'] ?? null, [null, ''], true)
            || trim((string) ($databaseConfig['unix_socket'] ?? '')) !== ''
        ) {
            return false;
        }

        $stage = $request->session()->get('installer.database_configuration');

        if (! is_array($stage) || ! is_string($stage['fingerprint'] ?? null)) {
            return false;
        }

        $params = [
            'host' => (string) ($databaseConfig['host'] ?? ''),
            'port' => (int) ($databaseConfig['port'] ?? 3306),
            'database' => (string) ($databaseConfig['database'] ?? ''),
            'username' => (string) ($databaseConfig['username'] ?? ''),
            'password' => (string) ($databaseConfig['password'] ?? ''),
        ];

        return hash_equals(
            $stage['fingerprint'],
            $this->databaseFingerprint($params, $request->session()->getId()),
        );
    }

    /**
     * @param  array{host: string, port: int, database: string, username: string, password: string}  $params
     */
    private function databaseFingerprint(array $params, string $sessionId): string
    {
        return hash_hmac(
            'sha256',
            json_encode($params, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
            $sessionId,
        );
    }

    /**
     * @param  array{started_at: int, owner_token: string, username: string, rw_code: string}  $pending
     * @return array{user: User, rw: Rw}|null
     */
    private function verifyPendingInstallation(Role $role, array $pending): ?array
    {
        $assignments = UserRole::query()
            ->where('role_id', $role->getKey())
            ->where('assignment_status', UserRole::STATUS_ACTIVE)
            ->get();

        if ($assignments->isEmpty()) {
            return null;
        }

        if ($assignments->count() !== 1) {
            throw new InstallerFinalizationException('Jumlah administrator awal tidak dapat diverifikasi.');
        }

        $assignment = $assignments->first();
        $user = User::query()->find((int) $assignment->user_id);
        $rw = Rw::query()->find((int) $assignment->rw_id);

        if (
            $user === null
            || $rw === null
            || $user->username !== $pending['username']
            || $rw->code !== $pending['rw_code']
            || $user->account_status !== User::STATUS_ACTIVE
            || ! (bool) $rw->is_active
            || $assignment->rt_id !== null
            || ! $user->hasRoleInRw(Role::CODE_KETUA_RW, (int) $rw->getKey())
        ) {
            throw new InstallerFinalizationException('Data pemulihan administrator/RW tidak konsisten.');
        }

        return ['user' => $user, 'rw' => $rw];
    }

    private function removePendingLock(InstallerLock $lock): void
    {
        if (! $lock->removePendingLock()) {
            Log::warning('Installer completed but its recovery marker could not be removed.');
        }
    }

    private function finalLockRecoveryResponse(): JsonResponse
    {
        return response()->json([
            'status' => 'recovery_required',
            'message' => 'RW dan administrator sudah di-commit serta diverifikasi, tetapi lock final tidak dapat dibuat. Perbaiki izin/disk lalu ulangi; data yang ada akan diverifikasi tanpa duplikasi.',
        ], 500);
    }

    private function initialAdminExists(Role $role): bool
    {
        return UserRole::query()
            ->where('role_id', $role->getKey())
            ->where('assignment_status', UserRole::STATUS_ACTIVE)
            ->exists();
    }

    private function verifyRuntimeDatabaseConnection(string $expectedDatabase): void
    {
        $row = DB::connection('mysql')->selectOne('SELECT DATABASE() AS db');
        $actual = (string) ($row->db ?? '');

        if (strtolower($actual) !== strtolower($expectedDatabase)) {
            throw new InstallerConflictException('Database aktif tidak sesuai konfigurasi.');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array{host: string, port: int, database: string, username: string, password: string}  $params
     */
    private function applyRuntimeConfig(
        array $data,
        array $params,
        string $appUrl,
        string $appKey,
        string $identityKey,
        string $hmacKey,
    ): void {
        $current = (array) config('database.connections.mysql', []);

        $next = array_merge($current, [
            'driver' => 'mysql',
            'url' => null,
            'host' => $params['host'],
            'port' => (string) $params['port'],
            'database' => $params['database'],
            'username' => $params['username'],
            'password' => $params['password'],
            'unix_socket' => '',
        ]);

        $changed = false;

        foreach (['driver', 'host', 'port', 'database', 'username', 'password', 'unix_socket'] as $key) {
            if ((string) ($current[$key] ?? '') !== (string) ($next[$key] ?? '')) {
                $changed = true;
                break;
            }
        }

        $defaultChanged = (string) config('database.default') !== 'mysql';

        config([
            'app.key' => $appKey,
            'installer.pending_app_key' => $appKey,
            'app.url' => $appUrl,
            'database.default' => 'mysql',
            'database.connections.mysql' => $next,
            'identity.encryption_key' => $identityKey,
            'identity.hmac_key' => $hmacKey,
        ]);

        if ($changed || $defaultChanged) {
            DB::purge('mysql');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array{host: string, port: int, database: string, username: string, password: string}  $params
     * @return array<string, string|int|bool|null>
     */
    private function buildEnvValues(
        array $data,
        array $params,
        string $appUrl,
        string $frontendUrl,
        string $appKey,
        string $identityKey,
        string $hmacKey,
    ): array {
        $values = [
            'APP_NAME' => 'RT RW Digital',
            'APP_ENV' => 'production',
            'APP_DEBUG' => false,
            'APP_URL' => $appUrl,
            'APP_KEY' => $appKey,
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => $params['host'],
            'DB_PORT' => $params['port'],
            'DB_DATABASE' => $params['database'],
            'DB_USERNAME' => $params['username'],
            'DB_PASSWORD' => $params['password'],
            'SESSION_DRIVER' => 'database',
            'SESSION_LIFETIME' => 120,
            'SESSION_ENCRYPT' => false,
            'SESSION_SECURE_COOKIE' => str_starts_with($appUrl, 'https://'),
            'SESSION_SAME_SITE' => 'lax',
            'CACHE_STORE' => 'database',
            'QUEUE_CONNECTION' => 'database',
            'FRONTEND_URL' => $frontendUrl,
            'SANCTUM_STATEFUL_DOMAINS' => $this->statefulDomains($appUrl, $frontendUrl),
            'IDENTITY_ENCRYPTION_KEY' => $identityKey,
            'IDENTITY_HMAC_KEY' => $hmacKey,
        ];

        if (isset($data['smtp_host']) && trim((string) $data['smtp_host']) !== '') {
            $values['MAIL_MAILER'] = 'smtp';
            $values['MAIL_HOST'] = (string) $data['smtp_host'];
            $values['MAIL_PORT'] = (int) ($data['smtp_port'] ?? 587);
            $values['MAIL_USERNAME'] = (string) ($data['smtp_username'] ?? '');
            $values['MAIL_PASSWORD'] = (string) ($data['smtp_password'] ?? '');
            $values['MAIL_ENCRYPTION'] = (string) ($data['smtp_encryption'] ?? 'tls');
        } else {
            $values['MAIL_MAILER'] = 'log';
        }

        return $values;
    }

    private function statefulDomains(string $appUrl, string $frontendUrl): string
    {
        $domains = [];

        foreach ([$appUrl, $frontendUrl] as $url) {
            $host = parse_url($url, PHP_URL_HOST);
            $port = parse_url($url, PHP_URL_PORT);

            if (! is_string($host) || $host === '') {
                continue;
            }

            $domains[] = $port !== null ? $host.':'.$port : $host;
        }

        return implode(',', array_values(array_unique($domains)));
    }

    /**
     * @return array{app_key: string, identity_key: string, hmac_key: string}
     */
    private function generateSecrets(): array
    {
        do {
            $app = random_bytes(32);
            $identity = random_bytes(32);
            $hmac = random_bytes(32);
        } while ($app === $identity || $app === $hmac || $identity === $hmac);

        return [
            'app_key' => 'base64:'.base64_encode($app),
            'identity_key' => bin2hex($identity),
            'hmac_key' => bin2hex($hmac),
        ];
    }

    private function resolveAppUrl(mixed $value): string
    {
        if (is_string($value) && trim($value) !== '') {
            return trim($value);
        }

        return 'http://localhost';
    }

    private function resolveFrontendUrl(mixed $value, string $appUrl): string
    {
        if (is_string($value) && trim($value) !== '') {
            return trim($value);
        }

        $scheme = parse_url($appUrl, PHP_URL_SCHEME);
        $host = parse_url($appUrl, PHP_URL_HOST);
        $port = parse_url($appUrl, PHP_URL_PORT);

        if (! is_string($scheme) || ! is_string($host)) {
            return $appUrl;
        }

        return $scheme.'://'.$host.($port !== null ? ':'.$port : '');
    }

    /**
     * @return array{host: string, port: int, database: string, username: string, password: string}
     */
    private function databaseParamsFrom(array $data): array
    {
        return [
            'host' => (string) $data['db_host'],
            'port' => (int) $data['db_port'],
            'database' => trim((string) $data['db_database']),
            'username' => (string) $data['db_username'],
            'password' => (string) ($data['db_password'] ?? ''),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function databaseRules(): array
    {
        return [
            'db_host' => ['required', 'string', 'max:255', $this->noControlCharsRule(true)],
            'db_port' => ['required', 'integer', 'between:1,65535'],
            'db_database' => ['required', 'string', 'max:64', $this->noControlCharsRule()],
            'db_username' => ['required', 'string', 'max:80', $this->noControlCharsRule()],
            'db_password' => ['nullable', 'string', 'max:255', $this->noControlCharsRule()],
        ];
    }

    private function noControlCharsRule(bool $rejectWhitespace = false): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($rejectWhitespace): void {
            if (! is_string($value)) {
                return;
            }

            if (preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
                $fail('Nilai mengandung karakter yang tidak diizinkan.');
            }

            if ($rejectWhitespace && preg_match('/\s/', $value) === 1) {
                $fail('Nilai tidak boleh mengandung spasi.');
            }
        };
    }

    private function urlRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            if (! is_string($value) || trim($value) === '') {
                return;
            }

            if (preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
                $fail('URL aplikasi tidak valid.');

                return;
            }

            if (filter_var($value, FILTER_VALIDATE_URL) === false) {
                $fail('URL aplikasi tidak valid.');

                return;
            }

            $scheme = parse_url($value, PHP_URL_SCHEME);
            $host = parse_url($value, PHP_URL_HOST);

            if (! is_string($scheme) || ! in_array(strtolower($scheme), ['http', 'https'], true)) {
                $fail('URL aplikasi harus menggunakan http atau https.');

                return;
            }

            if (! is_string($host) || $host === '') {
                $fail('URL aplikasi tidak memiliki host.');
            }
        };
    }

    /**
     * @return list<array{name: string, ok: bool, message: string}>
     */
    private function runCompatChecks(): array
    {
        $checks = [[
            'name' => 'php',
            'ok' => version_compare(PHP_VERSION, '8.3.0', '>='),
            'message' => PHP_VERSION,
        ]];

        foreach (['pdo_mysql', 'mbstring', 'xml', 'curl', 'zip', 'gd', 'fileinfo', 'openssl', 'bcmath', 'intl'] as $extension) {
            $loaded = extension_loaded($extension);

            $checks[] = [
                'name' => $extension,
                'ok' => $loaded,
                'message' => $loaded ? 'loaded' : 'missing',
            ];
        }

        $checks[] = [
            'name' => 'storage_writable',
            'ok' => is_writable(storage_path()),
            'message' => is_writable(storage_path()) ? 'writable' : 'not writable',
        ];
        $checks[] = [
            'name' => 'bootstrap_cache_writable',
            'ok' => is_writable(base_path('bootstrap/cache')),
            'message' => is_writable(base_path('bootstrap/cache')) ? 'writable' : 'not writable',
        ];
        $checks[] = [
            'name' => 'upload_max_filesize',
            'ok' => $this->iniBytes((string) ini_get('upload_max_filesize')) >= 10 * 1024 * 1024,
            'message' => (string) ini_get('upload_max_filesize'),
        ];
        $checks[] = [
            'name' => 'post_max_size',
            'ok' => $this->iniBytes((string) ini_get('post_max_size')) >= 10 * 1024 * 1024,
            'message' => (string) ini_get('post_max_size'),
        ];
        $checks[] = [
            'name' => 'memory_limit',
            'ok' => $this->iniBytes((string) ini_get('memory_limit')) >= 256 * 1024 * 1024,
            'message' => (string) ini_get('memory_limit'),
        ];

        return $checks;
    }

    private function iniBytes(string $value): int
    {
        $value = trim($value);

        if ($value === '-1') {
            return PHP_INT_MAX;
        }

        $unit = strtolower(substr($value, -1));
        $number = (int) $value;

        return match ($unit) {
            'g' => $number * 1024 * 1024 * 1024,
            'm' => $number * 1024 * 1024,
            'k' => $number * 1024,
            default => (int) $value,
        };
    }

    private function currentNonce(Request $request): string
    {
        $stored = $request->session()->get('install_nonce');

        if (
            is_array($stored)
            && is_string($stored['value'] ?? null)
            && is_int($stored['expires_at'] ?? null)
            && $stored['expires_at'] > time()
        ) {
            return $stored['value'];
        }

        return $this->issueNonce($request);
    }

    private function issueNonce(Request $request): string
    {
        $value = bin2hex(random_bytes(32));
        $ttl = max(60, (int) config('installer.nonce_ttl_seconds', 3600));

        $request->session()->put('install_nonce', [
            'value' => $value,
            'expires_at' => time() + $ttl,
        ]);

        return $value;
    }

    private function consumeNonce(Request $request, mixed $candidate): bool
    {
        $stored = $request->session()->get('install_nonce');

        if (! is_array($stored) || ! isset($stored['value'], $stored['expires_at'])) {
            return false;
        }

        $request->session()->forget('install_nonce');

        if ((int) $stored['expires_at'] <= time()) {
            return false;
        }

        if (! is_string($candidate) || ! hash_equals((string) $stored['value'], $candidate)) {
            return false;
        }

        return true;
    }

    private function invalidNonceResponse(): JsonResponse
    {
        return response()->json([
            'status' => 'invalid_nonce',
            'message' => 'Nonce instalasi tidak valid atau sudah digunakan. Muat ulang halaman installer.',
        ], 403);
    }

    private function lockedResponse(): JsonResponse
    {
        return response()->json([
            'status' => 'terkunci',
            'message' => 'Proses instalasi lain sedang berjalan.',
        ], 409);
    }
}
