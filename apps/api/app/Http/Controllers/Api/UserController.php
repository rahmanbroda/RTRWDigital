<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use App\Services\AccountService;
use App\Services\AuthService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class UserController extends Controller
{
    public function __construct(
        private readonly AccountService $accounts,
        private readonly AuthService $auth,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        Gate::forUser($actor)->authorize('viewAny', User::class);

        $perPage = max(1, min(100, (int) $request->query('per_page', 25)));
        $rwAdminIds = $this->assignmentScopeIds($actor, [
            Role::CODE_KETUA_RW,
            Role::CODE_SEKRETARIS_RW,
        ], 'rw');
        $rtAdminIds = $this->assignmentScopeIds($actor, [
            Role::CODE_KETUA_RT,
            Role::CODE_SEKRETARIS_RT,
        ], 'rt');
        $ketuaRwIds = $this->assignmentScopeIds($actor, [Role::CODE_KETUA_RW], 'rw');

        $query = User::query()
            ->with('userRoles.role')
            ->where(function ($scope) use ($actor, $rwAdminIds, $rtAdminIds, $ketuaRwIds): void {
                $scope->whereKey($actor->getKey());

                if ($rwAdminIds !== [] || $rtAdminIds !== []) {
                    $scope->orWhereHas('household', function ($householdQuery) use ($rwAdminIds, $rtAdminIds): void {
                        $householdQuery->where(function ($wilayah) use ($rwAdminIds, $rtAdminIds): void {
                            if ($rwAdminIds !== []) {
                                $wilayah->whereIn('rw_id', $rwAdminIds);
                            }

                            if ($rtAdminIds !== []) {
                                $rwAdminIds === [] ? $wilayah->whereIn('rt_id', $rtAdminIds) : $wilayah->orWhereIn('rt_id', $rtAdminIds);
                            }
                        });
                    });
                }

                // Akun pengurus (tanpa KK) hanya terlihat oleh Ketua RW pada RW scope-nya.
                if ($ketuaRwIds !== []) {
                    $scope->orWhere(function ($officer) use ($ketuaRwIds): void {
                        $officer->whereNull('household_id')
                            ->whereHas('userRoles', function ($assignment) use ($ketuaRwIds): void {
                                $assignment->active()->whereIn('rw_id', $ketuaRwIds);
                            });
                    });
                }
            })
            ->orderBy('id');

        $paginator = $query->paginate($perPage);
        $payload = collect($paginator->items())
            ->map(fn (User $user): array => $this->accountPayload($user))
            ->all();

        return ApiResponse::success($payload, [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ]);
    }

    public function resetPassword(Request $request, User $user): JsonResponse
    {
        $actor = $this->actor($request);
        Gate::forUser($actor)->authorize('resetPassword', $user);

        $result = $this->accounts->resetPassword($actor, $user, $request);

        return ApiResponse::success(
            [
                'account' => $this->accountPayload($result['user']),
                'temporaryPassword' => $result['temporary_password'],
            ],
            message: 'Kata sandi sementara berhasil dibuat dan sesi lama diakhiri. Tampilkan sekali kepada pemilik akun.',
        );
    }

    /**
     * @param  list<string>  $roleCodes
     * @return list<int>
     */
    private function assignmentScopeIds(User $actor, array $roleCodes, string $column): array
    {
        $dbColumn = $column === 'rw' ? 'rw_id' : 'rt_id';

        $query = $actor->activeAssignmentsQuery($roleCodes)
            ->whereNotNull('user_roles.'.$dbColumn);

        if ($column === 'rw') {
            $query->whereNull('user_roles.rt_id');
        }

        return $query->pluck('user_roles.'.$dbColumn)
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function accountPayload(User $user): array
    {
        $base = $this->auth->userPayload($user);

        $base['accountStatus'] = $user->account_status;

        return $base;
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
