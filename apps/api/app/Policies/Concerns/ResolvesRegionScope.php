<?php

declare(strict_types=1);

namespace App\Policies\Concerns;

use App\Models\Household;
use App\Models\Resident;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\User;

/**
 * Helper scope wilayah untuk Policy Phase 1D.
 *
 * Semua pemeriksaan fail-closed: akun aktif, penugasan aktif pada tanggal
 * hari ini, dan untuk role tingkat RT, `user_roles.rw_id` wajib cocok dengan
 * `rts.rw_id` (menolak data scope yang tidak konsisten).
 */
trait ResolvesRegionScope
{
    protected function actorIsActive(User $actor): bool
    {
        return $actor->isActiveAccount();
    }

    /**
     * @param  string|list<string>  $roleCodes
     */
    protected function hasRwRole(User $actor, string|array $roleCodes, int $rwId): bool
    {
        if ($rwId <= 0) {
            return false;
        }

        return $actor->activeAssignmentsQuery($roleCodes)
            ->where('user_roles.rw_id', $rwId)
            ->whereNull('user_roles.rt_id')
            ->exists();
    }

    /**
     * @param  string|list<string>  $roleCodes
     */
    protected function hasRtRole(User $actor, string|array $roleCodes, int $rtId, ?int $rwId = null): bool
    {
        if ($rtId <= 0) {
            return false;
        }

        $rt = Rt::query()->find($rtId);

        if ($rt === null) {
            return false;
        }

        if ($rwId !== null && (int) $rt->rw_id !== $rwId) {
            return false;
        }

        return $actor->activeAssignmentsQuery($roleCodes)
            ->where('user_roles.rt_id', $rtId)
            ->where('user_roles.rw_id', (int) $rt->rw_id)
            ->exists();
    }

    /**
     * @param  string|list<string>  $roleCodes
     */
    protected function hasAnyRwRole(User $actor, string|array $roleCodes): bool
    {
        return $actor->activeAssignmentsQuery($roleCodes)
            ->whereNotNull('user_roles.rw_id')
            ->whereNull('user_roles.rt_id')
            ->exists();
    }

    /**
     * @param  string|list<string>  $roleCodes
     */
    protected function hasAnyRtRole(User $actor, string|array $roleCodes): bool
    {
        return $actor->activeAssignmentsQuery($roleCodes)
            ->whereNotNull('user_roles.rt_id')
            ->whereNotNull('user_roles.rw_id')
            ->exists();
    }

    protected function isOwnHousehold(User $actor, ?int $householdId): bool
    {
        return $householdId !== null
            && $actor->household_id !== null
            && (int) $actor->household_id === $householdId;
    }

    protected function rtIsConsistent(int $rtId, int $rwId): bool
    {
        if ($rtId <= 0 || $rwId <= 0) {
            return false;
        }

        return Rt::query()
            ->whereKey($rtId)
            ->where('rw_id', $rwId)
            ->exists();
    }

    protected function householdIsConsistent(Household $household): bool
    {
        if ($household->trashed()) {
            return false;
        }

        $rwId = (int) $household->rw_id;

        if ($rwId <= 0 || ! Rw::query()->whereKey($rwId)->exists()) {
            return false;
        }

        return $this->rtIsConsistent((int) $household->rt_id, $rwId);
    }

    /**
     * Scope wilayah warga/KK yang konsisten (tanpa akses ke data soft-deleted).
     *
     * @return array{rw: int, rt: int|null}|null
     */
    protected function residentScope(Resident $resident): ?array
    {
        if ($resident->trashed()) {
            return null;
        }

        $rwId = (int) $resident->rw_id;

        if ($rwId <= 0 || ! Rw::query()->whereKey($rwId)->exists()) {
            return null;
        }

        if ($resident->household_id === null) {
            return ['rw' => $rwId, 'rt' => null];
        }

        $household = Household::query()->find($resident->household_id);

        if ($household === null || (int) $household->rw_id !== $rwId) {
            return null;
        }

        if (! $this->rtIsConsistent((int) $household->rt_id, $rwId)) {
            return null;
        }

        return ['rw' => $rwId, 'rt' => (int) $household->rt_id];
    }

    /**
     * Cek role RT yang melekat ketat pada RT + RW pemilik RT.
     *
     * @param  string|list<string>  $roleCodes
     * @param  array{rw: int, rt: int|null}|null  $scope
     */
    protected function hasRtRoleInScope(User $actor, string|array $roleCodes, ?array $scope): bool
    {
        if ($scope === null || $scope['rt'] === null) {
            return false;
        }

        return $this->hasRtRole($actor, $roleCodes, $scope['rt'], $scope['rw']);
    }
}
