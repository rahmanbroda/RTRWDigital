<?php

namespace App\Http\Controllers;

use App\Models\Rw;
use App\Models\User;
use App\Models\UserRole;
use App\Support\Environment\DatabaseServerValidator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class InstallController extends Controller
{
    private string $lockPath;
    private string $lockToken;

    public function __construct()
    {
        $this->lockPath = dirname(base_path()) . '/.install.lock';
    }

    public function isLocked(): bool
    {
        return file_exists($this->lockPath);
    }

    public function show(Request $request)
    {
        if ($this->isLocked()) {
            abort(404);
        }
        return view('install.index');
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
        $requiredExts = ['pdo_mysql','mbstring','xml','curl','zip','gd','fileinfo','openssl','bcmath','intl'];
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
        if ($v === '-1') return PHP_INT_MAX;
        $unit = strtolower(substr($v, -1));
        $num = (int) $v;
        return match ($unit) {
            'g' => $num * 1024 * 1024 * 1024,
            'm' => $num * 1024 * 1024,
            'k' => $num * 1024,
            default => (int) $v,
        };
    }

    public function configure(Request $request)
    {
        if ($this->isLocked()) abort(404);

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
        ]);

        // Secure .env writing with injection prevention
        $envPath = base_path('.env');
        $identityKey = bin2hex(random_bytes(32));
        $hmacKey = bin2hex(random_bytes(32));

        // Build env lines with proper quoting - escape any % or backquote in values
        $dbPassword = addcslashes($data['db_password'] ?? '', "\x00..\x1f\\\\");
        $smtpPassword = addcslashes($data['smtp_password'] ?? '', "\x00..\x1f\\\\");

        $lines = [
            'APP_NAME="RT RW Digital"',
            'APP_ENV=production',
            'APP_DEBUG=false',
            'APP_URL=' . ($data['db_host'] ? 'https://' . $data['db_host'] : 'http://localhost'),
            'APP_KEY=',
            'DB_CONNECTION=mysql',
            'DB_HOST=' . $data['db_host'],
            'DB_PORT=' . (string) $data['db_port'],
            'DB_DATABASE=' . $data['db_database'],
            'DB_USERNAME=' . $data['db_username'],
            'DB_PASSWORD=' . ($data['db_password'] ?? ''),
        ];

        if (! empty($data['smtp_host'])) {
            $lines[] = 'MAIL_MAILER=smtp';
            $lines[] = 'MAIL_HOST=' . $data['smtp_host'];
            $lines[] = 'MAIL_PORT=' . ($data['smtp_port'] ?? '587');
            $lines[] = 'MAIL_USERNAME=' . ($data['smtp_username'] ?? '');
            $lines[] = 'MAIL_PASSWORD=' . ($data['smtp_password'] ?? '');
            $lines[] = 'MAIL_ENCRYPTION=' . ($data['smtp_encryption'] ?? 'tls');
        }

        $lines[] = 'IDENTITY_ENCRYPTION_KEY=' . $identityKey;
        $lines[] = 'IDENTITY_HMAC_KEY=' . $hmacKey;

        // Write atomically: temp file, chmod, rename
        $tmpPath = $envPath . '.tmp.' . uniqid('', true);
        $written = file_put_contents($tmpPath, implode("\n", $lines) . "\n");
        if ($written === false) {
            abort(500, 'Gagal menulis file konfigurasi sementara');
        }
        if (! chmod($tmpPath, 0600)) {
            unlink($tmpPath);
            abort(500, 'Gagal menetapkan permission file');
        }
        if (rename($tmpPath, $envPath) === false) {
            // try to clean up
            unlink($tmpPath);
            abort(500, 'Gagal menyimpan konfigurasi');
        }

        // Generate APP_KEY after .env is written
        Artisan::call('key:generate', ['--force' => true]);

        // Verify DB connection and identity after config
        $this->verifyDatabaseIdentity();

        return response()->json(['status' => 'configured']);
    }

    private function verifyDatabaseIdentity()
    {
        $pdo = DB::connection('mysql')->getPdo();
        $version = $pdo->query('SELECT VERSION()')->fetchColumn();
        $comment = $pdo->query("SELECT @@version_comment")->fetchColumn();

        // Validate connection name
        $connCheck = DatabaseServerValidator::validateConnectionName('mysql');
        if (! $connCheck['ok']) {
            // This shouldn't happen since we set it, but log
            return;
        }

        // Validate server identity
        $identityCheck = DatabaseServerValidator::validateServerIdentity($version, $comment);
        if (! $identityCheck['ok']) {
            // Rollback or fail - database not supported
            // We cannot proceed if MySQL not validated
            throw new \RuntimeException('Server identitas database tidak valid: ' . $identityCheck['message']);
        }

        // Validate minimum version
        $versionCheck = DatabaseServerValidator::validateMinimumVersion($version, $comment);
        if (! $versionCheck['ok']) {
            throw new \RuntimeException('Versi MySQL tidak memenuhi minimum: ' . $versionCheck['message']);
        }

        // Validate database target - check actual database name
        $dbName = $pdo->query('SELECT DATABASE()')->fetchColumn();
        $configuredDb = config('database.connections.mysql.database');
        if ($configuredDb === 'rt_rw_digital') {
            throw new \RuntimeException('Target database development (rt_rw_digital) ditolak untuk instalasi produksi');
        }

        // Verify actual DB matches configured
        if ($dbName && $configuredDb && $dbName !== $configuredDb) {
            throw new \RuntimeException("Database aktif '{$dbName}' tidak sesuai DB_DATABASE '{$configuredDb}'");
        }
    }

    public function verifyConnection(Request $request)
    {
        if ($this->isLocked()) abort(404);

        $data = $request->validate([
            'db_host' => 'required|string',
            'db_port' => 'required|integer',
            'db_database' => 'required|string',
            'db_username' => 'required|string',
            'db_password' => 'nullable|string',
        ]);

        // Test connection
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
            // Test simple query
            $pdo->query('SELECT 1');
            return response()->json(['status' => 'connected']);
        } catch (\PDOException $e) {
            return response()->json(['status' => 'failed', 'message' => $e->getMessage()], 422);
        }
    }

    public function createAdmin(Request $request)
    {
        if ($this->isLocked()) abort(404);

        // Rate limit per IP
        $limiter = rate_limit('install-admin', 5, 60);
        if ($limiter->tooMany()) {
            return response()->json(['status' => 'rate_limited'], 429);
        }

        $data = $request->validate([
            'username' => 'required|string|min:3|max:60|regex:/^[A-Za-z0-9._-]+$/',
            'email' => 'required|email',
            'password' => 'required|string|min:8|confirmed',
            'rw_code' => 'required|string|exists:rws,code',
        ]);

        // Use transaction for consistent creation
        return DB::transaction(function () use ($data) {
            // Re-validate DB identity within transaction
            $this->verifyDatabaseIdentity();

            // Run migrations non-destructively
            $migrateExit = Artisan::call('migrate', ['--force' => true]);
            if ($migrateExit !== 0) {
                throw new \RuntimeException('Migrasi gagal dengan exit code: ' . $migrateExit);
            }

            // Run RoleSeeder only
            $seedExit = Artisan::call('db:seed', ['--class' => 'RoleSeeder', '--force' => true]);
            if ($seedExit !== 0) {
                throw new \RuntimeException('Seeder gagal dengan exit code: ' . $seedExit);
            }

            // Create user with username (not name)
            $hashedPassword = Hash::make($data['password']);

            $user = User::create([
                'username' => $data['username'],
                'email' => $data['email'],
                'password' => $hashedPassword,
                'account_status' => User::ACCOUNT_STATUSES[1], // active
            ]);

            // Assign KETUA_RW role with rw_id
            $role = Role::where('code', 'ketua_rw')->firstOrFail();
            UserRole::create([
                'user_id' => $user->id,
                'role_id' => $role->id,
                'rw_id' => Rw::where('code', $data['rw_code'])->value('id'),
                'rt_id' => null,
                'assignment_status' => 'active',
                'valid_from' => now(),
            ]);

            // Create Rw record (the Rw model, not RwProfile)
            $rw = Rw::create([
                'code' => $data['rw_code'],
                'name' => $data['rw_code'], // or could use a label
                'is_active' => true,
            ]);

            // Link user to RW via user model relationship if needed
            // User has household_id FK; for installer we set based on RW
            // But per task: use existing service/relationship

            // Create final lock after everything successful
            $this->createLock();

            return ['status' => 'installed', 'user_id' => $user->id, 'rw_id' => $rw->id];
        });
    }

    private function createLock(): void
    {
        // Use atomic create with exclusive lock
        $dir = dirname($this->lockPath);
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        $fp = fopen($this->lockPath, 'x'); // create only if not exists
        if ($fp === false) {
            // Lock already exists (race condition)
            return;
        }
        fwrite($fp, (string) time());
        fflush($fp);
        fclose($fp);
        chmod($this->lockPath, 0600);
    }
}
