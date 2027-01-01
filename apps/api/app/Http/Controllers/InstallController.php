<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\Rw;
use App\Models\User;
use App\Models\UserRole;
use App\Support\Environment\DatabaseServerValidator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class InstallController extends Controller
{
    private string $lockPath;

    private string $inProgressLockPath;

    private string $sessionKey = 'install_token';

    public function __construct()
    {
        $this->lockPath = dirname(base_path()).'/.install.lock';
        $this->inProgressLockPath = dirname(base_path()).'/.install.in_progress';
    }

    public function isLocked(): bool
    {
        return file_exists($this->lockPath);
    }

    public function isInProgress(): bool
    {
        return file_exists($this->inProgressLockPath);
    }

    public function show(Request $request)
    {
        if ($this->isLocked()) {
            abort(404);
        }

        // Generate nonce
        $nonce = bin2hex(random_bytes(32));
        $request->session()->put('install_nonce', $nonce);
        $request->session()->put('install_nonce_created_at', now()->timestamp);

        // Generate install token for locking
        $installToken = bin2hex(random_bytes(32));
        $request->session()->put($this->sessionKey, $installToken);

        return view('install.index', [
            'nonce' => $nonce,
        ]);
    }

    public function compat(Request $request)
    {
        if ($this->isLocked()) {
            abort(404);
        }
        $checks = $this->runCompatChecks();

        return response()->json(['checks' => $checks]);
    }

    private function runCompatChecks(): array
    {
        $checks = [];
        $checks[] = [
            'name' => 'php',
            'ok' => version_compare(PHP_VERSION, '8.3.0', '>='),
            'message' => PHP_VERSION,
        ];
        $requiredExts = ['pdo_mysql', 'mbstring', 'xml', 'curl', 'zip', 'gd', 'fileinfo', 'openssl', 'bcmath', 'intl'];
        foreach ($requiredExts as $ext) {
            $loaded = extension_loaded($ext);
            $checks[] = [
                'name' => $ext,
                'ok' => $loaded,
                'message' => $loaded ? 'loaded' : 'missing',
            ];
        }
        $checks[] = [
            'name' => 'storage_writable',
            'ok' => is_writable(storage_path()),
            'message' => storage_path(),
        ];
        $checks[] = [
            'name' => 'cache_writable',
            'ok' => is_writable(base_path('bootstrap/cache')),
            'message' => base_path('bootstrap/cache'),
        ];
        $checks[] = [
            'name' => 'upload_max_filesize',
            'ok' => $this->iniBytes(ini_get('upload_max_filesize')) >= 10 * 1024 * 1024,
            'message' => ini_get('upload_max_filesize'),
        ];
        $checks[] = [
            'name' => 'post_max_size',
            'ok' => $this->iniBytes(ini_get('post_max_size')) >= 10 * 1024 * 1024,
            'message' => ini_get('post_max_size'),
        ];
        $checks[] = [
            'name' => 'memory_limit',
            'ok' => $this->iniBytes(ini_get('memory_limit')) >= 256 * 1024 * 1024,
            'message' => ini_get('memory_limit'),
        ];

        return $checks;
    }

    private function iniBytes(string $key): int
    {
        $v = trim((string) ini_get($key));
        if ($v === '-1') {
            return PHP_INT_MAX;
        }
        $unit = strtolower(substr($v, -1));
        $num = (int) $v;

        return match ($unit) {
            'g' => $num * 1024 * 1024 * 1024,
            'm' => $num * 1024 * 1024,
            'k' => $num * 1024,
            default => (int) $v,
        };
    }

    private function validateNonce(Request $request): bool
    {
        $nonce = $request->input('nonce');
        $sessionNonce = $request->session()->get('install_nonce');
        $createdAt = $request->session()->get('install_nonce_created_at');

        if (! $nonce || ! $sessionNonce || $nonce !== $sessionNonce) {
            return false;
        }

        // Check expiration (5 minutes)
        if (! $createdAt || (now()->timestamp - $createdAt) > 300) {
            return false;
        }

        // Consume the nonce
        $request->session()->forget('install_nonce');
        $request->session()->forget('install_nonce_created_at');

        return true;
    }

    private function acquireInProgressLock(Request $request): bool
    {
        $installToken = $request->session()->get($this->sessionKey);
        if (! $installToken) {
            return false;
        }

        if (file_exists($this->inProgressLockPath)) {
            $existingToken = file_get_contents($this->inProgressLockPath);
            if ($existingToken !== $installToken) {
                return false;
            }
        }

        $written = file_put_contents($this->inProgressLockPath, $installToken, LOCK_EX);
        if ($written === false) {
            return false;
        }
        chmod($this->inProgressLockPath, 0600);

        return true;
    }

    private function releaseInProgressLock(): void
    {
        if (file_exists($this->inProgressLockPath)) {
            @unlink($this->inProgressLockPath);
        }
    }

    private function createLock(): bool
    {
        $dir = dirname($this->lockPath);
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        $fp = fopen($this->lockPath, 'x');
        if ($fp === false) {
            return false;
        }
        fwrite($fp, (string) time());
        fflush($fp);
        fclose($fp);
        chmod($this->lockPath, 0600);

        return true;
    }

    /**
     * Dotenv-compatible value encoder
     */
    private function dotenvEncode(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        // Reject CR, LF, and control characters
        if (preg_match('/[\r\n\x00-\x1f\x7f]/', $value)) {
            throw new \RuntimeException('Value contains prohibited control characters');
        }

        // If value contains spaces or special chars, quote it
        if (preg_match('/\s|#|=/', $value) || str_contains($value, '"') || str_contains($value, "'")) {
            // Escape backslashes and quotes for double-quoted value
            $escaped = str_replace(['\\', '"'], ['\\\\', '\\"'], $value);

            return '"'.$escaped.'"';
        }

        return $value;
    }

    private function validateAppUrl(?string $appUrl): string
    {
        $appUrl = trim((string) $appUrl);
        if (empty($appUrl)) {
            return 'http://localhost';
        }
        if (! filter_var($appUrl, FILTER_VALIDATE_URL)) {
            throw new \RuntimeException('Invalid APP_URL');
        }

        return $appUrl;
    }

    public function configure(Request $request)
    {
        if ($this->isLocked()) {
            abort(404);
        }

        if (! $this->validateNonce($request)) {
            return response()->json(['status' => 'invalid_nonce'], 422);
        }

        $data = $request->validate([
            'db_host' => 'required|string',
            'db_port' => 'required|integer',
            'db_database' => 'required|string',
            'db_username' => 'required|string',
            'db_password' => 'nullable|string',
            'smtp_host' => 'nullable|string',
            'smtp_port' => 'nullable|integer',
            'smtp_username' => 'nullable|string',
            'smtp_password' => 'nullable|string',
            'smtp_encryption' => 'nullable|string',
            'app_url' => 'nullable|string',
        ]);

        $envPath = base_path('.env');
        $identityKey = bin2hex(random_bytes(32));
        $hmacKey = bin2hex(random_bytes(32));

        // Determine APP_URL
        $appUrl = $this->validateAppUrl($data['app_url'] ?? null);

        $lines = [
            'APP_NAME='.$this->dotenvEncode('RT RW Digital'),
            'APP_ENV=production',
            'APP_DEBUG=false',
            'APP_URL='.$this->dotenvEncode($appUrl),
            'APP_KEY=',
            'DB_CONNECTION=mysql',
            'DB_HOST='.$this->dotenvEncode($data['db_host']),
            'DB_PORT='.$this->dotenvEncode((string) $data['db_port']),
            'DB_DATABASE='.$this->dotenvEncode($data['db_database']),
            'DB_USERNAME='.$this->dotenvEncode($data['db_username']),
            'DB_PASSWORD='.$this->dotenvEncode($data['db_password'] ?? ''),
        ];

        if (! empty($data['smtp_host'])) {
            $lines[] = 'MAIL_MAILER=smtp';
            $lines[] = 'MAIL_HOST='.$this->dotenvEncode($data['smtp_host']);
            $lines[] = 'MAIL_PORT='.$this->dotenvEncode((string) ($data['smtp_port'] ?? '587'));
            $lines[] = 'MAIL_USERNAME='.$this->dotenvEncode($data['smtp_username'] ?? '');
            $lines[] = 'MAIL_PASSWORD='.$this->dotenvEncode($data['smtp_password'] ?? '');
            $lines[] = 'MAIL_ENCRYPTION='.$this->dotenvEncode($data['smtp_encryption'] ?? 'tls');
        }

        $lines[] = 'IDENTITY_ENCRYPTION_KEY='.$this->dotenvEncode($identityKey);
        $lines[] = 'IDENTITY_HMAC_KEY='.$this->dotenvEncode($hmacKey);

        // Write atomically
        $tmpPath = $envPath.'.tmp.'.uniqid('', true);
        try {
            $written = file_put_contents($tmpPath, implode("\n", $lines)."\n");
            if ($written === false) {
                throw new \RuntimeException('Gagal menulis file konfigurasi sementara');
            }
            if (! chmod($tmpPath, 0600)) {
                throw new \RuntimeException('Gagal menetapkan permission file');
            }
            if (rename($tmpPath, $envPath) === false) {
                throw new \RuntimeException('Gagal menyimpan konfigurasi');
            }
        } catch (\Throwable $e) {
            if (file_exists($tmpPath)) {
                @unlink($tmpPath);
            }
            throw $e;
        }

        // Generate APP_KEY
        $exitCode = Artisan::call('key:generate', ['--force' => true]);
        if ($exitCode !== 0) {
            throw new \RuntimeException('Key generation failed');
        }

        return response()->json(['status' => 'configured']);
    }

    public function verifyConnection(Request $request)
    {
        if ($this->isLocked()) {
            abort(404);
        }

        $data = $request->validate([
            'db_host' => 'required|string',
            'db_port' => 'required|integer',
            'db_database' => 'required|string',
            'db_username' => 'required|string',
            'db_password' => 'nullable|string',
        ]);

        try {
            $pdo = new \PDO(
                "mysql:host={$data['db_host']};port={$data['db_port']};dbname={$data['db_database']}",
                $data['db_username'],
                $data['db_password'] ?? '',
                [
                    \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                    \PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );

            $version = $pdo->query('SELECT VERSION()')->fetchColumn();
            $comment = $pdo->query('SELECT @@version_comment')->fetchColumn();
            $actualDb = $pdo->query('SELECT DATABASE()')->fetchColumn();

            // Validate connection name
            $connCheck = DatabaseServerValidator::validateConnectionName('mysql');
            if (! $connCheck['ok']) {
                return response()->json(['status' => 'failed', 'message' => 'Invalid connection name'], 422);
            }

            // Validate server identity
            $identityCheck = DatabaseServerValidator::validateServerIdentity($version, $comment);
            if (! $identityCheck['ok']) {
                return response()->json(['status' => 'failed', 'message' => 'Unsupported database server'], 422);
            }

            // Validate minimum version
            $versionCheck = DatabaseServerValidator::validateMinimumVersion($version, $comment);
            if (! $versionCheck['ok']) {
                return response()->json(['status' => 'failed', 'message' => 'MySQL version too old'], 422);
            }

            // Validate database target
            $targetCheck = DatabaseServerValidator::validateDatabaseTarget($actualDb, $data['db_database']);
            if (! $targetCheck['ok']) {
                return response()->json(['status' => 'failed', 'message' => 'Database target mismatch'], 422);
            }

            // Reject development/test databases
            if ($data['db_database'] === 'rt_rw_digital' || $data['db_database'] === 'rt_rw_digital_test') {
                return response()->json(['status' => 'failed', 'message' => 'Development/test database not allowed'], 422);
            }

            return response()->json(['status' => 'connected']);
        } catch (\PDOException $e) {
            return response()->json(['status' => 'failed', 'message' => 'Connection failed'], 422);
        }
    }

    public function createAdmin(Request $request)
    {
        if ($this->isLocked()) {
            abort(404);
        }

        // Acquire in-progress lock
        if (! $this->acquireInProgressLock($request)) {
            return response()->json(['status' => 'concurrent_installation'], 409);
        }

        try {
            // Validate nonce
            if (! $this->validateNonce($request)) {
                $this->releaseInProgressLock();

                return response()->json(['status' => 'invalid_nonce'], 422);
            }

            $data = $request->validate([
                'username' => 'required|string|min:3|max:60|regex:/^[A-Za-z0-9._-]+$/',
                'email' => 'required|email',
                'password' => 'required|string|min:8|confirmed',
                'rw_code' => 'required|string',
            ]);

            // Check duplicates before proceeding
            if (User::where('username', $data['username'])->exists()) {
                $this->releaseInProgressLock();

                return response()->json(['status' => 'duplicate_username'], 422);
            }
            if (User::where('email', $data['email'])->exists()) {
                $this->releaseInProgressLock();

                return response()->json(['status' => 'duplicate_email'], 422);
            }
            if (Rw::where('code', $data['rw_code'])->exists()) {
                $this->releaseInProgressLock();

                return response()->json(['status' => 'duplicate_rw_code'], 422);
            }

            // Verify DB connection using submitted parameters
            $this->verifyDatabaseConnection();

            // Run migrations (non-destructive, separate from transaction)
            $migrateExit = Artisan::call('migrate', ['--force' => true]);
            if ($migrateExit !== 0) {
                $this->releaseInProgressLock();
                throw new \RuntimeException('Migration failed');
            }

            // Run RoleSeeder
            $seedExit = Artisan::call('db:seed', ['--class' => 'RoleSeeder', '--force' => true]);
            if ($seedExit !== 0) {
                $this->releaseInProgressLock();
                throw new \RuntimeException('Seeder failed');
            }

            // Verify required role exists
            $role = Role::where('code', Role::CODE_KETUA_RW)->first();
            if (! $role) {
                $this->releaseInProgressLock();
                throw new \RuntimeException('Required role not found');
            }

            // Create RW with unique code
            $rw = Rw::create([
                'code' => $data['rw_code'],
                'name' => $data['rw_code'],
                'is_active' => true,
            ]);

            // Create admin user
            $user = User::create([
                'username' => $data['username'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
                'account_status' => User::STATUS_ACTIVE,
            ]);

            // Assign ketua_rw role using newly created RW's actual ID
            UserRole::create([
                'user_id' => $user->id,
                'role_id' => $role->id,
                'rw_id' => $rw->id,
                'rt_id' => null,
                'assignment_status' => 'active',
                'valid_from' => now(),
            ]);

            // Verify records and relationships
            if (! $user->exists || ! $rw->exists) {
                $this->releaseInProgressLock();
                throw new \RuntimeException('Record creation failed');
            }

            // Create final lock
            if (! $this->createLock()) {
                $this->releaseInProgressLock();
                throw new \RuntimeException('Failed to create installation lock');
            }

            // Release in-progress lock
            $this->releaseInProgressLock();

            return response()->json(['status' => 'installed', 'user_id' => $user->id, 'rw_id' => $rw->id]);
        } catch (\Throwable $e) {
            $this->releaseInProgressLock();
            throw $e;
        }
    }

    private function verifyDatabaseConnection(): void
    {
        $pdo = DB::connection('mysql')->getPdo();
        $version = $pdo->query('SELECT VERSION()')->fetchColumn();
        $comment = $pdo->query('SELECT @@version_comment')->fetchColumn();
        $actualDb = $pdo->query('SELECT DATABASE()')->fetchColumn();
        $configuredDb = config('database.connections.mysql.database');

        $connCheck = DatabaseServerValidator::validateConnectionName('mysql');
        if (! $connCheck['ok']) {
            throw new \RuntimeException('Invalid connection name');
        }

        $identityCheck = DatabaseServerValidator::validateServerIdentity($version, $comment);
        if (! $identityCheck['ok']) {
            throw new \RuntimeException('Invalid server identity');
        }

        $versionCheck = DatabaseServerValidator::validateMinimumVersion($version, $comment);
        if (! $versionCheck['ok']) {
            throw new \RuntimeException('MySQL version too old');
        }

        $targetCheck = DatabaseServerValidator::validateDatabaseTarget($actualDb, $configuredDb);
        if (! $targetCheck['ok']) {
            throw new \RuntimeException('Database target mismatch');
        }

        if ($configuredDb === 'rt_rw_digital' || $configuredDb === 'rt_rw_digital_test') {
            throw new \RuntimeException('Development/test database not allowed');
        }
    }
}
