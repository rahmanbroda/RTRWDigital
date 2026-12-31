<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Contracts\Debug\ShouldntReport;
use RuntimeException;

/**
 * Kesalahan domain API yang dirender konsisten ke amplop ApiResponse::error().
 *
 * Tidak dilaporkan otomatis oleh exception handler agar stack trace (yang dapat
 * memuat argumen sensitif seperti kata sandi/session ID) tidak masuk log;
 * kegagalan penting dicatat eksplisit oleh service dengan konteks aman.
 */
class ApiException extends RuntimeException implements ShouldntReport
{
    /**
     * @param  array<string, list<string>>  $errors
     * @param  array<string, string>  $headers
     */
    public function __construct(
        string $message,
        public readonly int $status = 400,
        public readonly ?string $errorCode = null,
        public readonly array $errors = [],
        public readonly array $headers = [],
    ) {
        parent::__construct($message);
    }

    /**
     * @param  array<string, list<string>>  $errors
     */
    public static function conflict(string $message, ?string $code = null, array $errors = []): self
    {
        return new self($message, 409, $code, $errors);
    }

    /**
     * @param  array<string, list<string>>  $errors
     */
    public static function unprocessable(string $message, array $errors = [], ?string $code = null): self
    {
        return new self($message, 422, $code, $errors);
    }

    public static function forbidden(string $message, ?string $code = null): self
    {
        return new self($message, 403, $code);
    }

    public static function unauthorized(string $message, ?string $code = null): self
    {
        return new self($message, 401, $code);
    }

    /**
     * @param  array<string, string>  $headers
     */
    public static function tooManyAttempts(string $message, ?string $code = null, array $headers = []): self
    {
        return new self($message, 429, $code, [], $headers);
    }
}
