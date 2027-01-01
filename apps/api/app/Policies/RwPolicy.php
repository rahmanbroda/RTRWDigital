<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Role;
use App\Models\Rw;
use App\Models\User;
use App\Policies\Concerns\ResolvesRegionScope;

/**
 * Policy profil RW (PRD 6.3): satu RW per instalasi.
 *
 * - Semua akun aktif boleh melihat profil RW (warga mendapatkan versi ringkas
 *   dari payload controller/service).
 * - Hanya Ketua RW pada scope RW tersebut yang boleh mengubah profil.
 * - Pembuatan/penghapusan RW bukan bagian Phase 1D (pembuatan profil awal RW
 *   adalah alur installer Phase 1E; tidak ada RW kedua).
 */
class RwPolicy
{
    use ResolvesRegionScope;

    public function viewAny(User $actor): bool
    {
        return $this->actorIsActive($actor);
    }

    public function view(User $actor, Rw $rw): bool
    {
        return $this->actorIsActive($actor) && (int) $rw->getKey() > 0;
    }

    public function update(User $actor, Rw $rw): bool
    {
        if (! $this->actorIsActive($actor)) {
            return false;
        }

        $rwId = (int) $rw->getKey();

        if ($rwId <= 0) {
            return false;
        }

        return $this->hasRwRole($actor, Role::CODE_KETUA_RW, $rwId);
    }

    public function create(User $actor): bool
    {
        return false;
    }

    public function delete(User $actor, Rw $rw): bool
    {
        return false;
    }
}
