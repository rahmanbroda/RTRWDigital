<?php

namespace App\Support\Installer;

use InvalidArgumentException;
use RuntimeException;

/**
 * Penulis `.env` yang aman untuk installer.
 *
 * - Semua nilai diserialisasi dengan quoting kompatibel Dotenv (phpdotenv).
 * - CR/LF dan karakter kontrol ditolak (mencegah injeksi entri baru).
 * - Penulisan dilakukan atomik melalui temporary file unik di direktori yang
 *   sama, chmod 0600, lalu rename. Temp file dibersihkan bila gagal.
 * - Baris lain pada `.env` yang sudah ada dipertahankan; hanya key yang
 *   diberikan yang diperbarui/ditambahkan.
 */
final class EnvFileWriter
{
    public function __construct(private readonly string $path) {}

    public function path(): string
    {
        return $this->path;
    }

    /**
     * @param  array<string, string|int|bool|null>  $values
     */
    public function write(array $values): void
    {
        $rendered = [];

        foreach ($values as $key => $value) {
            $key = (string) $key;

            if (preg_match('/^[A-Z][A-Z0-9_]*$/', $key) !== 1) {
                throw new InvalidArgumentException('Nama variabel environment tidak valid.');
            }

            $rendered[$key] = $key.'='.self::encodeValue($value);
        }

        $lines = [];
        $written = [];

        foreach ($this->readExistingLines() as $line) {
            if (preg_match('/^\s*([A-Za-z_][A-Za-z0-9_]*)\s*=/', $line, $matches) === 1) {
                $key = $matches[1];

                if (array_key_exists($key, $rendered)) {
                    if (! isset($written[$key])) {
                        $lines[] = $rendered[$key];
                        $written[$key] = true;
                    }

                    continue;
                }
            }

            $lines[] = $line;
        }

        foreach ($rendered as $key => $line) {
            if (! isset($written[$key])) {
                $lines[] = $line;
            }
        }

        $content = rtrim(implode("\n", $lines), "\n")."\n";

        $this->atomicWrite($content);
    }

    public static function encodeValue(string|int|bool|null $value): string
    {
        if ($value === null) {
            $string = '';
        } elseif (is_bool($value)) {
            $string = $value ? 'true' : 'false';
        } else {
            $string = (string) $value;
        }

        if (preg_match('/[\r\n]/', $string) === 1) {
            throw new InvalidArgumentException('Nilai tidak boleh mengandung baris baru.');
        }

        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $string) === 1) {
            throw new InvalidArgumentException('Nilai mengandung karakter kontrol yang tidak diizinkan.');
        }

        return '"'.str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $string).'"';
    }

    /**
     * @return list<string>
     */
    private function readExistingLines(): array
    {
        if (! is_file($this->path)) {
            return [];
        }

        $content = @file_get_contents($this->path);

        if ($content === false) {
            throw new RuntimeException('File lingkungan yang ada tidak dapat dibaca.');
        }

        if ($content === '') {
            return [];
        }

        return preg_split('/\r\n|\r|\n/', rtrim($content, "\r\n")) ?: [];
    }

    private function atomicWrite(string $content): void
    {
        $directory = dirname($this->path);

        if (! is_dir($directory)) {
            throw new RuntimeException('Direktori file lingkungan tidak ditemukan.');
        }

        $temporary = @tempnam($directory, '.env.tmp.');

        if ($temporary === false) {
            throw new RuntimeException('Temporary file konfigurasi tidak dapat dibuat.');
        }

        try {
            $handle = @fopen($temporary, 'wb');

            if ($handle === false) {
                throw new RuntimeException('Temporary file konfigurasi tidak dapat dibuka.');
            }

            try {
                $length = strlen($content);
                $offset = 0;

                while ($offset < $length) {
                    $chunk = @fwrite($handle, substr($content, $offset));

                    if ($chunk === false || $chunk === 0) {
                        throw new RuntimeException('Penulisan konfigurasi tidak lengkap.');
                    }

                    $offset += $chunk;
                }

                if (! @fflush($handle)) {
                    throw new RuntimeException('Flush konfigurasi gagal.');
                }
            } finally {
                @fclose($handle);
            }

            if (! @chmod($temporary, 0600)) {
                throw new RuntimeException('Permission 0600 untuk konfigurasi gagal ditetapkan.');
            }

            if (! @rename($temporary, $this->path)) {
                throw new RuntimeException('Konfigurasi gagal dipindahkan ke lokasi akhir.');
            }

            $temporary = null;
        } finally {
            if ($temporary !== null && is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }
}
