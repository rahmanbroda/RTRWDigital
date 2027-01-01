<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Population\ListResidentRequest;
use App\Http\Requests\Population\StoreResidentRequest;
use App\Http\Requests\Population\UpdateResidentRequest;
use App\Models\Household;
use App\Models\Resident;
use App\Models\User;
use App\Services\IdentityService;
use App\Services\PopulationService;
use App\Services\RegionScopeService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * CRUD warga (Phase 1D, WRG-01/02/03).
 */
class ResidentController extends Controller
{
    public function __construct(
        private readonly PopulationService $population,
        private readonly RegionScopeService $scope,
        private readonly IdentityService $identity,
    ) {}

    public function index(ListResidentRequest $request): JsonResponse
    {
        $actor = $this->actor($request);
        Gate::forUser($actor)->authorize('viewAny', Resident::class);

        $validated = $request->validated();
        $perPage = max(1, min(100, (int) ($validated['per_page'] ?? 25)));

        $query = $this->scope->visibleResidentQuery($actor)
            ->with('household')
            ->orderBy('full_name')
            ->orderBy('id');

        if (isset($validated['rt_id'])) {
            $rtId = (int) $validated['rt_id'];
            $query->whereHas('household', function ($household) use ($rtId): void {
                $household->where('rt_id', $rtId);
            });
        }

        if (isset($validated['household_id'])) {
            $query->where('household_id', (int) $validated['household_id']);
        }

        if (isset($validated['status'])) {
            $query->where('resident_status', (string) $validated['status']);
        }

        if (isset($validated['gender'])) {
            $query->where('gender', (string) $validated['gender']);
        }

        if (isset($validated['kk_number'])) {
            $hmac = $this->identity->identity((string) $validated['kk_number'])['hmac'];
            $query->whereHas('household', function ($household) use ($hmac): void {
                $household->where('kk_number_hmac', $hmac);
            });
        }

        if (isset($validated['q']) && trim((string) $validated['q']) !== '') {
            $term = '%'.addcslashes(trim((string) $validated['q']), '%_\\').'%';
            $query->where(function ($search) use ($term): void {
                $search->where('full_name', 'like', $term)
                    ->orWhere('occupation', 'like', $term)
                    ->orWhere('notes', 'like', $term);
            });
        }

        $paginator = $query->paginate($perPage);
        $payload = collect($paginator->items())
            ->map(fn (Resident $resident): array => $this->population->payloadResident($resident))
            ->all();

        return ApiResponse::success($payload, [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ]);
    }

    public function show(Request $request, Resident $resident): JsonResponse
    {
        $actor = $this->actor($request);
        Gate::forUser($actor)->authorize('view', $resident);

        $resident->load('household');

        return ApiResponse::success($this->population->payloadResident($resident));
    }

    public function store(StoreResidentRequest $request): JsonResponse
    {
        $actor = $this->actor($request);
        $validated = $request->validated();
        $householdId = (int) $validated['household_id'];

        Gate::forUser($actor)->authorize('create', [Resident::class, $householdId]);

        $household = Household::query()->findOrFail($householdId);
        $created = $this->population->createResident($actor, $household, $validated, $request);

        return ApiResponse::success(
            $this->population->payloadResident($created),
            message: 'Warga berhasil ditambahkan.',
            status: 201,
        );
    }

    public function update(UpdateResidentRequest $request, Resident $resident): JsonResponse
    {
        $actor = $this->actor($request);
        Gate::forUser($actor)->authorize('update', $resident);

        $updated = $this->population->updateResident($actor, $resident, $request->validated(), $request);

        return ApiResponse::success(
            $this->population->payloadResident($updated),
            message: 'Data warga berhasil diperbarui.',
        );
    }

    public function destroy(Request $request, Resident $resident): JsonResponse
    {
        $actor = $this->actor($request);
        Gate::forUser($actor)->authorize('delete', $resident);

        $this->population->deleteResident($actor, $resident, $request);

        return ApiResponse::success(message: 'Warga berhasil dihapus.');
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
