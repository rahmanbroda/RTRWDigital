<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Household;
use App\Models\Role;
use App\Models\Rt;
use App\Models\User;
use App\Models\UserRole;

/**
 * Policy akun pengguna dan penugasan role (PRD 6.2–6.3).
 *
 * Semua method fail-closed: aktor harus akun active, scope harus dapat
 * dibuktikan dari household/penugasan aktif, dan role yang berwenang harus
 * melekat pada wilayah yang sama.
 *
 * - Akun KK (memiliki household): dikelola Ketua/Sekretaris RW pada RW-nya
 *   atau Ketua/Sekretaris RT pada RT-nya.
 * - Akun pengurus tanpa KK: hanya dikelola Ketua RW pada scope RW akun itu.
 * - Penetapan/pencabutan role: hanya Ketua RW pada scope RW target.
 * - Bendahara RW/RT dan warga tidak dapat mengelola akun orang lain.
 */
class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $this->actorIsActive($actor)
            && $actor->hasRole([
                Role::CODE_KETUA_RW,
                Role::CODE_SEKRETARIS_RW,
                Role::CODE_KETUA_RT,
                Role::CODE_SEKRETARIS_RT,
            ]);
    }

    public function view(User $actor, User $target): bool
    {
        if (! $this->actorIsActive($actor)) {
            return false;
        }

        if ($this->sameUser($actor, $target)) {
            return true;
        }

        return $this->canManageTargetInScope($actor, $target);
    }

    public function createHouseholdAccount(User $actor, Household $household): bool
    {
        if (! $this->actorIsActive($actor) || ! $this->householdIsConsistent($household)) {
            return false;
        }

        return $this->isRwAdminIn($actor, (int) $household->rw_id)
            || $this->isRtAdminIn($actor, (int) $household->rt_id, (int) $household->rw_id);
    }

    public function update(User $actor, User $target): bool
    {
        if (! $this->actorIsActive($actor)) {
            return false;
        }

        if ($this->sameUser($actor, $target)) {
            return true;
        }

        return $this->canManageTargetInScope($actor, $target);
    }

    public function resetPassword(User $actor, User $target): bool
    {
        if (! $this->actorIsActive($actor) || $this->sameUser($actor, $target)) {
            return false;
        }

        if (! $target->isActiveAccount()) {
            return false;
        }

        return $this->canManageTargetInScope($actor, $target);
    }

    /**
     * @param  int|null  $scopeRwId  RW dari scope role yang akan ditetapkan (dihitung controller dari rw_id/rt_id).
     */
    public function assignRole(User $actor, User $target, ?int $scopeRwId = null): bool
    {
        if (! $this->actorIsActive($actor)) {
            return false;
        }

        $household = $this->targetHousehold($target);

        if ($household !== null) {
            if (! $this->householdIsConsistent($household)) {
                return false;
            }

            $householdRwId = (int) $household->rw_id;

            if ($scopeRwId !== null && $scopeRwId !== $householdRwId) {
                return false;
            }

            return $this->isKetuaRwIn($actor, $householdRwId);
        }

        $scopeRwId = $scopeRwId !== null && $scopeRwId > 0 ? $scopeRwId : null;

        if ($scopeRwId === null) {
            return false;
        }

        $targetRwIds = $this->targetRwIds($target);

        foreach ($targetRwIds as $targetRwId) {
            if ($targetRwId !== $scopeRwId) {
                return false;
            }
        }

        return $this->isKetuaRwIn($actor, $scopeRwId);
    }

    public function revokeRole(User $actor, User $target, UserRole $assignment): bool
    {
        if (! $this->actorIsActive($actor)) {
            return false;
        }

        if ((int) $assignment->user_id !== (int) $target->getKey()) {
            return false;
        }

        $sharedRwId = $assignment->rw_id !== null ? (int) $assignment->rw_id : null;
        $household = $this->targetHousehold($target);

        if ($household !== null) {
            if (! $this->householdIsConsistent($household)) {
                return false;
            }

            $householdRwId = (int) $household->rw_id;

            if ($sharedRwId !== null && $sharedRwId !== $householdRwId) {
                return false;
            }

            $sharedRwId = $householdRwId;
        }

        if ($sharedRwId === null || $sharedRwId <= 0) {
            return false;
        }

        return $this->isKetuaRwIn($actor, $sharedRwId);
    }

    public function isKetuaRwIn(User $actor, ?int $rwId): bool
    {
        return $rwId !== null && $rwId > 0
            && $actor->hasRoleInRw(Role::CODE_KETUA_RW, $rwId);
    }

    public function isRwAdminIn(User $actor, ?int $rwId): bool
    {
        return $rwId !== null && $rwId > 0
            && $actor->hasRoleInRw([Role::CODE_KETUA_RW, Role::CODE_SEKRETARIS_RW], $rwId);
    }

    public function isRtAdminIn(User $actor, ?int $rtId, ?int $rwId = null): bool
    {
        if ($rtId === null || $rtId <= 0) {
            return false;
        }

        $rt = Rt::query()->find($rtId);

        if ($rt === null) {
            return false;
        }

        $expectedRwId = (int) $rt->rw_id;

        if ($rwId !== null && $rwId !== $expectedRwId) {
            return false;
        }

        return $actor->activeAssignmentsQuery([
            Role::CODE_KETUA_RT,
            Role::CODE_SEKRETARIS_RT,
        ])
            ->where('user_roles.rt_id', $rtId)
            ->where('user_roles.rw_id', $expectedRwId)
            ->exists();
    }

    public function actorIsActive(User $actor): bool
    {
        return $actor->isActiveAccount();
    }

    /**
     * Seorang anggota rumah tangga hanya boleh melihat/mengubah akunnya sendiri,
     * bukan akun lain dalam KK yang sama (satu akun utama per KK).
     */
    private function sameUser(User $actor, User $target): bool
    {
        return (int) $actor->getKey() === (int) $target->getKey();
    }

    private function canManageTargetInScope(User $actor, User $target): bool
    {
        $household = $this->targetHousehold($target);

        if ($household !== null) {
            if (! $this->householdIsConsistent($household)) {
                return false;
            }

            if ($this->isRwAdminIn($actor, (int) $household->rw_id)) {
                return true;
            }

            return $this->isRtAdminIn(
                $actor,
                (int) $household->rt_id,
                (int) $household->rw_id,
            );
        }

        // Akun pengurus tanpa KK: hanya Ketua RW pada scope RW akun tersebut.
        $targetRwIds = $this->targetRwIds($target);

        if ($targetRwIds === []) {
            return false;
        }

        foreach ($targetRwIds as $rwId) {
            if (! $this->isKetuaRwIn($actor, $rwId)) {
                return false;
            }
        }

        return true;
    }

    private function targetHousehold(User $target): ?Household
    {
        if ($target->household_id === null) {
            return null;
        }

        return Household::query()->find($target->household_id);
    }

    /**
     * @return list<int>
     */
    private function targetRwIds(User $target): array
    {
        $household = $this->targetHousehold($target);

        if ($household !== null) {
            return [(int) $household->rw_id];
        }

        $direct = $target->activeAssignmentsQuery()
            ->whereNotNull('user_roles.rw_id')
            ->pluck('user_roles.rw_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $fromRt = $target->activeAssignmentsQuery()
            ->whereNotNull('user_roles.rt_id')
            ->pluck('user_roles.rt_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $viaRt = $fromRt === []
            ? []
            : Rt::query()
                ->whereIn('id', $fromRt)
                ->pluck('rw_id')
                ->map(fn ($id): int => (int) $id)
                ->all();

        return collect(array_merge($direct, $viaRt))
            ->unique()
            ->values()
            ->all();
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
