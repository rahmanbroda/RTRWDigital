<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\KkClaim;
use App\Models\Role;
use App\Models\Rt;
use App\Models\User;

/**
 * Policy klaim KK (AUT-02).
 *
 * - Klaim hanya terlihat pemilik atau pengurus berwenang dalam scope RT/RW.
 * - Verifikasi (approve/reject/revisi) hanya Ketua RT pada RT yang diminta.
 * - Penugasan RT dianggap sah hanya bila rw_id penugasan cocok dengan RW
 *   milik RT (fail-closed terhadap data penugasan tidak konsisten).
 */
class KkClaimPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->isActiveAccount();
    }

    public function view(User $actor, KkClaim $claim): bool
    {
        if (! $actor->isActiveAccount()) {
            return false;
        }

        if ((int) $claim->user_id === (int) $actor->getKey()) {
            return true;
        }

        $rt = Rt::query()->find($claim->requested_rt_id);

        if ($rt === null) {
            return false;
        }

        $isRtOfficer = $actor->activeAssignmentsQuery([
            Role::CODE_KETUA_RT,
            Role::CODE_SEKRETARIS_RT,
        ])
            ->where('user_roles.rt_id', $rt->getKey())
            ->where('user_roles.rw_id', $rt->rw_id)
            ->exists();

        if ($isRtOfficer) {
            return true;
        }

        return $actor->hasRoleInRw(
            [Role::CODE_KETUA_RW, Role::CODE_SEKRETARIS_RW],
            (int) $rt->rw_id,
        );
    }

    public function create(User $actor): bool
    {
        return $actor->isActiveAccount();
    }

    public function update(User $actor, KkClaim $claim): bool
    {
        return $actor->isActiveAccount()
            && (int) $claim->user_id === (int) $actor->getKey();
    }

    public function withdraw(User $actor, KkClaim $claim): bool
    {
        return $this->update($actor, $claim);
    }

    public function review(User $actor, KkClaim $claim): bool
    {
        if (! $actor->isActiveAccount()) {
            return false;
        }

        $rt = Rt::query()->find($claim->requested_rt_id);

        if ($rt === null) {
            return false;
        }

        return $actor->activeAssignmentsQuery([Role::CODE_KETUA_RT])
            ->where('user_roles.rt_id', $rt->getKey())
            ->where('user_roles.rw_id', $rt->rw_id)
            ->exists();
    }
}
