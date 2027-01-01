<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\DataImportBatch;
use App\Models\House;
use App\Models\Household;
use App\Models\Resident;
use App\Models\ResidentEvent;
use App\Models\Role;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Resolusi scope wilayah untuk query daftar dan pemeriksaan service Phase 1D.
 *
 * Semua scope fail-closed: penugasan RT hanya diakui bila `user_roles.rw_id`
 * cocok dengan `rts.rw_id`; role Bendahara RW tidak pernah memperoleh akses
 * data KK/warga.
 */
class RegionScopeService
{
    /**
     * @param  list<string>  $roleCodes
     * @return list<int>
     */
    public function rwScopedIds(User $actor, array $roleCodes): array
    {
        return $actor->activeAssignmentsQuery($roleCodes)
            ->whereNotNull('user_roles.rw_id')
            ->whereNull('user_roles.rt_id')
            ->pluck('user_roles.rw_id')
            ->map(fn ($id): int => (int) $id)
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * ID RT dari penugasan aktif yang rw_id penugasannya cocok dengan RT.
     *
     * @param  list<string>  $roleCodes
     * @return list<int>
     */
    public function rtScopedIds(User $actor, array $roleCodes): array
    {
        return $actor->activeAssignmentsQuery($roleCodes)
            ->join('rts', 'rts.id', '=', 'user_roles.rt_id')
            ->whereColumn('rts.rw_id', 'user_roles.rw_id')
            ->pluck('user_roles.rt_id')
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  string|list<string>  $roleCodes
     */
    public function hasRwRole(User $actor, string|array $roleCodes, int $rwId): bool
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
    public function hasRtRole(User $actor, string|array $roleCodes, int $rtId): bool
    {
        if ($rtId <= 0) {
            return false;
        }

        return $actor->activeAssignmentsQuery($roleCodes)
            ->join('rts', 'rts.id', '=', 'user_roles.rt_id')
            ->where('user_roles.rt_id', $rtId)
            ->whereColumn('rts.rw_id', 'user_roles.rw_id')
            ->exists();
    }

    /**
     * Query RT yang boleh dilihat aktor (profil RW/RT boleh dilihat semua
     * peran pada wilayah yang relevan).
     */
    public function visibleRtQuery(User $actor): Builder
    {
        $query = Rt::query();

        if (! $actor->isActiveAccount()) {
            return $query->whereRaw('1 = 0');
        }

        $rwIds = $this->rwScopedIds($actor, [
            Role::CODE_KETUA_RW,
            Role::CODE_SEKRETARIS_RW,
            Role::CODE_BENDAHARA_RW,
        ]);
        $rtIds = $this->rtScopedIds($actor, [
            Role::CODE_KETUA_RT,
            Role::CODE_SEKRETARIS_RT,
            Role::CODE_BENDAHARA_RT,
        ]);
        $householdRtId = $this->actorHouseholdRtId($actor);

        return $query->where(function (Builder $scope) use ($rwIds, $rtIds, $householdRtId): void {
            $any = false;

            if ($rwIds !== []) {
                $scope->whereIn('rw_id', $rwIds);
                $any = true;
            }

            if ($rtIds !== []) {
                $any ? $scope->orWhereIn('id', $rtIds) : $scope->whereIn('id', $rtIds);
                $any = true;
            }

            if ($householdRtId !== null) {
                $any ? $scope->orWhere('id', $householdRtId) : $scope->where('id', $householdRtId);
                $any = true;
            }

            if (! $any) {
                $scope->whereRaw('1 = 0');
            }
        });
    }

    public function visibleHouseQuery(User $actor): Builder
    {
        $query = House::query();

        if (! $actor->isActiveAccount()) {
            return $query->whereRaw('1 = 0');
        }

        $rwIds = $this->rwScopedIds($actor, [Role::CODE_KETUA_RW, Role::CODE_SEKRETARIS_RW]);
        $rtIds = $this->rtScopedIds($actor, [
            Role::CODE_KETUA_RT,
            Role::CODE_SEKRETARIS_RT,
            Role::CODE_BENDAHARA_RT,
        ]);
        $ownHouseId = $this->actorHouseholdHouseId($actor);

        return $query->where(function (Builder $scope) use ($rwIds, $rtIds, $ownHouseId): void {
            $any = false;

            if ($rwIds !== []) {
                $scope->whereIn('rt_id', Rt::query()->select('id')->whereIn('rw_id', $rwIds));
                $any = true;
            }

            if ($rtIds !== []) {
                $any ? $scope->orWhereIn('rt_id', $rtIds) : $scope->whereIn('rt_id', $rtIds);
                $any = true;
            }

            if ($ownHouseId !== null) {
                $any ? $scope->orWhere('id', $ownHouseId) : $scope->where('id', $ownHouseId);
                $any = true;
            }

            if (! $any) {
                $scope->whereRaw('1 = 0');
            }
        });
    }

    public function visibleHouseholdQuery(User $actor): Builder
    {
        $query = Household::query();

        if (! $actor->isActiveAccount()) {
            return $query->whereRaw('1 = 0');
        }

        $rwIds = $this->rwScopedIds($actor, [Role::CODE_KETUA_RW, Role::CODE_SEKRETARIS_RW]);
        $rtIds = $this->rtScopedIds($actor, [
            Role::CODE_KETUA_RT,
            Role::CODE_SEKRETARIS_RT,
            Role::CODE_BENDAHARA_RT,
        ]);

        $query->whereExists(function ($sub): void {
            $sub->selectRaw('1')
                ->from('rts')
                ->whereColumn('rts.id', 'households.rt_id')
                ->whereColumn('rts.rw_id', 'households.rw_id');
        });

        return $query->where(function (Builder $scope) use ($actor, $rwIds, $rtIds): void {
            $any = false;

            if ($rwIds !== []) {
                $scope->whereIn('rw_id', $rwIds);
                $any = true;
            }

            if ($rtIds !== []) {
                $any ? $scope->orWhereIn('rt_id', $rtIds) : $scope->whereIn('rt_id', $rtIds);
                $any = true;
            }

            if ($actor->household_id !== null) {
                $any ? $scope->orWhere('id', $actor->household_id) : $scope->where('id', $actor->household_id);
                $any = true;
            }

            if (! $any) {
                $scope->whereRaw('1 = 0');
            }
        });
    }

    public function visibleResidentQuery(User $actor): Builder
    {
        $query = Resident::query();

        if (! $actor->isActiveAccount()) {
            return $query->whereRaw('1 = 0');
        }

        $rwIds = $this->rwScopedIds($actor, [Role::CODE_KETUA_RW, Role::CODE_SEKRETARIS_RW]);
        $rtIds = $this->rtScopedIds($actor, [
            Role::CODE_KETUA_RT,
            Role::CODE_SEKRETARIS_RT,
            Role::CODE_BENDAHARA_RT,
        ]);

        $query->whereExists(function ($sub): void {
            $sub->selectRaw('1')
                ->from('households')
                ->join('rts', 'rts.id', '=', 'households.rt_id')
                ->whereColumn('households.id', 'residents.household_id')
                ->whereColumn('households.rw_id', 'residents.rw_id')
                ->whereColumn('rts.rw_id', 'households.rw_id')
                ->whereNull('households.deleted_at');
        });

        return $query->where(function (Builder $scope) use ($actor, $rwIds, $rtIds): void {
            $any = false;

            if ($rwIds !== []) {
                $scope->whereIn('rw_id', $rwIds);
                $any = true;
            }

            if ($rtIds !== []) {
                $householdIds = Household::query()->select('id')->whereIn('rt_id', $rtIds);
                $any ? $scope->orWhereIn('household_id', $householdIds) : $scope->whereIn('household_id', $householdIds);
                $any = true;
            }

            if ($actor->household_id !== null) {
                $any ? $scope->orWhere('household_id', $actor->household_id) : $scope->where('household_id', $actor->household_id);
                $any = true;
            }

            if (! $any) {
                $scope->whereRaw('1 = 0');
            }
        });
    }

    public function visibleEventQuery(User $actor): Builder
    {
        $query = ResidentEvent::query();

        if (! $actor->isActiveAccount()) {
            return $query->whereRaw('1 = 0');
        }

        $rwIds = $this->rwScopedIds($actor, [
            Role::CODE_KETUA_RW,
            Role::CODE_SEKRETARIS_RW,
            Role::CODE_BENDAHARA_RW,
        ]);
        $rtIds = $this->rtScopedIds($actor, [
            Role::CODE_KETUA_RT,
            Role::CODE_SEKRETARIS_RT,
            Role::CODE_BENDAHARA_RT,
        ]);

        $query->whereExists(function ($sub): void {
            $sub->selectRaw('1')
                ->from('residents')
                ->join('households', 'households.id', '=', 'residents.household_id')
                ->join('rts', 'rts.id', '=', 'households.rt_id')
                ->whereColumn('residents.id', 'resident_events.resident_id')
                ->whereColumn('households.rw_id', 'residents.rw_id')
                ->whereColumn('rts.rw_id', 'households.rw_id')
                ->whereNull('households.deleted_at');
        });

        return $query->where(function (Builder $scope) use ($rwIds, $rtIds): void {
            $any = false;

            if ($rwIds !== []) {
                $scope->whereIn('resident_id', Resident::query()->select('id')->whereIn('rw_id', $rwIds));
                $any = true;
            }

            if ($rtIds !== []) {
                $householdIds = Household::query()->select('id')->whereIn('rt_id', $rtIds);
                $residentIds = Resident::query()->select('id')->whereIn('household_id', $householdIds);
                $any ? $scope->orWhereIn('resident_id', $residentIds) : $scope->whereIn('resident_id', $residentIds);
                $any = true;
            }

            if (! $any) {
                $scope->whereRaw('1 = 0');
            }
        });
    }

    public function visibleImportBatchQuery(User $actor): Builder
    {
        $query = DataImportBatch::query();

        if (! $actor->isActiveAccount()) {
            return $query->whereRaw('1 = 0');
        }

        $rwIds = $this->rwScopedIds($actor, [Role::CODE_KETUA_RW, Role::CODE_SEKRETARIS_RW]);
        $rtIds = $this->rtScopedIds($actor, [
            Role::CODE_KETUA_RT,
            Role::CODE_SEKRETARIS_RT,
            Role::CODE_BENDAHARA_RT,
        ]);

        return $query->where(function (Builder $scope) use ($rwIds, $rtIds): void {
            $any = false;

            if ($rwIds !== []) {
                $scope->whereIn('rw_id', $rwIds);
                $any = true;
            }

            if ($rtIds !== []) {
                $any ? $scope->orWhereIn('rt_id', $rtIds) : $scope->whereIn('rt_id', $rtIds);
                $any = true;
            }

            if (! $any) {
                $scope->whereRaw('1 = 0');
            }
        });
    }

    public function hasAnyOfficerRole(User $actor): bool
    {
        if (! $actor->isActiveAccount()) {
            return false;
        }

        return $actor->activeAssignmentsQuery([
            Role::CODE_KETUA_RW,
            Role::CODE_SEKRETARIS_RW,
            Role::CODE_BENDAHARA_RW,
            Role::CODE_KETUA_RT,
            Role::CODE_SEKRETARIS_RT,
            Role::CODE_BENDAHARA_RT,
        ])->exists();
    }

    public function canWriteInRt(User $actor, Rt $rt): bool
    {
        if (! $actor->isActiveAccount()) {
            return false;
        }

        if ($this->hasRwRole($actor, Role::CODE_SEKRETARIS_RW, (int) $rt->rw_id)) {
            return true;
        }

        return $this->hasRtRole(
            $actor,
            [Role::CODE_KETUA_RT, Role::CODE_SEKRETARIS_RT],
            (int) $rt->getKey(),
        );
    }

    public function canWriteScope(User $actor, int $rwId, ?int $rtId): bool
    {
        if (! $actor->isActiveAccount()) {
            return false;
        }

        if ($this->hasRwRole($actor, Role::CODE_SEKRETARIS_RW, $rwId)) {
            return true;
        }

        if ($rtId === null) {
            return false;
        }

        return $this->hasRtRole($actor, [Role::CODE_KETUA_RT, Role::CODE_SEKRETARIS_RT], $rtId);
    }

    public function isStaffWriterAnywhere(User $actor): bool
    {
        if (! $actor->isActiveAccount()) {
            return false;
        }

        return $actor->hasRole([
            Role::CODE_SEKRETARIS_RW,
            Role::CODE_KETUA_RT,
            Role::CODE_SEKRETARIS_RT,
        ]);
    }

    public function resolveActorRw(User $actor): ?Rw
    {
        if (! $actor->isActiveAccount()) {
            return null;
        }

        $rwIds = $this->rwScopedIds($actor, [
            Role::CODE_KETUA_RW,
            Role::CODE_SEKRETARIS_RW,
            Role::CODE_BENDAHARA_RW,
        ]);

        if ($rwIds !== []) {
            return Rw::query()->whereIn('id', $rwIds)->orderBy('id')->first();
        }

        $rtIds = $this->rtScopedIds($actor, [
            Role::CODE_KETUA_RT,
            Role::CODE_SEKRETARIS_RT,
            Role::CODE_BENDAHARA_RT,
        ]);

        if ($rtIds !== []) {
            $rt = Rt::query()->whereIn('id', $rtIds)->orderBy('id')->first();

            if ($rt !== null) {
                return Rw::query()->find($rt->rw_id);
            }
        }

        if ($actor->household_id !== null) {
            $household = Household::query()->find($actor->household_id);

            if ($household !== null) {
                return Rw::query()->find($household->rw_id);
            }
        }

        return null;
    }

    public function actorHouseholdRtId(User $actor): ?int
    {
        if ($actor->household_id === null) {
            return null;
        }

        $household = Household::query()->find($actor->household_id);

        if ($household === null) {
            return null;
        }

        $rt = Rt::query()->find($household->rt_id);

        if ($rt === null || (int) $rt->rw_id !== (int) $household->rw_id) {
            return null;
        }

        return (int) $rt->getKey();
    }

    private function actorHouseholdHouseId(User $actor): ?int
    {
        if ($actor->household_id === null) {
            return null;
        }

        $household = Household::query()->find($actor->household_id);

        if ($household === null || $household->house_id === null) {
            return null;
        }

        return (int) $household->house_id;
    }
}
