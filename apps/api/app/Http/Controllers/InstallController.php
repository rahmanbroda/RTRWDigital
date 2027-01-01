<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\RwProfile;
use App\Models\User;
use App\Models\UserRole;
use App\Support\Environment\DatabaseServerValidator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class InstallController extends Controller
{
    private string $lockPath;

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
        $checks[] = ['name' => 'php', 'ok' => version_compare(PHP_VERSION, '8.3.0', '>='), 'message' => PHP_VERSION];
        foreach (['pdo_mysql','mbstring','xml','curl','zip','gd','fileinfo','openssl','bcmath','intl'] as $ext) {
            $checks[] = ['name' => $ext, 'ok' => extension_loaded($ext), 'message' => extension_loaded($ext) ? 'loaded' : 'missing'];
        }
        $checks[] = ['name' => 'storage_writable', 'ok' => is_writable(storage_path()), 'message' => storage_path()];
        $checks[] = ['name' => 'cache_writable', 'ok' => is_writable(base_path('bootstrap/cache')), 'message' => base_path('bootstrap/cache')];
        $checks[] = ['name' => 'upload_max_filesize', 'ok' => $this->iniBytes('upload_max_filesize') >= 10 * 1024 * 1024, 'message' => ini_get('upload_max_filesize')];
        $checks[] = ['name' => 'post_max_size', 'ok' => $this->iniBytes('post_max_size') >= 10 * 1024 * 1024, 'message' => ini_get('post_max_size')];
        $checks[] = ['name' => 'memory_limit', 'ok' => $this->iniBytes('memory_limit') >= 256 * 1024 * 1024, 'message' => ini_get('memory_limit')];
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

        // write .env atomically
        $envPath = base_path('.env');
        $lines = [
            'APP_NAME="RT RW Digital"',
            'APP_ENV=production',
            'APP_DEBUG=false',
            'APP_URL=http://localhost',
            'APP_KEY=',
            'DB_CONNECTION=mysql',
            'DB_HOST=' . $data['db_host'],
            'DB_PORT=' . $data['db_port'],
            'DB_DATABASE=' . $data['db_database'],
            'DB_USERNAME=' . $data['db_username'],
            'DB_PASSWORD=' . ($data['db_password'] ?? ''),
        ];
        if (! empty($data['smtp_host'])) {
            $lines[] = 'MAIL_MAILER=smtp';
            $lines[] = 'MAIL_HOST=' . $data['smtp_host'];
            $lines[] = 'MAIL_PORT=' . ($data['smtp_port'] ?? 587);
            $lines[] = 'MAIL_USERNAME=' . ($data['smtp_username'] ?? '');
            $lines[] = 'MAIL_PASSWORD=' . ($data['smtp_password'] ?? '');
            $lines[] = 'MAIL_ENCRYPTION=' . ($data['smtp_encryption'] ?? 'tls');
        }
        $identityKey = bin2hex(random_bytes(32));
        $hmacKey = bin2hex(random_bytes(32));
        $lines[] = 'IDENTITY_ENCRYPTION_KEY=' . $identityKey;
        $lines[] = 'IDENTITY_HMAC_KEY=' . $hmacKey;

        $tmp = $envPath . '.tmp';
        file_put_contents($tmp, implode("\n", $lines) . "\n");
        chmod($tmp, 0600);
        rename($tmp, $envPath);

        // generate APP_KEY
        Artisan::call('key:generate', ['--force' => true]);

        return response()->json(['status' => 'configured']);
    }

    public function createAdmin(Request $request)
    {
        if ($this->isLocked()) abort(404);
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email',
            'password' => 'required|string|min:8|confirmed',
            'rw_name' => 'required|string',
        ]);

        // DB safety: reject dev db
        $dbName = config('database.connections.mysql.database');
        if ($dbName === 'rt_rw_digital') {
            abort(403, 'Development database not allowed');
        }

        // validate server identity
        $pdo = DB::connection()->getPdo();
        $version = $pdo->query('SELECT VERSION()')->fetchColumn();
        $comment = $pdo->query("SELECT @@version_comment")->fetchColumn();
        $r = DatabaseServerValidator::validateServerIdentity($version, $comment);
        if (! $r['ok']) abort(422, $r['message']);
        $r = DatabaseServerValidator::validateMinimumVersion($version, $comment);
        if (! $r['ok']) abort(422, $r['message']);

        // run migrations non-destructively
        Artisan::call('migrate', ['--force' => true]);

        // run RoleSeeder
        Artisan::call('db:seed', ['--class' => 'RoleSeeder', '--force' => true]);

        // create admin user
        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
        ]);
        $role = Role::where('code', Role::CODE_KETUA_RW)->first();
        UserRole::create([
            'user_id' => $user->id,
            'role_id' => $role->id,
        ]);

        RwProfile::create([
            'name' => $data['rw_name'],
        ]);

        // lock
        $this->createLock();

        return response()->json(['status' => 'installed']);
    }

    private function createLock(): void
    {
        $tmp = $this->lockPath . '.tmp';
        file_put_contents($tmp, (string) time());
        chmod($tmp, 0600);
        rename($tmp, $this->lockPath);
    }
}
