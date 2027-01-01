<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\KkClaim\ListKkClaimRequest;
use App\Http\Requests\KkClaim\ReviewKkClaimRequest;
use App\Http\Requests\KkClaim\UpdateKkClaimRequest;
use App\Models\KkClaim;
use App\Models\User;
use App\Services\KkClaimService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class KkClaimController extends Controller
{
    public function __construct(private readonly KkClaimService $claims) {}

    public function index(ListKkClaimRequest $request): JsonResponse
    {
        $actor = $this->actor($request);
        Gate::forUser($actor)->authorize('viewAny', KkClaim::class);

        $validated = $request->validated();
        $perPage = isset($validated['per_page']) ? (int) $validated['per_page'] : 25;
        $perPage = max(1, min(100, $perPage));

        $query = $this->claims->visibleQuery($actor)
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if (isset($validated['status'])) {
            $query->where('status', (string) $validated['status']);
        }

        $paginator = $query->paginate($perPage);
        $payload = collect($paginator->items())
            ->map(fn (KkClaim $claim): array => $this->claims->payload($claim))
            ->all();

        return ApiResponse::success($payload, [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ]);
    }

    public function show(Request $request, KkClaim $kkClaim): JsonResponse
    {
        $actor = $this->actor($request);
        Gate::forUser($actor)->authorize('view', $kkClaim);

        return ApiResponse::success($this->claims->payload($kkClaim));
    }

    public function update(UpdateKkClaimRequest $request, KkClaim $kkClaim): JsonResponse
    {
        $actor = $this->actor($request);
        Gate::forUser($actor)->authorize('update', $kkClaim);

        $updated = $this->claims->revise($actor, $kkClaim, $request->validated(), $request);

        return ApiResponse::success(
            $this->claims->payload($updated),
            message: 'Klaim KK berhasil diperbarui dan menunggu verifikasi ulang.',
        );
    }

    public function withdraw(Request $request, KkClaim $kkClaim): JsonResponse
    {
        $actor = $this->actor($request);
        Gate::forUser($actor)->authorize('withdraw', $kkClaim);

        $updated = $this->claims->withdraw($actor, $kkClaim, $request);

        return ApiResponse::success(
            $this->claims->payload($updated),
            message: 'Klaim KK ditarik.',
        );
    }

    public function review(ReviewKkClaimRequest $request, KkClaim $kkClaim): JsonResponse
    {
        $actor = $this->actor($request);
        Gate::forUser($actor)->authorize('review', $kkClaim);

        $updated = $this->claims->review($actor, $kkClaim, $request->validated(), $request);

        $message = match ($updated->status) {
            KkClaim::STATUS_APPROVED => 'Klaim KK disetujui.',
            KkClaim::STATUS_REJECTED => 'Klaim KK ditolak.',
            default => 'Klaim KK dikembalikan untuk revisi.',
        };

        return ApiResponse::success($this->claims->payload($updated), message: $message);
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
