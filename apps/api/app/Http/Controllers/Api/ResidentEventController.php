<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Population\CreateHouseholdEventRequest;
use App\Http\Requests\Population\ListEventRequest;
use App\Models\Household;
use App\Models\Resident;
use App\Models\ResidentEvent;
use App\Models\User;
use App\Services\RegionScopeService;
use App\Services\ResidentEventService;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Peristiwa warga (Phase 1D, WRG-06/07/08): histori baca dan pencatatan.
 *
 * Peristiwa tidak dapat diubah/dihapus; tidak ada endpoint update/delete.
 */
class ResidentEventController extends Controller
{
    public function __construct(
        private readonly ResidentEventService $events,
        private readonly RegionScopeService $scope,
    ) {}

    public function index(ListEventRequest $request): JsonResponse
    {
        $actor = $this->actor($request);
        Gate::forUser($actor)->authorize('viewAny', ResidentEvent::class);

        $validated = $request->validated();
        $query = $this->scope->visibleEventQuery($actor)
            ->with(['resident', 'destinationRt', 'recorder']);

        if (isset($validated['resident_id'])) {
            $query->where('resident_id', (int) $validated['resident_id']);
        }

        if (isset($validated['event_type'])) {
            $query->where('event_type', (string) $validated['event_type']);
        }

        return $this->paginated($query, $validated, fn (ResidentEvent $event): array => $this->events->payload($event));
    }

    public function indexForHousehold(ListEventRequest $request, Household $household): JsonResponse
    {
        $actor = $this->actor($request);
        Gate::forUser($actor)->authorize('viewHousehold', [ResidentEvent::class, $household]);

        $validated = $request->validated();
        $query = ResidentEvent::query()
            ->whereHas('resident', function ($resident) use ($household): void {
                $resident->where('household_id', $household->getKey());
            })
            ->with(['resident', 'destinationRt', 'recorder']);

        if (isset($validated['event_type'])) {
            $query->where('event_type', (string) $validated['event_type']);
        }

        if (isset($validated['resident_id'])) {
            $query->where('resident_id', (int) $validated['resident_id']);
        }

        return $this->paginated($query, $validated, fn (ResidentEvent $event): array => $this->events->payload($event));
    }

    public function indexForResident(ListEventRequest $request, Resident $resident): JsonResponse
    {
        $actor = $this->actor($request);
        Gate::forUser($actor)->authorize('viewAny', [ResidentEvent::class, $resident]);

        $validated = $request->validated();
        $query = ResidentEvent::query()
            ->where('resident_id', $resident->getKey())
            ->with(['resident', 'destinationRt', 'recorder']);

        if (isset($validated['event_type'])) {
            $query->where('event_type', (string) $validated['event_type']);
        }

        return $this->paginated($query, $validated, fn (ResidentEvent $event): array => $this->events->payload($event));
    }

    public function store(CreateHouseholdEventRequest $request, Household $household): JsonResponse
    {
        $actor = $this->actor($request);
        Gate::forUser($actor)->authorize('createInHousehold', [ResidentEvent::class, $household]);

        $event = $this->events->create($actor, $household, $request->validated(), $request);

        return ApiResponse::success(
            $this->events->payload($event),
            message: 'Peristiwa warga berhasil dicatat.',
            status: 201,
        );
    }

    public function show(Request $request, ResidentEvent $residentEvent): JsonResponse
    {
        $actor = $this->actor($request);
        Gate::forUser($actor)->authorize('view', $residentEvent);

        return ApiResponse::success($this->events->payload($residentEvent));
    }

    /**
     * @param  Builder<ResidentEvent>  $query
     * @param  array<string, mixed>  $validated
     * @param  callable(ResidentEvent): array<string, mixed>  $mapper
     */
    private function paginated($query, array $validated, callable $mapper): JsonResponse
    {
        $perPage = max(1, min(100, (int) ($validated['per_page'] ?? 25)));

        $paginator = $query
            ->orderByDesc('event_date')
            ->orderByDesc('id')
            ->paginate($perPage);

        $payload = collect($paginator->items())
            ->map($mapper)
            ->all();

        return ApiResponse::success($payload, [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ]);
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
