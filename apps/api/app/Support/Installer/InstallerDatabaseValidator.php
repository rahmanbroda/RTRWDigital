<?php

namespace App\Support\Installer;

use App\Support\Environment\DatabaseServerValidator;

/**
 * Validasi target database installer berdasarkan ADR-0002 (MySQL resmi saja).
 *
 * Aturan urutan penting demi keselamatan: nama database development/test
 * ditolak SEBELUM koneksi dibuka, sehingga installer tidak pernah menyentuh
 * `rt_rw_digital` maupun (di produksi) `rt_rw_digital_test`.
 */
final class InstallerDatabaseValidator
{
    public const RESERVED_DEVELOPMENT_DATABASE = 'rt_rw_digital';

    public const RESERVED_TEST_DATABASE = 'rt_rw_digital_test';

    public function __construct(private readonly DatabaseInspector $inspector) {}

    /**
     * @param  array{host: string, port: int, database: string, username: string, password?: string|null}  $params
     * @return array{ok: bool, message: string, info?: array{driver: string, version: string, version_comment: string, database: string}}
     */
    public function validate(array $params): array
    {
        $database = trim((string) ($params['database'] ?? ''));

        if ($database === '') {
            return $this->fail('Nama database wajib diisi.');
        }

        $normalized = strtolower($database);

        if ($normalized === self::RESERVED_DEVELOPMENT_DATABASE) {
            return $this->fail('Database development rt_rw_digital ditolak sebagai target instalasi produksi.');
        }

        if (
            $normalized === self::RESERVED_TEST_DATABASE
            && (
                app()->environment() !== 'testing'
                || ! (bool) config('installer.allow_test_database', false)
            )
        ) {
            return $this->fail('Database test rt_rw_digital_test ditolak sebagai target instalasi produksi.');
        }

        try {
            $info = $this->inspector->inspect($params);
        } catch (DatabaseConnectionFailed $e) {
            return $this->fail($e->getMessage());
        }

        $connection = DatabaseServerValidator::validateConnectionName($info['driver']);

        if (! $connection['ok']) {
            return $this->fail($connection['message']);
        }

        $identity = DatabaseServerValidator::validateServerIdentity($info['version'], $info['version_comment']);

        if (! $identity['ok']) {
            return $this->fail($identity['message']);
        }

        $version = DatabaseServerValidator::validateMinimumVersion($info['version'], $info['version_comment']);

        if (! $version['ok']) {
            return $this->fail($version['message']);
        }

        $target = DatabaseServerValidator::validateDatabaseTarget($info['database'], $database);

        if (! $target['ok']) {
            return $this->fail($target['message']);
        }

        return [
            'ok' => true,
            'message' => 'Database target valid.',
            'info' => $info,
        ];
    }

    /**
     * @return array{ok: false, message: string}
     */
    private function fail(string $message): array
    {
        return ['ok' => false, 'message' => $message];
    }
}
