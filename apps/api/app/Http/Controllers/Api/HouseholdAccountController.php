<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\CreateHouseholdAccountRequest;
use App\Models\Household;
use App\Models\User;
use App\Services\AccountService;
use App\Services\AuthService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class HouseholdAccountController extends Controller
{
    public function __construct(
        private readonly AccountService $accounts,
        private readonly AuthService $auth,
    ) {}

    public function store(CreateHouseholdAccountRequest $request, Household $household): JsonResponse
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(401);
        }

        Gate::forUser($actor)->authorize('createAccount', $household);

        $result = $this->accounts->createAssistedAccount($actor, $household, $request->validated(), $request);

        return ApiResponse::success(
            [
                'account' => $this->auth->userPayload($result['user']),
                'temporaryPassword' => $result['temporary_password'],
            ],
            message: 'Akun KK berhasil dibuat. Kata sandi sementara hanya ditampilkan sekali.',
            status: 201,
        );
    }
}
