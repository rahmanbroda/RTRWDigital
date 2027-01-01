<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Household;
use App\Models\Resident;
use App\Models\Role;
use App\Models\User;
use App\Policies\Concerns\ResolvesRegionScope;

/**
 * Policy data warga (PRD 6.3 �?" Data KK/warga).
 *
 * - Lihat: Ketua RW, Sekretaris RW (scope RW), Ketua/Sekretaris/Bendahara RT
 *   (RT sendiri), warga hanya anggota KK sendiri. Bendahara RW ditolak.
 * - Tulis (buat/ubah/hapus): Sekretaris RW (scope RW), Ketua/Sekretaris RT
 *   (RT sendiri); warga hanya boleh mengubah field terbatas pada KK sendiri;
 *   Bendahara RT hanya baca.
 */
class ResidentPolicy
{
    use ResolvesRegionScope;

    public function viewAny(User $actor): bool
    {
        if (! $this->actorIsActive($actor)) {
            return false;
        }

        return $actor->hasRole([
            Role::CODE_KETUA_RW,
            Role::CODE_SEKRETARIS_RW,
            Role::CODE_KETUA_RT,
            Role::CODE_SEKRETARIS_RT,
            Role::CODE_BENDAHARA_RT,
            Role::CODE_WARGA,
        ]);
    }

    public function view(User $actor, Resident $resident): bool
    {
        if (! $this->actorIsActive($actor)) {
            return false;
        }

        $scope = $this->residentScope($resident);

        if ($scope === null) {
            return false;
        }

        if ($this->canViewScope($actor, $scope)) {
            return true;
        }

        return $this->isOwnHousehold($actor, $resident->household_id !== null ? (int) $resident->household_id : null);
    }

    public function create(User $actor, ?int $householdId = null): bool
    {
        if (! $this->actorIsActive($actor) || $householdId === null || $householdId <= 0) {
            return false;
        }

        $household = Household::query()->find($householdId);

        if ($household === null || ! $this->householdIsConsistent($household)) {
            return false;
        }

        return $this->canWriteScope($actor, [
            'rw' => (int) $household->rw_id,
            'rt' => (int) $household->rt_id,
        ]);
    }

    public function update(User $actor, Resident $resident): bool
    {
        if (! $this->actorIsActive($actor)) {
            return false;
        }

        $scope = $this->residentScope($resident);

        if ($scope === null) {
            return false;
        }

        if ($this->canWriteScope($actor, $scope)) {
            return true;
        }

        return $this->isOwnHousehold($actor, $resident->household_id !== null ? (int) $resident->household_id : null);
    }

    public function delete(User $actor, Resident $resident): bool
    {
        if (! $this->actorIsActive($actor)) {
            return false;
        }

        $scope = $this->residentScope($resident);

        if ($scope === null) {
            return false;
        }

        return $this->canWriteScope($actor, $scope);
    }

    /**
     * @param  array{rw: int, rt: int|null}  $scope
     */
    private function canViewScope(User $actor, array $scope): bool
    {
        if ($this->hasRwRole($actor, [Role::CODE_KETUA_RW, Role::CODE_SEKRETARIS_RW], $scope['rw'])) {
            return true;
        }

        return $this->hasRtRoleInScope(
            $actor,
            [Role::CODE_KETUA_RT, Role::CODE_SEKRETARIS_RT, Role::CODE_BENDAHARA_RT],
            $scope,
        );
    }

    /**
     * @param  array{rw: int, rt: int|null}  $scope
     */
    private function canWriteScope(User $actor, array $scope): bool
    {
        if ($this->hasRwRole($actor, Role::CODE_SEKRETARIS_RW, $scope['rw'])) {
            return true;
        }

        return $this->hasRtRoleInScope(
            $actor,
            [Role::CODE_KETUA_RT, Role::CODE_SEKRETARIS_RT],
            $scope,
        );
    }
}
