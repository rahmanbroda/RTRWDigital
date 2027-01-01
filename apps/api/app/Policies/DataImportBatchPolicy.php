<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\DataImportBatch;
use App\Models\Role;
use App\Models\Rt;
use App\Models\User;
use App\Policies\Concerns\ResolvesRegionScope;

/**
 * Policy batch impor data warga (WRG-04).
 *
 * - Unggah/komit: Sekretaris RW (scope RW) dan Ketua/Sekretaris RT (RT
 *   sendiri). Bendahara RW dan warga ditolak.
 * - Lihat: Ketua/Sekretaris RW, Ketua/Sekretaris/Bendahara RT pada scope-nya.
 */
class DataImportBatchPolicy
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
        ]);
    }

    public function view(User $actor, DataImportBatch $batch): bool
    {
        if (! $this->actorIsActive($actor)) {
            return false;
        }

        $rwId = (int) $batch->rw_id;

        if ($rwId <= 0) {
            return false;
        }

        if ($this->hasRwRole($actor, [Role::CODE_KETUA_RW, Role::CODE_SEKRETARIS_RW], $rwId)) {
            return true;
        }

        if ($batch->rt_id === null) {
            return false;
        }

        return $this->hasRtRole(
            $actor,
            [Role::CODE_KETUA_RT, Role::CODE_SEKRETARIS_RT, Role::CODE_BENDAHARA_RT],
            (int) $batch->rt_id,
            $rwId,
        );
    }

    public function create(User $actor, ?int $rtId = null): bool
    {
        return $this->actorIsActive($actor)
            && $rtId !== null
            && $rtId > 0
            && $this->canWriteInRt($actor, $rtId);
    }

    public function validateBatch(User $actor, DataImportBatch $batch): bool
    {
        return $this->commit($actor, $batch);
    }

    public function commit(User $actor, DataImportBatch $batch): bool
    {
        if (! $this->actorIsActive($actor)) {
            return false;
        }

        if ($batch->rt_id === null) {
            return $this->hasRwRole($actor, Role::CODE_SEKRETARIS_RW, (int) $batch->rw_id);
        }

        return $this->canWriteInRt($actor, (int) $batch->rt_id, (int) $batch->rw_id);
    }

    public function cancel(User $actor, DataImportBatch $batch): bool
    {
        return $this->commit($actor, $batch);
    }

    private function canWriteInRt(User $actor, int $rtId, ?int $expectedRwId = null): bool
    {
        $rt = Rt::query()->find($rtId);

        if ($rt === null) {
            return false;
        }

        if ($expectedRwId !== null && (int) $rt->rw_id !== $expectedRwId) {
            return false;
        }

        if ($this->hasRwRole($actor, Role::CODE_SEKRETARIS_RW, (int) $rt->rw_id)) {
            return true;
        }

        return $this->hasRtRole(
            $actor,
            [Role::CODE_KETUA_RT, Role::CODE_SEKRETARIS_RT],
            $rtId,
            (int) $rt->rw_id,
        );
    }
}
