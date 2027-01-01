<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Population\ListHouseholdRequest;
use App\Http\Requests\Population\StoreHouseholdRequest;
use App\Http\Requests\Population\UpdateHouseholdRequest;
use App\Models\Household;
use App\Models\Rt;
use App\Models\User;
use App\Services\IdentityService;
use App\Services\PopulationService;
use App\Services\RegionScopeService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * CRUD KK (Phase 1D, WRG-01/03).
 */
class HouseholdController extends Controller
{
    public function __construct(
        private readonly PopulationService $population,
        private readonly RegionScopeService $scope,
        private readonly IdentityService $identity,
    ) {}

    public function index(ListHouseholdRequest $request): JsonResponse
    {
        $actor = $this->actor($request);
        Gate::forUser($actor)->authorize('viewAny', Household::class);

        $validated = $request->validated();
        $perPage = max(1, min(100, (int) ($validated['per_page'] ?? 25)));

        $query = $this->scope->visibleHouseholdQuery($actor)
            ->with('headResident')
            ->withCount('residents')
            ->orderByDesc('id');

        if (isset($validated['rt_id'])) {
            $query->where('rt_id', (int) $validated['rt_id']);
        }

        if (isset($validated['status'])) {
            $query->where('household_status', (string) $validated['status']);
        }

        if (isset($validated['kk_number'])) {
            $hmac = $this->identity->identity((string) $validated['kk_number'])['hmac'];
            $query->where('kk_number_hmac', $hmac);
        }

        if (isset($validated['q']) && trim((string) $validated['q']) !== '') {
            $term = '%'.addcslashes(trim((string) $validated['q']), '%_\\').'%';
            $query->where(function ($search) use ($term): void {
                $search->whereHas('headResident', function ($head) use ($term): void {
                    $head->where('full_name', 'like', $term);
                })->orWhere('address_override', 'like', $term)
                    ->orWhere('notes', 'like', $term)
                    ->orWhereHas('house', function ($house) use ($term): void {
                        $house->where('house_code', 'like', $term)
                            ->orWhere('street_name', 'like', $term);
                    });
            });
        }

        $paginator = $query->paginate($perPage);
        $payload = collect($paginator->items())
            ->map(fn (Household $household): array => $this->population->payloadHousehold($household))
            ->all();

        return ApiResponse::success($payload, [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ]);
    }

    public function show(Request $request, Household $household): JsonResponse
    {
        $actor = $this->actor($request);
        Gate::forUser($actor)->authorize('view', $household);

        $household->load('headResident')->loadCount('residents');

        return ApiResponse::success($this->population->payloadHousehold($household));
    }

    public function store(StoreHouseholdRequest $request): JsonResponse
    {
        $actor = $this->actor($request);
        $validated = $request->validated();
        $rtId = (int) $validated['rt_id'];

        Gate::forUser($actor)->authorize('create', [Household::class, $rtId]);

        $rt = Rt::query()->findOrFail($rtId);
        $created = $this->population->createHousehold($actor, $rt, $validated, $request);

        return ApiResponse::success(
            $this->population->payloadHousehold($created),
            message: 'KK berhasil ditambahkan.',
            status: 201,
        );
    }

    public function update(UpdateHouseholdRequest $request, Household $household): JsonResponse
    {
        $actor = $this->actor($request);
        Gate::forUser($actor)->authorize('manage', $household);

        $updated = $this->population->updateHousehold($actor, $household, $request->validated(), $request);

        return ApiResponse::success(
            $this->population->payloadHousehold($updated),
            message: 'KK berhasil diperbarui.',
        );
    }

    public function destroy(Request $request, Household $household): JsonResponse
    {
        $actor = $this->actor($request);
        Gate::forUser($actor)->authorize('delete', $household);

        $this->population->deleteHousehold($actor, $household, $request);

        return ApiResponse::success(message: 'KK berhasil dihapus.');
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
