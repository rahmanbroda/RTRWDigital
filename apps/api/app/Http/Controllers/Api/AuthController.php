<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use App\Services\AccountService;
use App\Services\AuditService;
use App\Services\AuthService;
use App\Services\KkClaimService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly AuditService $audit,
        private readonly KkClaimService $claims,
    ) {}

    public function login(LoginRequest $request): JsonResponse
    {
        $user = $this->auth->attempt(
            (string) $request->validated('identifier'),
            (string) $request->validated('password'),
            $request,
        );

        Auth::guard('web')->login($user);

        if ($request->hasSession()) {
            $request->session()->regenerate();
            $request->session()->regenerateToken();
        }

        return ApiResponse::success(
            $this->auth->loginPayload($user),
            message: 'Berhasil masuk.',
        );
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user instanceof User) {
            $this->audit->write(
                'auth.logout',
                'users',
                (int) $user->getKey(),
                $user,
                null,
                null,
                [],
                ['status' => 'logged_out'],
                $request,
            );
        }

        Auth::guard('web')->logout();
        Auth::forgetGuards();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return ApiResponse::success(null, message: 'Berhasil keluar.');
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return ApiResponse::error('Sesi tidak valid.', [], 401, 'UNAUTHENTICATED');
        }

        return ApiResponse::success($this->auth->userPayload($user));
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return ApiResponse::error('Sesi tidak valid.', [], 401, 'UNAUTHENTICATED');
        }

        $currentSessionId = $request->hasSession() ? $request->session()->getId() : null;

        $updated = $this->auth->changePassword(
            $user,
            (string) $request->validated('current_password'),
            (string) $request->validated('password'),
            $currentSessionId,
            $request,
        );

        Auth::guard('web')->setUser($updated);

        if ($request->hasSession()) {
            $request->session()->regenerate();
            $request->session()->regenerateToken();
        }

        return ApiResponse::success(
            $this->auth->userPayload($updated),
            message: 'Kata sandi berhasil diganti.',
        );
    }

    public function register(RegisterRequest $request, AccountService $accounts): JsonResponse
    {
        $result = $accounts->registerSelf((array) $request->validated(), $request);

        return ApiResponse::success(
            [
                'account' => [
                    'username' => $result['user']->username,
                    'status' => $result['user']->account_status,
                ],
                'claim' => $this->claims->payload($result['claim']),
            ],
            message: 'Pendaftaran diterima dan menunggu verifikasi pengurus RT.',
            status: 201,
        );
    }
}
