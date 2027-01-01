<?php

namespace App\Support\Installer;

use PDO;
use PDOException;

/**
 * Membuka koneksi PDO sementara dari parameter formulir installer dan membaca
 * identitas server (driver, VERSION(), @@version_comment, DATABASE()).
 */
class DatabaseInspector
{
    /**
     * @param  array{host: string, port: int, database: string, username: string, password?: string|null}  $params
     * @return array{driver: string, version: string, version_comment: string, database: string}
     *
     * @throws DatabaseConnectionFailed
     */
    public function inspect(array $params): array
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s',
            $params['host'],
            $params['port'],
            $params['database'],
        );

        try {
            $pdo = new PDO(
                $dsn,
                $params['username'],
                (string) ($params['password'] ?? ''),
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_EMULATE_PREPARES => false,
                    PDO::ATTR_TIMEOUT => 5,
                ],
            );

            return [
                'driver' => (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME),
                'version' => (string) $pdo->query('SELECT VERSION()')->fetchColumn(),
                'version_comment' => (string) $pdo->query('SELECT @@version_comment')->fetchColumn(),
                'database' => (string) ($pdo->query('SELECT DATABASE()')->fetchColumn() ?: ''),
            ];
        } catch (PDOException) {
            throw new DatabaseConnectionFailed(
                'Koneksi database gagal. Periksa host, port, nama database, dan kredensial.'
            );
        }
    }
}
