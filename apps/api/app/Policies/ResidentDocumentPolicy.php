<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Resident;
use App\Models\ResidentDocument;
use App\Models\Role;
use App\Models\User;
use App\Policies\Concerns\ResolvesRegionScope;

/**
 * Policy dokumen warga (privat). Akses unduhan file tetap diperiksa
 * StoredFilePolicy; policy ini mengatur daftar/unggah metadata dokumen.
 */
class ResidentDocumentPolicy
{
    use ResolvesRegionScope;

    public function viewAny(User $actor, Resident $resident): bool
    {
        if (! $this->actorIsActive($actor)) {
            return false;
        }

        $scope = $this->residentScope($resident);

        if ($scope === null) {
            return false;
        }

        if ($this->isOwnHousehold($actor, $resident->household_id !== null ? (int) $resident->household_id : null)) {
            return true;
        }

        if ($this->hasRwRole($actor, [Role::CODE_KETUA_RW, Role::CODE_SEKRETARIS_RW], $scope['rw'])) {
            return true;
        }

        return $this->hasRtRoleInScope(
            $actor,
            [Role::CODE_KETUA_RT, Role::CODE_SEKRETARIS_RT, Role::CODE_BENDAHARA_RT],
            $scope,
        );
    }

    public function view(User $actor, ResidentDocument $document): bool
    {
        $resident = Resident::withTrashed()->find($document->resident_id);

        if ($resident === null) {
            return false;
        }

        return $this->viewAny($actor, $resident);
    }

    public function create(User $actor, Resident $resident): bool
    {
        if (! $this->actorIsActive($actor)) {
            return false;
        }

        $scope = $this->residentScope($resident);

        if ($scope === null) {
            return false;
        }

        if ($this->hasRwRole($actor, Role::CODE_SEKRETARIS_RW, $scope['rw'])) {
            return true;
        }

        return $this->hasRtRoleInScope(
            $actor,
            [Role::CODE_KETUA_RT, Role::CODE_SEKRETARIS_RT],
            $scope,
        );
    }

    public function update(User $actor, ResidentDocument $document): bool
    {
        return false;
    }

    public function delete(User $actor, ResidentDocument $document): bool
    {
        return false;
    }
}
