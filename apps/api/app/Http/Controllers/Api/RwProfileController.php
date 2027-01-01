<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Region\UpdateRwProfileRequest;
use App\Models\Rw;
use App\Models\User;
use App\Services\RegionScopeService;
use App\Services\RegionService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Profil RW tunggal per instalasi (Phase 1D).
 *
 * Tidak ada endpoint pembuatan/penghapusan RW (pembuatan awal adalah alur
 * installer Phase 1E). Warga memperoleh payload ringkas.
 */
class RwProfileController extends Controller
{
    public function __construct(
        private readonly RegionService $regions,
        private readonly RegionScopeService $scope,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        $rw = $this->resolveRw($actor);
        Gate::forUser($actor)->authorize('view', $rw);

        $ringkas = ! $this->scope->hasAnyOfficerRole($actor);

        return ApiResponse::success($this->regions->payloadRw($rw, $ringkas));
    }

    public function update(UpdateRwProfileRequest $request): JsonResponse
    {
        $actor = $this->actor($request);
        $rw = $this->resolveRw($actor);
        Gate::forUser($actor)->authorize('update', $rw);

        $updated = $this->regions->updateRw($actor, $rw, $request->validated(), $request);

        return ApiResponse::success(
            $this->regions->payloadRw($updated),
            message: 'Profil RW berhasil diperbarui.',
        );
    }

    private function resolveRw(User $actor): Rw
    {
        $rw = $this->scope->resolveActorRw($actor);

        if ($rw === null) {
            abort(404);
        }

        return $rw;
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(401);
        }

        return $actor;
    }
}
