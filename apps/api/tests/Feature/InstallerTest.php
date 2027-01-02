<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Rw;
use App\Models\User;
use App\Models\UserRole;
use App\Services\AuthService;
use App\Support\Installer\DatabaseConnectionFailed;
use App\Support\Installer\DatabaseInspector;
use App\Support\Installer\InstallerLock;
use Database\Seeders\RoleSeeder;
use Dotenv\Dotenv;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\Support\Phase1CFixtures;
use Tests\Support\TestDatabaseSafetyGuard;
use Tests\TestCase;

class InstallerTest extends TestCase
{
    use Phase1CFixtures;
    use RefreshDatabase;

    private string $tempDir;

    /** @var object|null */
    private $fakeInspector = null;

    private ?string $lastSessionId = null;

    private ?Connection $lifecycleTransaction = null;

    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $response = parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
        $cookieName = (string) config('session.cookie');

        foreach ($response->baseResponse->headers->getCookies() as $cookie) {
            if ($cookie->getName() === $cookieName) {
                $this->withUnencryptedCookie($cookieName, $cookie->getValue());

                if (! InstallerLock::fromConfig()->isFinal()) {
                    $decrypted = $response->getCookie($cookieName);
                    $this->lastSessionId = $decrypted?->getValue();
                }
            }
        }

        return $response;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'rtrw-installer-'.bin2hex(random_bytes(8));
        mkdir($this->tempDir, 0700, true);

        $this->configureTemporaryInstallerStorage();
        Cache::store('installer')->flush();
        $this->withCredentials();
    }

    protected function tearDown(): void
    {
        if ($this->lifecycleTransaction !== null && $this->lifecycleTransaction->transactionLevel() > 0) {
            $this->lifecycleTransaction->rollBack();
        }

        Cache::store('installer')->flush();
        $this->removeDirectory($this->tempDir);

        parent::tearDown();
    }

    // ---------------------------------------------------------------------
    // Bootstrap & compatibility
    // ---------------------------------------------------------------------

    public function test_install_page_renders_without_application_key(): void
    {
        config(['app.key' => '']);

        $response = $this->get('/install');

        $response->assertOk();
        $response->assertSee('RT RW Digital — Installer');
        $this->assertStringStartsWith('base64:', (string) config('app.key'));
        $this->assertFileExists($this->tempDir.DIRECTORY_SEPARATOR.'installer.key');
    }

    public function test_install_page_works_without_sessions_table(): void
    {
        config([
            'session.driver' => 'database',
            'session.connection' => 'mysql',
            'session.table' => 'sessions_table_that_does_not_exist',
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
        ]);

        $response = $this->get('/install');

        $response->assertOk();
        $this->assertSame('database', config('session.driver'), 'Installer session override must be request-scoped.');
        $this->assertDirectoryExists($this->tempDir.DIRECTORY_SEPARATOR.'sessions');
        $this->assertNotEmpty($this->extractNonce($response->getContent()));
    }

    public function test_install_routes_use_persistent_file_cache_without_database_cache_table(): void
    {
        config([
            'cache.default' => 'database',
            'cache.stores.database.table' => 'installer_cache_table_that_does_not_exist',
            'session.driver' => 'database',
            'session.table' => 'installer_sessions_table_that_does_not_exist',
        ]);

        $response = $this->get('/install');

        $response->assertOk();
        $this->assertSame('database', config('cache.default'));
        $this->assertSame('installer', config('cache.limiter'));
        $this->assertDirectoryExists((string) config('cache.stores.installer.path'));
        $this->assertDirectoryExists((string) config('cache.stores.installer.lock_path'));
        $this->assertNotEmpty($this->extractNonce((string) $response->getContent()));
    }

    public function test_configure_works_when_database_cache_table_is_unavailable(): void
    {
        $this->enableTestDatabaseTarget();
        $this->bindFakeInspector();
        config([
            'cache.default' => 'database',
            'cache.stores.database.table' => 'installer_cache_table_that_does_not_exist',
        ]);

        $response = $this->postJson('/install/configure', array_merge($this->dbParams(), [
            'nonce' => $this->freshNonce(),
        ]));

        $response->assertOk();
        $response->assertJsonPath('status', 'configured');
        $this->assertSame('database', config('cache.default'));
        $this->assertFileExists($this->tempDir.DIRECTORY_SEPARATOR.'.env');
    }

    public function test_compatibility_endpoint_reports_required_checks(): void
    {
        $response = $this->get('/install/compat');

        $response->assertOk();
        $response->assertJsonStructure(['checks']);

        $checks = collect($response->json('checks'))->keyBy('name');

        $this->assertTrue((bool) $checks['php']['ok']);

        foreach (['pdo_mysql', 'mbstring', 'xml', 'curl', 'zip', 'gd', 'fileinfo', 'openssl', 'bcmath', 'intl'] as $extension) {
            $this->assertTrue($checks->has($extension), "Extension check missing: {$extension}");
            $this->assertTrue((bool) $checks[$extension]['ok'], "Extension should be loaded: {$extension}");
        }

        foreach (['storage_writable', 'bootstrap_cache_writable', 'upload_max_filesize', 'post_max_size', 'memory_limit'] as $name) {
            $this->assertTrue($checks->has($name), "Compatibility check missing: {$name}");
        }

        $this->assertFalse($checks->has('node'), 'Installer must not check Node.js');
    }

    public function test_install_page_exposes_csrf_token_and_single_nonce(): void
    {
        $response = $this->get('/install');

        $response->assertOk();
        $response->assertSee('csrf-token');
        $response->assertSee('X-CSRF-TOKEN');

        $nonce = $this->extractNonce($response->getContent());

        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $nonce);
        $this->assertStringNotContainsString('Content-Type\",', $response->getContent());
        $response->assertSee('application/json', false);
    }

    // ---------------------------------------------------------------------
    // Database validation
    // ---------------------------------------------------------------------

    public function test_verify_connection_rejects_development_database_without_connecting(): void
    {
        $this->bindFakeInspector();

        $nonce = $this->freshNonce();

        $response = $this->postJson('/install/verify-connection', array_merge($this->dbParams(), [
            'db_database' => 'rt_rw_digital',
            'nonce' => $nonce,
        ]));

        $response->assertStatus(422);
        $response->assertJsonPath('status', 'rejected');
        $this->assertSame(0, $this->fakeInspector->calls, 'Development database must be rejected before connecting');
        $this->assertStringContainsString('rt_rw_digital', (string) $response->json('message'));
    }

    public function test_verify_connection_rejects_test_database_by_default(): void
    {
        $this->bindFakeInspector();

        $nonce = $this->freshNonce();

        $response = $this->postJson('/install/verify-connection', array_merge($this->dbParams(), [
            'db_database' => 'rt_rw_digital_test',
            'nonce' => $nonce,
        ]));

        $response->assertStatus(422);
        $response->assertJsonPath('status', 'rejected');
        $this->assertSame(0, $this->fakeInspector->calls, 'Test database must be rejected before connecting in production mode');
    }

    public function test_verify_connection_rejects_mariadb(): void
    {
        $this->enableTestDatabaseTarget();
        $this->bindFakeInspector([
            'driver' => 'mysql',
            'version' => '10.11.6-MariaDB',
            'version_comment' => 'mariadb.org binary distribution',
            'database' => 'rt_rw_digital_test',
        ]);

        $response = $this->postJson('/install/verify-connection', array_merge($this->dbParams(), [
            'nonce' => $this->freshNonce(),
        ]));

        $response->assertStatus(422);
        $response->assertJsonPath('status', 'rejected');
        $this->assertStringContainsString('MariaDB', (string) $response->json('message'));
    }

    public function test_verify_connection_rejects_percona(): void
    {
        $this->enableTestDatabaseTarget();
        $this->bindFakeInspector([
            'driver' => 'mysql',
            'version' => '8.0.36-28',
            'version_comment' => 'Percona Server (GPL), Release 28, Revision 3e0a40a',
            'database' => 'rt_rw_digital_test',
        ]);

        $response = $this->postJson('/install/verify-connection', array_merge($this->dbParams(), [
            'nonce' => $this->freshNonce(),
        ]));

        $response->assertStatus(422);
        $this->assertStringContainsString('Percona', (string) $response->json('message'));
    }

    public function test_verify_connection_rejects_unofficial_mysql_product(): void
    {
        $this->enableTestDatabaseTarget();
        $this->bindFakeInspector([
            'driver' => 'mysql',
            'version' => '8.4.0',
            'version_comment' => 'Some Product Using MySQL Protocol',
            'database' => 'rt_rw_digital_test',
        ]);

        $response = $this->postJson('/install/verify-connection', array_merge($this->dbParams(), [
            'nonce' => $this->freshNonce(),
        ]));

        $response->assertStatus(422);
        $this->assertStringContainsString('MySQL resmi', (string) $response->json('message'));
    }

    public function test_verify_connection_rejects_mysql_below_minimum_version(): void
    {
        $this->enableTestDatabaseTarget();
        $this->bindFakeInspector([
            'driver' => 'mysql',
            'version' => '8.0.15',
            'version_comment' => 'MySQL Community Server - GPL',
            'database' => 'rt_rw_digital_test',
        ]);

        $response = $this->postJson('/install/verify-connection', array_merge($this->dbParams(), [
            'nonce' => $this->freshNonce(),
        ]));

        $response->assertStatus(422);
        $this->assertStringContainsString('8.0.16', (string) $response->json('message'));
    }

    public function test_verify_connection_rejects_database_that_differs_from_target(): void
    {
        $this->enableTestDatabaseTarget();
        $this->bindFakeInspector([
            'driver' => 'mysql',
            'version' => '8.0.16',
            'version_comment' => 'MySQL Community Server - GPL',
            'database' => 'different_database',
        ]);

        $response = $this->postJson('/install/verify-connection', array_merge($this->dbParams(), [
            'db_database' => 'rt_rw_digital_test',
            'nonce' => $this->freshNonce(),
        ]));

        $response->assertStatus(422);
        $this->assertStringContainsString('tidak sama', (string) $response->json('message'));
    }

    public function test_verify_connection_accepts_official_mysql_minimum_version(): void
    {
        $this->enableTestDatabaseTarget();
        $this->bindFakeInspector([
            'driver' => 'mysql',
            'version' => '8.0.16',
            'version_comment' => 'MySQL Community Server - GPL',
            'database' => 'rt_rw_digital_test',
        ]);

        $nonce = $this->freshNonce();

        $response = $this->postJson('/install/verify-connection', array_merge($this->dbParams(), [
            'nonce' => $nonce,
        ]));

        $response->assertOk();
        $response->assertJsonPath('status', 'connected');

        $newNonce = (string) $response->json('nonce');
        $this->assertNotSame('', $newNonce);
        $this->assertNotSame($nonce, $newNonce);
    }

    public function test_verify_connection_failure_returns_safe_error_without_credentials(): void
    {
        $this->enableTestDatabaseTarget();
        $password = 'SuperSecret!Passw0rd';

        $response = $this->postJson('/install/verify-connection', [
            'db_host' => (string) config('database.connections.mysql.host'),
            'db_port' => (int) config('database.connections.mysql.port'),
            'db_database' => 'nonexistent_installer_database_xyz',
            'db_username' => 'nonexistent_installer_user_xyz',
            'db_password' => $password,
            'nonce' => $this->freshNonce(),
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('status', 'rejected');
        $this->assertStringNotContainsString($password, (string) $response->getContent());
        $this->assertStringNotContainsString('SQLSTATE', (string) $response->getContent());
    }

    // ---------------------------------------------------------------------
    // .env writer & configure
    // ---------------------------------------------------------------------

    public function test_configure_rejects_crlf_injection_and_does_not_write_env(): void
    {
        $this->bindFakeInspector();

        $response = $this->postJson('/install/configure', array_merge($this->dbParams(), [
            'db_host' => "127.0.0.1\nINJECTED_VAR=1",
            'nonce' => $this->freshNonce(),
        ]));

        $response->assertStatus(422);
        $this->assertFileDoesNotExist($this->tempDir.DIRECTORY_SEPARATOR.'.env');

        $response = $this->postJson('/install/configure', array_merge($this->dbParams(), [
            'db_password' => "pass\r\nINJECTED_VAR=1",
            'nonce' => $this->freshNonce(),
        ]));

        $response->assertStatus(422);
        $this->assertFileDoesNotExist($this->tempDir.DIRECTORY_SEPARATOR.'.env');
    }

    public function test_configure_rejects_invalid_application_url(): void
    {
        $this->bindFakeInspector();

        $response = $this->postJson('/install/configure', array_merge($this->dbParams(), [
            'app_url' => 'javascript:alert(1)',
            'nonce' => $this->freshNonce(),
        ]));

        $response->assertStatus(422);
        $this->assertFileDoesNotExist($this->tempDir.DIRECTORY_SEPARATOR.'.env');
    }

    public function test_configure_rejects_test_database_by_default(): void
    {
        $this->bindFakeInspector();

        $response = $this->postJson('/install/configure', array_merge($this->dbParams(), [
            'db_database' => 'rt_rw_digital_test',
            'nonce' => $this->freshNonce(),
        ]));

        $response->assertStatus(422);
        $response->assertJsonPath('status', 'rejected');
        $this->assertSame(0, $this->fakeInspector->calls);
        $this->assertFileDoesNotExist($this->tempDir.DIRECTORY_SEPARATOR.'.env');
    }

    public function test_configure_rejects_unreachable_database_without_writing_env(): void
    {
        $this->enableTestDatabaseTarget();
        $password = 'AnotherSecret!123';

        $response = $this->postJson('/install/configure', [
            'db_host' => (string) config('database.connections.mysql.host'),
            'db_port' => (int) config('database.connections.mysql.port'),
            'db_database' => 'nonexistent_installer_database_abc',
            'db_username' => 'nonexistent_installer_user_abc',
            'db_password' => $password,
            'app_url' => 'https://rw.example.test',
            'nonce' => $this->freshNonce(),
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('status', 'rejected');
        $this->assertStringNotContainsString($password, (string) $response->getContent());
        $this->assertFileDoesNotExist($this->tempDir.DIRECTORY_SEPARATOR.'.env');
    }

    public function test_configure_writes_secure_env_merges_existing_and_hides_secrets(): void
    {
        $this->enableTestDatabaseTarget();

        $envPath = $this->tempDir.DIRECTORY_SEPARATOR.'.env';
        file_put_contents($envPath, "CUSTOM_KEEP=1\n# komentar lama\nAPP_NAME=\"Lama\"\n");

        $smtpPassword = 'sm!p # "quote" $VAR \\slash';
        $appUrl = 'https://rw.example.test';

        $response = $this->postJson('/install/configure', array_merge($this->dbParams(), [
            'app_url' => $appUrl,
            'smtp_host' => 'smtp.example.test',
            'smtp_port' => 587,
            'smtp_username' => 'mailer@example.test',
            'smtp_password' => $smtpPassword,
            'smtp_encryption' => 'tls',
            'nonce' => $this->freshNonce(),
        ]));

        $response->assertOk();
        $response->assertJsonPath('status', 'configured');

        $content = (string) file_get_contents($envPath);
        $parsed = Dotenv::parse($content);

        $this->assertSame('mysql', $parsed['DB_CONNECTION']);
        $this->assertSame($this->dbParams()['db_database'], $parsed['DB_DATABASE']);
        $this->assertSame($appUrl, $parsed['APP_URL']);
        $this->assertSame($appUrl, $parsed['FRONTEND_URL']);
        $this->assertStringContainsString('rw.example.test', $parsed['SANCTUM_STATEFUL_DOMAINS']);
        $this->assertSame('database', $parsed['SESSION_DRIVER']);
        $this->assertSame('true', $parsed['SESSION_SECURE_COOKIE']);
        $this->assertSame($smtpPassword, $parsed['MAIL_PASSWORD']);
        $this->assertSame('1', $parsed['CUSTOM_KEEP']);
        $this->assertStringContainsString('# komentar lama', $content);

        $appKey = $parsed['APP_KEY'];
        $identityKey = $parsed['IDENTITY_ENCRYPTION_KEY'];
        $hmacKey = $parsed['IDENTITY_HMAC_KEY'];

        $this->assertStringStartsWith('base64:', $appKey);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $identityKey);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $hmacKey);
        $this->assertNotSame($identityKey, $hmacKey);
        $this->assertNotSame(base64_encode(base64_decode(substr($appKey, 7), true) ?: ''), base64_encode((string) hex2bin($identityKey)));

        if (DIRECTORY_SEPARATOR === '/') {
            $this->assertSame('0600', substr(sprintf('%o', fileperms($envPath)), -4));
        }

        $body = (string) $response->getContent();
        $this->assertStringNotContainsString($smtpPassword, $body);
        $this->assertStringNotContainsString($appKey, $body);
        $this->assertStringNotContainsString($identityKey, $body);
        $this->assertStringNotContainsString($hmacKey, $body);

        if ($this->dbParams()['db_password'] !== '') {
            $this->assertStringNotContainsString($this->dbParams()['db_password'], $body);
        }
    }

    // ---------------------------------------------------------------------
    // Nonce & CSRF & rate limit
    // ---------------------------------------------------------------------
    public function test_admin_requires_configuration_stage_before_any_migration_or_seeding(): void
    {
        $this->clearPriorInstallerLifecycleFixture();
        $nonce = $this->freshNonce();

        Artisan::shouldReceive('call')->never();

        $this->postJson('/install/admin', $this->adminPayload($nonce))
            ->assertStatus(422)
            ->assertJsonPath('status', 'rejected');

        $this->assertDatabaseCount('roles', 0);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('rws', 0);
    }

    public function test_admin_rejects_runtime_database_changes_before_migrations(): void
    {
        $this->enableTestDatabaseTarget();
        $this->bindFakeInspector();
        $configure = $this->postJson('/install/configure', array_merge($this->dbParams(), [
            'nonce' => $this->freshNonce(),
        ]));

        $configure->assertOk();
        $nonce = (string) $configure->json('nonce');
        $originalPassword = config('database.connections.mysql.password');

        Artisan::shouldReceive('call')->never();

        config(['database.connections.mysql.password' => 'different-runtime-secret']);
        $this->postJson('/install/admin', $this->adminPayload($nonce))
            ->assertStatus(422)
            ->assertJsonPath('status', 'rejected');

        config([
            'database.connections.mysql.password' => $originalPassword,
            'database.default' => 'sqlite',
        ]);
        $this->postJson('/install/admin', $this->adminPayload($nonce))
            ->assertStatus(422)
            ->assertJsonPath('status', 'rejected');

        config(['database.default' => 'mysql']);

        $this->assertSame(1, $this->fakeInspector->calls);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('rws', 0);
    }

    public function test_nonce_is_required_single_use_and_expires(): void
    {
        $this->enableTestDatabaseTarget();
        $this->bindFakeInspector([
            'driver' => 'mysql',
            'version' => '8.0.30',
            'version_comment' => 'MySQL Community Server - GPL',
            'database' => 'rt_rw_digital_test',
        ]);

        $this->postJson('/install/verify-connection', $this->dbParams())->assertStatus(403);
        $this->postJson('/install/verify-connection', array_merge($this->dbParams(), ['nonce' => 'wrong']))->assertStatus(403);

        $nonce = $this->freshNonce();

        $this->postJson('/install/verify-connection', array_merge($this->dbParams(), ['nonce' => $nonce]))
            ->assertOk()
            ->assertJsonPath('status', 'connected');

        // Nonce yang sama tidak boleh dipakai lagi.
        $this->postJson('/install/verify-connection', array_merge($this->dbParams(), ['nonce' => $nonce]))
            ->assertStatus(403);

        // Nonce kedaluwarsa ditolak.
        $expiredNonce = $this->freshNonce();
        $session = $this->app['session']->driver('file');
        $session->setId((string) $this->lastSessionId);
        $session->start();
        $session->put('install_nonce', [
            'value' => $expiredNonce,
            'expires_at' => time() - 10,
        ]);
        $session->save();

        $this->postJson('/install/verify-connection', array_merge($this->dbParams(), ['nonce' => $expiredNonce]))
            ->assertStatus(403);
    }

    public function test_installer_routes_require_csrf_web_middleware(): void
    {
        $routes = Route::getRoutes();

        $expected = [
            'install.show' => 'GET',
            'install.compat' => 'GET',
            'install.configure' => 'POST',
            'install.verify-connection' => 'POST',
            'install.admin' => 'POST',
        ];

        foreach ($expected as $name => $method) {
            $route = $routes->getByName($name);

            $this->assertNotNull($route, "Route {$name} must be registered");
            $this->assertContains($method, $route->methods());
            $this->assertContains('web', $route->gatherMiddleware());
            $this->assertContains('throttle:install', $route->gatherMiddleware());
        }
    }

    public function test_rate_limit_protects_installer_routes(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->get('/install')->assertOk();
        }

        $this->get('/install')->assertStatus(429);
    }

    public function test_final_lock_blocks_all_installer_routes(): void
    {
        $lock = InstallerLock::fromConfig();
        $this->assertTrue($lock->createFinalLock());

        $this->get('/install')->assertStatus(404);
        $this->get('/install/compat')->assertStatus(404);
        $this->postJson('/install/configure', [])->assertStatus(404);
        $this->postJson('/install/verify-connection', [])->assertStatus(404);
        $this->postJson('/install/admin', [])->assertStatus(404);
    }

    public function test_process_lock_rejects_concurrent_installation(): void
    {
        $this->enableTestDatabaseTarget();
        $this->configureForTestDatabase();

        $lock = InstallerLock::fromConfig();
        $this->assertTrue($lock->acquireProcessLock());

        $nonce = $this->freshNonce();

        $response = $this->postJson('/install/admin', $this->adminPayload($nonce));

        $response->assertStatus(409);
        $response->assertJsonPath('status', 'terkunci');
        $this->assertSame(0, Rw::query()->count());
        $this->assertSame(0, User::query()->count());
    }

    public function test_stale_process_lock_allows_recovery(): void
    {
        $this->enableTestDatabaseTarget();
        $this->configureForTestDatabase();

        $lock = InstallerLock::fromConfig();
        $this->assertTrue($lock->acquireProcessLock());

        // Simulasikan proses sebelumnya mati lebih dari TTL.
        $payload = json_decode((string) file_get_contents($lock->activePath()), true);
        $payload['pid'] = $this->deadProcessId();
        file_put_contents($lock->activePath(), json_encode($payload));
        touch($lock->activePath(), time() - 2000);

        $nonce = $this->freshNonce();

        $response = $this->postJson('/install/admin', $this->adminPayload($nonce));

        $response->assertOk();
        $response->assertJsonPath('status', 'installed');
        $this->assertFileExists($lock->finalPath());
        $this->assertFileDoesNotExist($lock->activePath());
    }

    public function test_unavailable_lock_directory_fails_before_database_mutations(): void
    {
        $this->enableTestDatabaseTarget();
        $this->configureForTestDatabase();
        $blocker = $this->tempDir.DIRECTORY_SEPARATOR.'lock-directory-is-a-file';
        file_put_contents($blocker, 'not a directory');
        config(['installer.lock_dir' => $blocker]);

        Artisan::shouldReceive('call')->never();

        $response = $this->postJson('/install/admin', $this->adminPayload($this->freshNonce()));

        $response->assertStatus(500);
        $response->assertJsonPath('status', 'error');
        $response->assertJsonPath('message', 'Direktori lock installer tidak dapat digunakan.');
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('rws', 0);
    }

    public function test_interrupted_precommit_installation_retries_without_duplicates(): void
    {
        $this->enableTestDatabaseTarget();
        $this->configureForTestDatabase();
        $interrupted = InstallerLock::fromConfig();
        $this->assertTrue($interrupted->acquireProcessLock());
        $this->assertTrue($interrupted->createPendingLock('ketua.rw', 'RW01'));
        $interrupted->releaseProcessLock();

        $retry = $this->postJson('/install/admin', $this->adminPayload($this->freshNonce()));

        $retry->assertOk();
        $retry->assertJsonPath('status', 'installed');
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('rws', 1);
        $this->assertFileDoesNotExist($interrupted->pendingPath());
        $this->assertFileExists($interrupted->finalPath());
    }

    public function test_final_lock_failure_retains_verified_data_and_retry_recovers_without_duplicates(): void
    {
        $this->enableTestDatabaseTarget();
        $this->configureForTestDatabase();
        $lock = InstallerLock::fromConfig();
        mkdir($lock->finalPath());

        $failed = $this->postJson('/install/admin', $this->adminPayload($this->freshNonce()));

        $failed->assertStatus(500);
        $failed->assertJsonPath('status', 'recovery_required');
        $failed->assertJsonPath(
            'message',
            'RW dan administrator sudah di-commit serta diverifikasi, tetapi lock final tidak dapat dibuat. Perbaiki izin/disk lalu ulangi; data yang ada akan diverifikasi tanpa duplikasi.',
        );
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('rws', 1);
        $this->assertFileDoesNotExist($lock->activePath());
        $this->assertFileExists($lock->pendingPath());
        $this->assertFalse($lock->isFinal());

        rmdir($lock->finalPath());

        $retry = $this->postJson('/install/admin', $this->adminPayload($this->freshNonce()));

        $retry->assertOk();
        $retry->assertJsonPath('status', 'installed');
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('rws', 1);
        $this->assertFileExists($lock->finalPath());
    }

    public function test_failed_installation_releases_process_lock_and_does_not_duplicate_admin(): void
    {
        $this->enableTestDatabaseTarget();
        $this->configureForTestDatabase();

        $this->seedMvpRoles();
        $rw = $this->makeRw('RW99', ['name' => 'RW 99']);
        $existing = User::create([
            'username' => 'admin.lama',
            'email' => 'admin.lama@example.test',
            'password' => bcrypt('ExistingPass!123'),
            'account_status' => User::STATUS_ACTIVE,
        ]);
        $role = Role::query()->where('code', Role::CODE_KETUA_RW)->firstOrFail();
        UserRole::create([
            'user_id' => $existing->getKey(),
            'role_id' => $role->getKey(),
            'rw_id' => $rw->getKey(),
            'rt_id' => null,
            'assignment_status' => UserRole::STATUS_ACTIVE,
            'valid_from' => now()->toDateString(),
        ]);

        $nonce = $this->freshNonce();

        $response = $this->postJson('/install/admin', $this->adminPayload($nonce, [
            'username' => 'admin.baru',
            'rw_code' => 'RW100',
        ]));

        $response->assertStatus(409);
        $response->assertJsonPath('status', 'already_installed');
        $this->assertSame(1, User::query()->count());
        $this->assertSame(1, Rw::query()->count());

        $lock = InstallerLock::fromConfig();
        $this->assertFileDoesNotExist($lock->activePath());
        $this->assertFileDoesNotExist($lock->finalPath());
    }

    // ---------------------------------------------------------------------
    // Full fresh install end-to-end
    // ---------------------------------------------------------------------

    public function test_bootstrap_key_session_nonce_and_csrf_survive_application_reboot_until_final_lock(): void
    {
        $this->enableTestDatabaseTarget();
        $this->bindFakeInspector();
        config([
            'app.key' => '',
            'session.driver' => 'database',
            'session.connection' => 'mysql',
        ]);
        $this->enforceCsrfDuringTests();

        $initial = $this->get('/install');
        $initial->assertOk();
        $csrfToken = $this->extractCsrfToken((string) $initial->getContent());
        $nonce = $this->extractNonce((string) $initial->getContent());
        $initialSessionCookie = $this->sessionCookieValue($initial);
        $bootstrapKey = (string) config('app.key');
        $this->assertStringStartsWith('base64:', $bootstrapKey);

        $this->withUnencryptedCookie((string) config('session.cookie'), $initialSessionCookie);
        $configured = $this->withCredentials()->postJson('/install/configure', array_merge($this->dbParams(), [
            '_token' => $csrfToken,
            'nonce' => $nonce,
        ]));
        $configured->assertOk();
        $configured->assertJsonPath('status', 'configured');
        $this->assertSame(base64_decode(substr($bootstrapKey, 7), true), $this->app['encrypter']->getKey());

        $configuredCookie = $this->sessionCookieValue($configured);
        $permanentKey = Dotenv::parse((string) file_get_contents($this->tempDir.DIRECTORY_SEPARATOR.'.env'))['APP_KEY'];
        $this->refreshInstallerApplication($permanentKey, true);
        $this->bindFakeInspector();
        $this->withUnencryptedCookie((string) config('session.cookie'), $configuredCookie);

        $csrfRejected = $this->withCredentials()->postJson('/install/admin', [
            '_token' => 'incorrect-token',
            'nonce' => (string) $configured->json('nonce'),
        ]);
        $csrfRejected->assertStatus(419);

        $this->refreshInstallerApplication($permanentKey, true, true);
        $this->bindFakeInspector();

        $installed = $this->withCredentials()->postJson('/install/admin', array_merge(
            $this->adminPayload((string) $configured->json('nonce')),
            ['_token' => $csrfToken],
        ));
        $installed->assertOk();
        $installed->assertJsonPath('status', 'installed');
        $this->assertFileExists(InstallerLock::fromConfig()->finalPath());
        $this->assertFileDoesNotExist($this->tempDir.DIRECTORY_SEPARATOR.'installer.key');
        $this->assertSame($permanentKey, config('app.key'));
        $this->assertSame(base64_decode(substr($permanentKey, 7), true), $this->app['encrypter']->getKey());
    }

    public function test_configure_with_stale_config_cache_then_rebooted_admin_installs_and_final_locks(): void
    {
        $this->enableTestDatabaseTarget();
        $this->bindFakeInspector();
        $this->enforceCsrfDuringTests();

        // Konfigurasi cache lama (bootstrap/cache/config.php saat produksi)
        // yang berisi nilai pra-instalasi. Cache seperti ini dimuat Laravel
        // menggantikan config/*.php + .env pada bootstrap berikutnya.
        $cachePath = $this->tempDir.DIRECTORY_SEPARATOR.'config-cache.php';
        file_put_contents(
            $cachePath,
            "<?php return ['app' => ['key' => ''], 'database' => ['default' => 'mysql', 'connections' => ['mysql' => ['database' => 'rt_rw_digital_test', 'password' => 'stale-cached-password']]]];\n",
        );
        $this->assertFileExists($cachePath);

        config([
            'app.key' => '',
            'session.driver' => 'database',
            'session.connection' => 'mysql',
        ]);

        $initial = $this->get('/install');
        $initial->assertOk();
        $csrfToken = $this->extractCsrfToken((string) $initial->getContent());
        $nonce = $this->extractNonce((string) $initial->getContent());
        $initialSessionCookie = $this->sessionCookieValue($initial);

        $this->withUnencryptedCookie((string) config('session.cookie'), $initialSessionCookie);
        $configured = $this->withCredentials()->postJson('/install/configure', array_merge($this->dbParams(), [
            '_token' => $csrfToken,
            'nonce' => $nonce,
        ]));

        $configured->assertOk();
        $configured->assertJsonPath('status', 'configured');

        // Cache konfigurasi lama harus sudah dibuang oleh tahap configure,
        // jauh sebelum migrasi/seeder dijalankan pada tahap admin.
        $this->assertFileDoesNotExist(
            $cachePath,
            'Configure must drop the stale cached configuration so the next bootstrap reads the new .env.',
        );

        $envValues = Dotenv::parse((string) file_get_contents($this->tempDir.DIRECTORY_SEPARATOR.'.env'));
        $this->assertSame('rt_rw_digital_test', $envValues['DB_DATABASE'] ?? null);
        $this->assertNotEmpty($envValues['APP_KEY'] ?? null);
        $permanentKey = (string) $envValues['APP_KEY'];
        $configuredCookie = $this->sessionCookieValue($configured);

        // Lintas bootstrap: aplikasi dibuat ulang. Karena cache lama sudah
        // dibuang, bootstrap baru membaca konfigurasi dari .env yang baru
        // ditulis (di sini diterapkan eksplisit dari nilai .env tersebut,
        // sebagaimana proses PHP baru memuatnya dari file).
        $this->refreshInstallerApplication($permanentKey, true, true);
        $this->bindFakeInspector();

        config([
            'database.default' => $envValues['DB_CONNECTION'] ?? 'mysql',
            'database.connections.mysql.driver' => 'mysql',
            'database.connections.mysql.url' => null,
            'database.connections.mysql.host' => $envValues['DB_HOST'] ?? null,
            'database.connections.mysql.port' => $envValues['DB_PORT'] ?? null,
            'database.connections.mysql.database' => $envValues['DB_DATABASE'] ?? null,
            'database.connections.mysql.username' => $envValues['DB_USERNAME'] ?? null,
            'database.connections.mysql.password' => $envValues['DB_PASSWORD'] ?? null,
            'database.connections.mysql.unix_socket' => '',
        ]);

        $this->withUnencryptedCookie((string) config('session.cookie'), $configuredCookie);

        $installed = $this->withCredentials()->postJson('/install/admin', array_merge(
            $this->adminPayload((string) $configured->json('nonce')),
            ['_token' => $csrfToken],
        ));

        $installed->assertOk();
        $installed->assertJsonPath('status', 'installed');
        $installed->assertJsonPath('username', 'ketua.rw');
        $installed->assertJsonPath('rw_code', 'RW01');

        $lock = InstallerLock::fromConfig();
        $this->assertFileExists($lock->finalPath());
        $this->assertFileDoesNotExist($lock->activePath());
        $this->assertFileDoesNotExist($cachePath);
        $this->assertFileDoesNotExist($this->tempDir.DIRECTORY_SEPARATOR.'installer.key');
    }

    public function test_installer_rate_limit_survives_application_reboots(): void
    {
        for ($request = 0; $request < 11; $request++) {
            if ($request > 0) {
                $this->refreshInstallerApplication((string) config('app.key'));
            }

            $response = $this->get('/install');

            $response->assertStatus($request < 10 ? 200 : 429);
        }
    }

    public function test_full_fresh_install_creates_rw_admin_and_role_with_working_login(): void
    {
        $this->enableTestDatabaseTarget();

        $configNonce = $this->freshNonce();

        $configure = $this->postJson('/install/configure', array_merge($this->dbParams(), [
            'app_url' => 'https://rw.example.test',
            'nonce' => $configNonce,
        ]));

        $configure->assertOk();
        $configure->assertJsonPath('status', 'configured');

        $adminNonce = (string) $configure->json('nonce');
        $this->assertNotSame('', $adminNonce);

        $password = 'KetuaRW!Strong2027';

        $admin = $this->postJson('/install/admin', [
            'nonce' => $adminNonce,
            'username' => 'ketua.rw',
            'email' => 'ketua@example.test',
            'password' => $password,
            'password_confirmation' => $password,
            'rw_code' => 'RW01',
            'rw_name' => 'RW 01 Melati',
        ]);

        $admin->assertOk();
        $admin->assertJsonPath('status', 'installed');
        $this->assertStringNotContainsString($password, (string) $admin->getContent());

        $rw = Rw::query()->where('code', 'RW01')->first();
        $this->assertNotNull($rw);
        $this->assertSame('RW 01 Melati', $rw->name);
        $this->assertTrue((bool) $rw->is_active);

        $user = User::query()->where('username', 'ketua.rw')->first();
        $this->assertNotNull($user);
        $this->assertSame('ketua@example.test', $user->email);
        $this->assertSame(User::STATUS_ACTIVE, $user->account_status);
        $this->assertTrue(password_verify($password, (string) $user->password));

        $role = Role::query()->where('code', Role::CODE_KETUA_RW)->firstOrFail();
        $assignment = UserRole::query()->where('user_id', $user->getKey())->first();

        $this->assertNotNull($assignment);
        $this->assertSame($role->getKey(), $assignment->role_id);
        $this->assertSame($rw->getKey(), $assignment->rw_id);
        $this->assertNull($assignment->rt_id);
        $this->assertSame(UserRole::STATUS_ACTIVE, $assignment->assignment_status);
        $this->assertNotNull($assignment->valid_from);

        $this->assertTrue($user->hasRole(Role::CODE_KETUA_RW));
        $this->assertTrue($user->hasRoleInRw(Role::CODE_KETUA_RW, (int) $rw->getKey()));

        $loginRequest = HttpRequest::create('/api/v1/auth/login', 'POST', [], [], [], ['REMOTE_ADDR' => '127.0.0.1']);
        $authenticated = app(AuthService::class)->attempt('ketua.rw', $password, $loginRequest);
        $this->assertSame($user->getKey(), $authenticated->getKey());

        $lock = InstallerLock::fromConfig();
        $this->assertFileExists($lock->finalPath());
        $this->assertFileDoesNotExist($lock->activePath());

        $this->get('/install')->assertStatus(404);
        $this->postJson('/install/admin', [])->assertStatus(404);
    }

    public function test_seeding_roles_keeps_only_seven_mvp_roles(): void
    {
        $this->enableTestDatabaseTarget();
        $this->configureForTestDatabase();

        $nonce = $this->freshNonce();

        $this->postJson('/install/admin', $this->adminPayload($nonce))->assertOk();

        $codes = Role::query()->pluck('code')->sort()->values()->all();

        $this->assertSame([
            'bendahara_rt',
            'bendahara_rw',
            'ketua_rt',
            'ketua_rw',
            'sekretaris_rt',
            'sekretaris_rw',
            'warga',
        ], $codes);
        $this->assertNotContains('petugas_keamanan', $codes);
    }

    // ---------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------

    private function enableTestDatabaseTarget(): void
    {
        config(['installer.allow_test_database' => true]);
    }

    private function configureTemporaryInstallerStorage(): void
    {
        config([
            'installer.env_path' => $this->tempDir.DIRECTORY_SEPARATOR.'.env',
            'installer.config_cache_path' => $this->tempDir.DIRECTORY_SEPARATOR.'config-cache.php',
            'installer.lock_dir' => $this->tempDir,
            'installer.bootstrap_key_path' => $this->tempDir.DIRECTORY_SEPARATOR.'installer.key',
            'installer.allow_test_database' => false,
            'session.files' => $this->tempDir.DIRECTORY_SEPARATOR.'sessions',
            'cache.stores.file.path' => $this->tempDir.DIRECTORY_SEPARATOR.'cache-data',
            'cache.stores.file.lock_path' => $this->tempDir.DIRECTORY_SEPARATOR.'cache-locks',
        ]);
    }

    private function clearPriorInstallerLifecycleFixture(): void
    {
        TestDatabaseSafetyGuard::assertConfigurationIsSafe(
            (array) config('database'),
            app()->environment(),
        );

        $connection = DB::connection('mysql');
        $driver = $connection->getDriverName();
        $actualDatabase = (string) ($connection->selectOne('SELECT DATABASE() AS db')->db ?? '');

        TestDatabaseSafetyGuard::assertActualConnectionIsSafe($driver, $actualDatabase);

        $userIds = DB::table('users')->where('username', 'ketua.rw')->pluck('id');

        if ($userIds->isEmpty()) {
            return;
        }

        if ($connection->transactionLevel() > 0) {
            $connection->commit();
        }

        DB::table('user_roles')->whereIn('user_id', $userIds)->delete();
        DB::table('users')->whereIn('id', $userIds)->delete();
        $roleCodes = array_column(RoleSeeder::MVP_ROLES, 'code');
        $roleIds = DB::table('roles')->whereIn('code', $roleCodes)->pluck('id');
        $usedRoleIds = DB::table('user_roles')->whereIn('role_id', $roleIds)->pluck('role_id');
        $unusedRoleIds = $roleIds->diff($usedRoleIds);

        DB::table('roles')->whereIn('id', $unusedRoleIds)->delete();

        DB::table('rws')->where('code', 'RW01')->delete();
    }

    private function refreshInstallerApplication(
        string $appKey,
        bool $verifyTestDatabase = false,
        bool $holdTestTransaction = false,
    ): void {
        $this->refreshApplication();
        $this->configureTemporaryInstallerStorage();

        config([
            'app.key' => $appKey,
            'session.driver' => 'database',
            'session.connection' => 'mysql',
        ]);

        if ($verifyTestDatabase) {
            config(['installer.allow_test_database' => true]);

            TestDatabaseSafetyGuard::assertConfigurationIsSafe(
                (array) config('database'),
                app()->environment(),
            );

            $connection = DB::connection('mysql');
            $driver = $connection->getDriverName();
            $actualDatabase = (string) ($connection->selectOne('SELECT DATABASE() AS db')->db ?? '');

            TestDatabaseSafetyGuard::assertActualConnectionIsSafe($driver, $actualDatabase);
        }

        if ($holdTestTransaction) {
            $this->lifecycleTransaction = DB::connection('mysql');
            $this->lifecycleTransaction->beginTransaction();
        }

        $this->enforceCsrfDuringTests();
    }

    private function enforceCsrfDuringTests(): void
    {
        $this->app->bind(PreventRequestForgery::class, function ($app) {
            return new class($app, $app->make(Encrypter::class)) extends PreventRequestForgery
            {
                protected function runningUnitTests()
                {
                    return false;
                }
            };
        });
    }

    private function extractCsrfToken(string $html): string
    {
        $this->assertMatchesRegularExpression('/<meta name="csrf-token" content="([^"]+)"/', $html);
        preg_match('/<meta name="csrf-token" content="([^"]+)"/', $html, $matches);

        return html_entity_decode((string) ($matches[1] ?? ''), ENT_QUOTES);
    }

    private function sessionCookieValue(TestResponse $response): string
    {
        $cookieName = (string) config('session.cookie');

        foreach ($response->baseResponse->headers->getCookies() as $cookie) {
            if ($cookie->getName() === $cookieName) {
                return $cookie->getValue();
            }
        }

        $this->fail('Installer response did not include its session cookie.');
    }

    /**
     * @return array{db_host: string, db_port: int, db_database: string, db_username: string, db_password: string}
     */
    private function dbParams(): array
    {
        $connection = (array) config('database.connections.mysql');

        return [
            'db_host' => (string) ($connection['host'] ?? '127.0.0.1'),
            'db_port' => (int) ($connection['port'] ?? 3306),
            'db_database' => (string) ($connection['database'] ?? 'rt_rw_digital_test'),
            'db_username' => (string) ($connection['username'] ?? 'root'),
            'db_password' => (string) ($connection['password'] ?? ''),
        ];
    }

    private function freshNonce(): string
    {
        $response = $this->get('/install');
        $response->assertOk();

        return $this->extractNonce((string) $response->getContent());
    }

    private function extractNonce(string $html): string
    {
        $this->assertMatchesRegularExpression('/let nonce = "([a-f0-9]{64})";/', $html);

        preg_match('/let nonce = "([a-f0-9]{64})";/', $html, $matches);

        return (string) ($matches[1] ?? '');
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function adminPayload(string $nonce, array $overrides = []): array
    {
        $password = 'KetuaRW!Strong2027';

        return array_merge([
            'nonce' => $nonce,
            'username' => 'ketua.rw',
            'email' => 'ketua@example.test',
            'password' => $password,
            'password_confirmation' => $password,
            'rw_code' => 'RW01',
            'rw_name' => 'RW 01 Melati',
        ], $overrides);
    }

    /**
     * Menjalankan tahap konfigurasi terhadap database test (integrasi nyata).
     */
    private function configureForTestDatabase(): void
    {
        $response = $this->postJson('/install/configure', array_merge($this->dbParams(), [
            'app_url' => 'https://rw.example.test',
            'nonce' => $this->freshNonce(),
        ]));

        $response->assertOk();
        $response->assertJsonPath('status', 'configured');
    }

    /**
     * @param  array{driver: string, version: string, version_comment: string, database: string}|null  $result
     */
    private function bindFakeInspector(?array $result = null): void
    {
        $fake = new class extends DatabaseInspector
        {
            public int $calls = 0;

            /** @var array<string, string>|null */
            public ?array $result = null;

            public ?string $failureMessage = null;

            public function inspect(array $params): array
            {
                $this->calls++;

                if ($this->failureMessage !== null) {
                    throw new DatabaseConnectionFailed($this->failureMessage);
                }

                return $this->result ?? [
                    'driver' => 'mysql',
                    'version' => '8.4.0',
                    'version_comment' => 'MySQL Community Server - GPL',
                    'database' => (string) ($params['database'] ?? ''),
                ];
            }
        };

        $fake->result = $result;

        $this->fakeInspector = $fake;
        $this->app->instance(DatabaseInspector::class, $fake);
    }

    private function removeDirectory(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }

        foreach (scandir($directory) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $directory.DIRECTORY_SEPARATOR.$item;

            if (is_dir($path)) {
                $this->removeDirectory($path);
            } else {
                @unlink($path);
            }
        }

        @rmdir($directory);
    }

    private function deadProcessId(): int
    {
        $process = proc_open([PHP_BINARY, '-r', 'exit(0);'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $pid = (int) (proc_get_status($process)['pid'] ?? 0);
        proc_close($process);

        return $pid;
    }
}
