<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Region\ListHouseRequest;
use App\Http\Requests\Region\StoreHouseRequest;
use App\Http\Requests\Region\UpdateHouseRequest;
use App\Models\House;
use App\Models\Rt;
use App\Models\User;
use App\Services\RegionScopeService;
use App\Services\RegionService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * CRUD rumah per RT (Phase 1D, WRG-01).
 */
class HouseController extends Controller
{
    public function __construct(
        private readonly RegionService $regions,
        private readonly RegionScopeService $scope,
    ) {}

    public function index(ListHouseRequest $request): JsonResponse
    {
        $actor = $this->actor($request);
        Gate::forUser($actor)->authorize('viewAny', House::class);

        $validated = $request->validated();
        $perPage = max(1, min(100, (int) ($validated['per_page'] ?? 25)));

        $query = $this->scope->visibleHouseQuery($actor)
            ->withCount('households')
            ->orderBy('rt_id')
            ->orderBy('house_code')
            ->orderBy('id');

        if (isset($validated['rt_id'])) {
            $query->where('rt_id', (int) $validated['rt_id']);
        }

        if (isset($validated['occupancy_status'])) {
            $query->where('occupancy_status', (string) $validated['occupancy_status']);
        }

        if (isset($validated['q']) && trim((string) $validated['q']) !== '') {
            $term = '%'.addcslashes(trim((string) $validated['q']), '%_\\').'%';
            $query->where(function ($search) use ($term): void {
                $search->where('house_code', 'like', $term)
                    ->orWhere('street_name', 'like', $term)
                    ->orWhere('house_number', 'like', $term)
                    ->orWhere('block_name', 'like', $term)
                    ->orWhere('address_detail', 'like', $term);
            });
        }

        $paginator = $query->paginate($perPage);
        $payload = collect($paginator->items())
            ->map(fn (House $house): array => $this->regions->payloadHouse($house))
            ->all();

        return ApiResponse::success($payload, [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ]);
    }

    public function show(Request $request, House $house): JsonResponse
    {
        $actor = $this->actor($request);
        Gate::forUser($actor)->authorize('view', $house);

        $house->loadCount('households');

        return ApiResponse::success($this->regions->payloadHouse($house));
    }

    public function store(StoreHouseRequest $request): JsonResponse
    {
        $actor = $this->actor($request);
        $validated = $request->validated();
        $rtId = (int) $validated['rt_id'];

        Gate::forUser($actor)->authorize('create', [House::class, $rtId]);

        $rt = Rt::query()->findOrFail($rtId);
        $created = $this->regions->createHouse($actor, $rt, $validated, $request);

        return ApiResponse::success(
            $this->regions->payloadHouse($created),
            message: 'Rumah berhasil ditambahkan.',
            status: 201,
        );
    }

    public function update(UpdateHouseRequest $request, House $house): JsonResponse
    {
        $actor = $this->actor($request);
        Gate::forUser($actor)->authorize('update', $house);

        $updated = $this->regions->updateHouse($actor, $house, $request->validated(), $request);

        return ApiResponse::success(
            $this->regions->payloadHouse($updated),
            message: 'Rumah berhasil diperbarui.',
        );
    }

    public function destroy(Request $request, House $house): JsonResponse
    {
        $actor = $this->actor($request);
        Gate::forUser($actor)->authorize('delete', $house);

        $this->regions->deleteHouse($actor, $house, $request);

        return ApiResponse::success(message: 'Rumah berhasil dihapus.');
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
