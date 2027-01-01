<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Region\ListRtRequest;
use App\Http\Requests\Region\StoreRtRequest;
use App\Http\Requests\Region\UpdateRtRequest;
use App\Models\Rt;
use App\Models\User;
use App\Services\RegionScopeService;
use App\Services\RegionService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * CRUD RT pada RW tunggal (Phase 1D, WRG-01).
 */
class RtController extends Controller
{
    public function __construct(
        private readonly RegionService $regions,
        private readonly RegionScopeService $scope,
    ) {}

    public function index(ListRtRequest $request): JsonResponse
    {
        $actor = $this->actor($request);
        Gate::forUser($actor)->authorize('viewAny', Rt::class);

        $validated = $request->validated();
        $perPage = max(1, min(100, (int) ($validated['per_page'] ?? 25)));

        $query = $this->scope->visibleRtQuery($actor)
            ->withCount(['houses', 'households'])
            ->orderBy('rt_number')
            ->orderBy('id');

        if (array_key_exists('is_active', $validated) && $validated['is_active'] !== null) {
            $query->where('is_active', (bool) $validated['is_active']);
        }

        $paginator = $query->paginate($perPage);
        $ringkas = ! $this->scope->hasAnyOfficerRole($actor);
        $payload = collect($paginator->items())
            ->map(fn (Rt $rt): array => $this->regions->payloadRt($rt, $ringkas))
            ->all();

        return ApiResponse::success($payload, [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ]);
    }

    public function show(Request $request, Rt $rt): JsonResponse
    {
        $actor = $this->actor($request);
        Gate::forUser($actor)->authorize('view', $rt);

        $rt->loadCount(['houses', 'households']);
        $ringkas = ! $this->scope->hasAnyOfficerRole($actor);

        return ApiResponse::success($this->regions->payloadRt($rt, $ringkas));
    }

    public function store(StoreRtRequest $request): JsonResponse
    {
        $actor = $this->actor($request);
        $rw = $this->scope->resolveActorRw($actor);

        if ($rw === null) {
            abort(404);
        }

        Gate::forUser($actor)->authorize('create', [Rt::class, (int) $rw->getKey()]);

        $created = $this->regions->createRt($actor, $rw, $request->validated(), $request);

        return ApiResponse::success(
            $this->regions->payloadRt($created),
            message: 'RT berhasil ditambahkan.',
            status: 201,
        );
    }

    public function update(UpdateRtRequest $request, Rt $rt): JsonResponse
    {
        $actor = $this->actor($request);
        Gate::forUser($actor)->authorize('update', $rt);

        $updated = $this->regions->updateRt($actor, $rt, $request->validated(), $request);

        return ApiResponse::success(
            $this->regions->payloadRt($updated),
            message: 'RT berhasil diperbarui.',
        );
    }

    public function destroy(Request $request, Rt $rt): JsonResponse
    {
        $actor = $this->actor($request);
        Gate::forUser($actor)->authorize('delete', $rt);

        $this->regions->deleteRt($actor, $rt, $request);

        return ApiResponse::success(message: 'RT berhasil dihapus.');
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
