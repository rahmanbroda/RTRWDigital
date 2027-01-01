<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Household;
use App\Models\Resident;
use App\Models\ResidentEvent;
use App\Models\Role;
use App\Models\User;
use App\Policies\Concerns\ResolvesRegionScope;

/**
 * Policy peristiwa warga (PRD 6.3).
 *
 * - Warga tidak memiliki akses ke peristiwa warga.
 * - Lihat: Ketua RW, Sekretaris RW, Bendahara RW (baca terbatas), Ketua/
 *   Sekretaris/Bendahara RT pada RT sendiri.
 * - Catat: Sekretaris RW (scope RW), Ketua/Sekretaris RT (RT sendiri).
 * - Peristiwa tidak dapat diubah/dihapus (histori warga tidak dihapus).
 */
class ResidentEventPolicy
{
    use ResolvesRegionScope;

    public function viewAny(User $actor, ?Resident $resident = null): bool
    {
        if (! $this->actorIsActive($actor)) {
            return false;
        }

        if ($resident === null) {
            return $actor->hasRole([
                Role::CODE_KETUA_RW,
                Role::CODE_SEKRETARIS_RW,
                Role::CODE_BENDAHARA_RW,
                Role::CODE_KETUA_RT,
                Role::CODE_SEKRETARIS_RT,
                Role::CODE_BENDAHARA_RT,
            ]);
        }

        $scope = $this->residentScope($resident);

        return $scope !== null && $this->canViewScope($actor, $scope);
    }

    public function view(User $actor, ResidentEvent $event): bool
    {
        if (! $this->actorIsActive($actor)) {
            return false;
        }

        $resident = Resident::withTrashed()->find($event->resident_id);

        if ($resident === null) {
            return false;
        }

        $scope = $this->residentScope($resident);

        return $scope !== null && $this->canViewScope($actor, $scope);
    }

    public function create(User $actor, Resident $resident): bool
    {
        if (! $this->actorIsActive($actor)) {
            return false;
        }

        $scope = $this->residentScope($resident);

        return $scope !== null && $this->canWriteScope($actor, $scope);
    }

    public function viewHousehold(User $actor, Household $household): bool
    {
        if (! $this->actorIsActive($actor) || ! $this->householdIsConsistent($household)) {
            return false;
        }

        $scope = [
            'rw' => (int) $household->rw_id,
            'rt' => (int) $household->rt_id,
        ];

        return $this->canViewScope($actor, $scope);
    }

    public function createInHousehold(User $actor, Household $household): bool
    {
        if (! $this->actorIsActive($actor) || ! $this->householdIsConsistent($household)) {
            return false;
        }

        $scope = [
            'rw' => (int) $household->rw_id,
            'rt' => (int) $household->rt_id,
        ];

        return $this->canWriteScope($actor, $scope);
    }

    public function update(User $actor, ResidentEvent $event): bool
    {
        return false;
    }

    public function delete(User $actor, ResidentEvent $event): bool
    {
        return false;
    }

    /**
     * @param  array{rw: int, rt: int|null}  $scope
     */
    private function canViewScope(User $actor, array $scope): bool
    {
        if ($this->hasRwRole($actor, [
            Role::CODE_KETUA_RW,
            Role::CODE_SEKRETARIS_RW,
            Role::CODE_BENDAHARA_RW,
        ], $scope['rw'])) {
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
