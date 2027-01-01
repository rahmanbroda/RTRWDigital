<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Household;
use App\Models\Role;
use App\Models\Rt;
use App\Models\User;
use App\Policies\Concerns\ResolvesRegionScope;

/**
 * Policy profil RT (PRD 6.3).
 *
 * - Lihat: pengurus RW pada RW yang sama, pengurus RT pada RT sendiri, atau
 *   warga yang KK-nya berada di RT tersebut (payload ringkas).
 * - Buat/ubah/hapus: hanya Ketua RW pada scope RW (hapus hanya bila aman dan
 *   tanpa data turunan; aturan konflik ditegakkan service).
 */
class RtPolicy
{
    use ResolvesRegionScope;

    public function viewAny(User $actor): bool
    {
        return $this->actorIsActive($actor);
    }

    public function view(User $actor, Rt $rt): bool
    {
        if (! $this->actorIsActive($actor)) {
            return false;
        }

        $rwId = (int) $rt->rw_id;
        $rtId = (int) $rt->getKey();

        if ($rwId <= 0 || $rtId <= 0) {
            return false;
        }

        if ($this->hasRwRole($actor, [
            Role::CODE_KETUA_RW,
            Role::CODE_SEKRETARIS_RW,
            Role::CODE_BENDAHARA_RW,
        ], $rwId)) {
            return true;
        }

        if ($actor->hasRole(Role::CODE_WARGA) && $actor->household_id !== null) {
            $household = Household::query()
                ->whereKey($actor->household_id)
                ->where('rt_id', $rtId)
                ->where('rw_id', $rwId)
                ->first();

            if ($household !== null) {
                return true;
            }
        }

        return $this->hasRtRole($actor, [
            Role::CODE_KETUA_RT,
            Role::CODE_SEKRETARIS_RT,
            Role::CODE_BENDAHARA_RT,
        ], $rtId, $rwId);
    }

    public function create(User $actor, ?int $rwId = null): bool
    {
        return $this->actorIsActive($actor)
            && $rwId !== null
            && $this->hasRwRole($actor, Role::CODE_KETUA_RW, $rwId);
    }

    public function update(User $actor, Rt $rt): bool
    {
        return $this->actorIsActive($actor)
            && $this->hasRwRole($actor, Role::CODE_KETUA_RW, (int) $rt->rw_id);
    }

    public function delete(User $actor, Rt $rt): bool
    {
        if (! $this->actorIsActive($actor)) {
            return false;
        }

        return $this->hasRwRole($actor, Role::CODE_KETUA_RW, (int) $rt->rw_id);
    }
}
