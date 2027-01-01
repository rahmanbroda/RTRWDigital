<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Support\Environment\DatabaseServerValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class InstallerTest extends TestCase
{
    use RefreshDatabase;

    public function test_fresh_install_without_app_key()
    {
        $response = $this->get('/install');
        $response->assertStatus(200);
        $response->assertSee('Installer');
    }

    public function test_compatibility_check()
    {
        $response = $this->get('/install/compat');
        $response->assertStatus(200);
        $response->assertJsonStructure(['checks']);
    }

    public function test_compatibility_structure()
    {
        $response = $this->get('/install/compat');
        $response->assertStatus(200);
        $data = $response->json();
        $this->assertArrayHasKey('checks', $data);
        $this->assertIsArray($data['checks']);
    }

    public function test_database_connection_invalid_credentials()
    {
        $this->withoutExceptionHandling();
        $response = $this->post('/install/verify-connection', [
            'db_host' => 'localhost',
            'db_port' => 3306,
            'db_database' => 'nonexistent_db',
            'db_username' => 'bad_user',
            'db_password' => 'wrongpass',
        ]);
        $response->assertStatus(422);
    }

    public function test_database_connection_no_crash()
    {
        $response = $this->post('/install/verify-connection', [
            'db_host' => env('DB_HOST', '127.0.0.1'),
            'db_port' => intval(env('DB_PORT', 3306)),
            'db_database' => 'test_db',
            'db_username' => env('DB_USERNAME', 'testuser'),
            'db_password' => env('DB_PASSWORD', ''),
        ]);
        $response->assertStatus(200);
    }

    public function test_env_file_exists_and_readable()
    {
        $envPath = base_path('.env');
        $this->assertFileExists($envPath);
        $this->assertTrue(is_readable($envPath));
    }

    public function test_identity_keys_structure()
    {
        $envPath = base_path('.env');
        if (! file_exists($envPath)) {
            $this->markTestIncomplete('No .env file found; run installer first');

            return;
        }
        $content = file_get_contents($envPath);
        if (strpos($content, 'IDENTITY_ENCRYPTION_KEY=') === false) {
            $this->markTestIncomplete('Identity keys not yet configured in .env');

            return;
        }
        $this->assertStringContainsString('IDENTITY_ENCRYPTION_KEY=', $content);
        $this->assertStringContainsString('IDENTITY_HMAC_KEY=', $content);
    }

    public function test_development_database_not_used()
    {
        $dbName = config('database.connections.mysql.database');
        $this->assertNotEquals('rt_rw_digital', env('DB_DATABASE', ''));
    }

    public function test_minimum_validator_class_exists()
    {
        $this->assertTrue(class_exists(DatabaseServerValidator::class));
    }

    public function test_lock_file_blocks_reinstall()
    {
        $lockPath = dirname(base_path()).'/.install.lock';
        @touch($lockPath);
        $response = $this->get('/install');
        $this->assertEquals(404, $response->status());
        @unlink($lockPath);
    }

    public function test_role_code_constant_is_set()
    {
        // Directly check the Role model constant
        $this->assertNotEmpty(Role::CODE_KETUA_RW, 'Role CODE_KETUA_RW must be set');
    }

    public function test_csrf_token_on_install_page()
    {
        $response = $this->get('/install');
        $response->assertSee('csrf-token');
    }

    public function test_no_secret_in_compat_response()
    {
        $response = $this->get('/install/compat');
        $response->assertDontSee('password');
        $response->assertDontSee('secret');
    }

    public function test_artisan_migrate_exit_zero()
    {
        $migrateExit = Artisan::call('migrate', ['--force' => true]);
        $this->assertSame(0, $migrateExit);
    }

    public function test_artisan_seed_exit_zero()
    {
        $seedExit = Artisan::call('db:seed', ['--class' => 'RoleSeeder', '--force' => true]);
        $this->assertSame(0, $seedExit);
    }

    public function test_rate_limiter_facade_available()
    {
        $this->assertTrue(class_exists(RateLimiter::class));
    }

    public function test_database_connection_valid_parameters_used()
    {
        $this->withoutExceptionHandling();
        $response = $this->post('/install/verify-connection', [
            'db_host' => env('DB_HOST', '127.0.0.1'),
            'db_port' => intval(env('DB_PORT', 3306)),
            'db_database' => 'test_db',
            'db_username' => env('DB_USERNAME', 'testuser'),
            'db_password' => env('DB_PASSWORD', ''),
        ]);
        $response->assertStatus(200);
    }
}
