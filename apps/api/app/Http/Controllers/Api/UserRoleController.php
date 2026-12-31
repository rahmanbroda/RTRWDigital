<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\AssignRoleRequest;
use App\Models\Rt;
use App\Models\User;
use App\Models\UserRole;
use App\Services\RoleAssignmentService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class UserRoleController extends Controller
{
    public function __construct(private readonly RoleAssignmentService $roles) {}

    public function store(AssignRoleRequest $request, User $user): JsonResponse
    {
        $actor = $this->actor($request);
        $validated = $request->validated();

        $scopeRwId = isset($validated['rw_id']) ? (int) $validated['rw_id'] : null;

        if ($scopeRwId === null && isset($validated['rt_id'])) {
            $rt = Rt::query()->find((int) $validated['rt_id']);
            $scopeRwId = $rt !== null ? (int) $rt->rw_id : null;
        }

        Gate::forUser($actor)->authorize('assignRole', [$user, $scopeRwId]);

        $assignment = $this->roles->assign($actor, $user, $validated, $request);

        return ApiResponse::success(
            $this->assignmentPayload($assignment),
            message: 'Role berhasil ditambahkan.',
            status: 201,
        );
    }

    public function destroy(Request $request, User $user, UserRole $userRole): JsonResponse
    {
        $actor = $this->actor($request);

        Gate::forUser($actor)->authorize('revokeRole', [$user, $userRole]);

        $assignment = $this->roles->revoke($actor, $user, $userRole, $request);

        return ApiResponse::success(
            $this->assignmentPayload($assignment),
            message: 'Role berhasil dicabut.',
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function assignmentPayload(UserRole $assignment): array
    {
        $assignment->loadMissing('role');

        return [
            'id' => (int) $assignment->getKey(),
            'userId' => (int) $assignment->user_id,
            'role' => [
                'code' => $assignment->role?->code,
                'name' => $assignment->role?->name,
            ],
            'scope' => [
                'rwId' => $assignment->rw_id !== null ? (int) $assignment->rw_id : null,
                'rtId' => $assignment->rt_id !== null ? (int) $assignment->rt_id : null,
            ],
            'validFrom' => $assignment->valid_from?->toDateString(),
            'validUntil' => $assignment->valid_until?->toDateString(),
            'assignmentStatus' => $assignment->assignment_status,
        ];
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
