<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\House;
use App\Models\Household;
use App\Models\Role;
use App\Models\Rt;
use App\Models\User;
use App\Policies\Concerns\ResolvesRegionScope;

/**
 * Policy data rumah (PRD 6.3 �?" Data KK/warga).
 *
 * - Warga hanya melihat rumah KK-nya sendiri.
 * - Bendahara RW tidak memiliki akses data KK/warga.
 * - Bendahara RT hanya baca pada RT sendiri.
 * - Penulisan: Sekretaris RW (scope RW), Ketua RT & Sekretaris RT (RT sendiri).
 */
class HousePolicy
{
    use ResolvesRegionScope;

    public function viewAny(User $actor): bool
    {
        if (! $this->actorIsActive($actor)) {
            return false;
        }

        return $this->hasAnyRwRole($actor, [Role::CODE_KETUA_RW, Role::CODE_SEKRETARIS_RW])
            || $this->hasAnyRtRole($actor, [Role::CODE_KETUA_RT, Role::CODE_SEKRETARIS_RT, Role::CODE_BENDAHARA_RT])
            || $actor->hasRole(Role::CODE_WARGA);
    }

    public function view(User $actor, House $house): bool
    {
        if (! $this->actorIsActive($actor)) {
            return false;
        }

        $rt = Rt::query()->find($house->rt_id);

        if ($rt === null) {
            return false;
        }

        $rwId = (int) $rt->rw_id;
        $rtId = (int) $rt->getKey();

        if ($this->hasRwRole($actor, [Role::CODE_KETUA_RW, Role::CODE_SEKRETARIS_RW], $rwId)) {
            return true;
        }

        if ($this->isOwnHouse($actor, (int) $house->getKey(), $rwId, $rtId)) {
            return true;
        }

        return $this->hasRtRole(
            $actor,
            [Role::CODE_KETUA_RT, Role::CODE_SEKRETARIS_RT, Role::CODE_BENDAHARA_RT],
            $rtId,
            $rwId,
        );
    }

    public function create(User $actor, ?int $rtId = null): bool
    {
        if (! $this->actorIsActive($actor) || $rtId === null || $rtId <= 0) {
            return false;
        }

        $rt = Rt::query()->find($rtId);

        if ($rt === null) {
            return false;
        }

        return $this->canWriteRt($actor, (int) $rt->rw_id, (int) $rt->getKey());
    }

    public function update(User $actor, House $house): bool
    {
        if (! $this->actorIsActive($actor)) {
            return false;
        }

        $rt = Rt::query()->find($house->rt_id);

        if ($rt === null) {
            return false;
        }

        return $this->canWriteRt($actor, (int) $rt->rw_id, (int) $rt->getKey());
    }

    public function delete(User $actor, House $house): bool
    {
        if (! $this->actorIsActive($actor)) {
            return false;
        }

        $rt = Rt::query()->find($house->rt_id);

        if ($rt === null) {
            return false;
        }

        return $this->canWriteRt($actor, (int) $rt->rw_id, (int) $rt->getKey());
    }

    private function canWriteRt(User $actor, int $rwId, int $rtId): bool
    {
        if ($this->hasRwRole($actor, Role::CODE_SEKRETARIS_RW, $rwId)) {
            return true;
        }

        return $this->hasRtRole(
            $actor,
            [Role::CODE_KETUA_RT, Role::CODE_SEKRETARIS_RT],
            $rtId,
            $rwId,
        );
    }

    private function isOwnHouse(User $actor, int $houseId, int $rwId, int $rtId): bool
    {
        if ($actor->household_id === null) {
            return false;
        }

        return Household::query()
            ->whereKey($actor->household_id)
            ->where('rw_id', $rwId)
            ->where('rt_id', $rtId)
            ->where('house_id', $houseId)
            ->exists();
    }
}
