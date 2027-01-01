<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Household;
use App\Models\Role;
use App\Models\Rt;
use App\Models\User;

/**
 * Policy data KK/rumah tangga (PRD 6.2–6.3).
 *
 * - Warga hanya mengakses KK miliknya (U terbatas KK sendiri).
 * - Data KK/warga: Ketua RW (L), Sekretaris RW (L/B/U), Ketua RT (L/B/U RT
 *   sendiri), Sekretaris RT (L/B/U RT sendiri), Bendahara RT (L RT sendiri).
 * - Bendahara RW tidak memiliki akses data KK/warga (— pada matriks PRD).
 * - Akun KK hanya dapat dikelola Ketua/Sekretaris RW dan Ketua/Sekretaris RT
 *   dalam scope; Bendahara tidak berwenang.
 */
class HouseholdPolicy
{
    public function view(User $actor, Household $household): bool
    {
        if (! $actor->isActiveAccount() || ! $this->householdIsConsistent($household)) {
            return false;
        }

        if ($this->isOwnHousehold($actor, $household)) {
            return true;
        }

        if ($this->isRwAdminIn($actor, (int) $household->rw_id)) {
            return true;
        }

        if ($this->isRtAdminIn($actor, (int) $household->rt_id)) {
            return true;
        }

        return $actor->hasRoleInRt(Role::CODE_BENDAHARA_RT, (int) $household->rt_id)
            && $this->roleAssignmentMatchesRw(
                $actor,
                Role::CODE_BENDAHARA_RT,
                (int) $household->rt_id,
                (int) $household->rw_id,
            );
    }

    public function update(User $actor, Household $household): bool
    {
        if (! $actor->isActiveAccount() || ! $this->householdIsConsistent($household)) {
            return false;
        }

        if ($this->isOwnHousehold($actor, $household)) {
            return true;
        }

        return $this->isRwAdminIn($actor, (int) $household->rw_id)
            || $this->isRtAdminIn($actor, (int) $household->rt_id);
    }

    public function createAccount(User $actor, Household $household): bool
    {
        if (! $actor->isActiveAccount() || ! $this->householdIsConsistent($household)) {
            return false;
        }

        return $this->isRwAdminIn($actor, (int) $household->rw_id)
            || $this->isRtAdminIn($actor, (int) $household->rt_id);
    }

    public function viewAny(User $actor): bool
    {
        return $actor->isActiveAccount()
            && $actor->hasRole([
                Role::CODE_KETUA_RW,
                Role::CODE_SEKRETARIS_RW,
                Role::CODE_KETUA_RT,
                Role::CODE_SEKRETARIS_RT,
                Role::CODE_BENDAHARA_RT,
                Role::CODE_WARGA,
            ]);
    }

    /**
     * Buat KK baru. Mengikuti matriks Phase 1D: Sekretaris RW pada scope RW
     * atau Ketua/Sekretaris RT pada RT tujuan.
     */
    public function create(User $actor, ?int $rtId = null): bool
    {
        if (! $actor->isActiveAccount() || $rtId === null || $rtId <= 0) {
            return false;
        }

        $rt = Rt::query()->find($rtId);

        if ($rt === null) {
            return false;
        }

        $rwId = (int) $rt->rw_id;

        if ($this->hasRwRoleIn($actor, Role::CODE_SEKRETARIS_RW, $rwId)) {
            return true;
        }

        return $this->isRtAdminIn($actor, (int) $rt->getKey());
    }

    /**
     * Ubah KK (dipakai endpoint Phase 1D). Mengikuti matriks: Sekretaris RW,
     * Ketua/Sekretaris RT pada scope, atau warga untuk KK-nya sendiri
     * (pembatasan field dilakukan service).
     */
    public function manage(User $actor, Household $household): bool
    {
        if (! $actor->isActiveAccount() || ! $this->householdIsConsistent($household)) {
            return false;
        }

        if ($this->isOwnHousehold($actor, $household)) {
            return true;
        }

        return $this->hasRwRoleIn($actor, Role::CODE_SEKRETARIS_RW, (int) $household->rw_id)
            || $this->isRtAdminIn($actor, (int) $household->rt_id);
    }

    public function delete(User $actor, Household $household): bool
    {
        if (! $actor->isActiveAccount() || ! $this->householdIsConsistent($household)) {
            return false;
        }

        return $this->hasRwRoleIn($actor, Role::CODE_SEKRETARIS_RW, (int) $household->rw_id)
            || $this->isRtAdminIn($actor, (int) $household->rt_id);
    }

    private function hasRwRoleIn(User $actor, string $roleCode, int $rwId): bool
    {
        if ($rwId <= 0) {
            return false;
        }

        return $actor->activeAssignmentsQuery($roleCode)
            ->where('user_roles.rw_id', $rwId)
            ->whereNull('user_roles.rt_id')
            ->exists();
    }

    private function isOwnHousehold(User $actor, Household $household): bool
    {
        return $actor->household_id !== null
            && (int) $actor->household_id === (int) $household->getKey();
    }

    private function isRwAdminIn(User $actor, int $rwId): bool
    {
        return $actor->hasRoleInRw(
            [Role::CODE_KETUA_RW, Role::CODE_SEKRETARIS_RW],
            $rwId,
        );
    }

    private function isRtAdminIn(User $actor, int $rtId): bool
    {
        if ($rtId <= 0) {
            return false;
        }

        $rt = Rt::query()->find($rtId);

        if ($rt === null) {
            return false;
        }

        return $this->roleAssignmentMatchesRw($actor, null, $rtId, (int) $rt->rw_id)
            && $actor->activeAssignmentsQuery([
                Role::CODE_KETUA_RT,
                Role::CODE_SEKRETARIS_RT,
            ])
                ->where('user_roles.rt_id', $rtId)
                ->where('user_roles.rw_id', (int) $rt->rw_id)
                ->exists();
    }

    /**
     * Role tingkat RT harus tersimpan dengan rw_id yang cocok dengan RT-nya.
     *
     * @param  string|list<string>|null  $roleCodes
     */
    private function roleAssignmentMatchesRw(User $actor, string|array|null $roleCodes, int $rtId, int $rwId): bool
    {
        $query = $actor->activeAssignmentsQuery($roleCodes)
            ->where('user_roles.rt_id', $rtId)
            ->where('user_roles.rw_id', $rwId);

        return $query->exists();
    }

    private function householdIsConsistent(Household $household): bool
    {
        if ($household->deleted_at !== null) {
            return false;
        }

        return Rt::query()
            ->whereKey($household->rt_id)
            ->where('rw_id', $household->rw_id)
            ->exists();
    }
}
