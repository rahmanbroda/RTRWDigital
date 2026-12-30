<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\StoredFile;
use App\Models\User;

/**
 * Policy unduhan file privat — fail-closed pada Phase 1B.
 *
 * Aturan kepemilikan/role/scope RT-RW/status dokumen/klasifikasi memerlukan
 * fondasi autentikasi & Policy Phase 1C (user_roles, klaim KK, dsb). Sampai
 * aturan itu tersedia, SEMUA unduhan ditolak (default-deny) agar tidak ada bypass.
 */
class StoredFilePolicy
{
    public function download(User $user, StoredFile $storedFile): bool
    {
        return false;
    }
}
