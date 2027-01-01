<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Role;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\User;
use App\Models\UserRole;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Pengelolaan penugasan role + scope wilayah (PRD 6.2–6.3).
 *
 * - Hanya 7 role MVP yang sah; `petugas_keamanan` selalu ditolak.
 * - Validasi relasi scope: role RW -> rw_id wajib, rt_id NULL; role RT ->
 *   rt_id wajib dan rw_id harus sama dengan rw milik RT; warga -> scope NULL.
 * - Deduplikasi manual query (unique index MySQL dengan kolom nullable tidak
 *   menolak seluruh duplikat) di dalam transaksi + row lock user.
 * - Unique constraint database tetap menjadi perlindungan terakhir.
 */
class RoleAssignmentService
{
    public function __construct(private readonly AuditService $audit) {}

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException|ApiException
     */
    public function assign(User $actor, User $target, array $data, Request $request): UserRole
    {
        $validated = Validator::make($data, [
            'role_code' => ['required', 'string', 'max:50'],
            'rw_id' => ['nullable', 'integer', 'min:1'],
            'rt_id' => ['nullable', 'integer', 'min:1'],
            'valid_from' => ['nullable', 'date_format:Y-m-d'],
            'valid_until' => ['nullable', 'date_format:Y-m-d'],
        ], [
            'role_code.required' => 'Kode role wajib diisi.',
            'valid_from.date_format' => 'Tanggal mulai harus berformat YYYY-MM-DD.',
            'valid_until.date_format' => 'Tanggal selesai harus berformat YYYY-MM-DD.',
        ])->validate();

        $role = Role::query()->where('code', $validated['role_code'])->first();

        if ($role === null || ! in_array($role->code, Role::MVP_CODES, true)) {
            throw ValidationException::withMessages([
                'role_code' => ['Role tidak dikenal atau tidak diizinkan pada MVP.'],
            ]);
        }

        [$rwId, $rtId] = $this->resolveScope(
            $role,
            isset($validated['rw_id']) ? (int) $validated['rw_id'] : null,
            isset($validated['rt_id']) ? (int) $validated['rt_id'] : null,
        );

        $validFrom = isset($validated['valid_from']) ? $this->parseDate((string) $validated['valid_from'], 'valid_from') : null;
        $validUntil = isset($validated['valid_until']) ? $this->parseDate((string) $validated['valid_until'], 'valid_until') : null;

        if ($validFrom !== null && $validUntil !== null && $validUntil < $validFrom) {
            throw ValidationException::withMessages([
                'valid_until' => ['Tanggal selesai tidak boleh sebelum tanggal mulai.'],
            ]);
        }

        return DB::transaction(function () use ($actor, $target, $role, $rwId, $rtId, $validFrom, $validUntil, $request): UserRole {
            $lockedTarget = User::query()->whereKey($target->getKey())->lockForUpdate()->first();

            if ($lockedTarget === null || ! $lockedTarget->isActiveAccount()) {
                throw ValidationException::withMessages([
                    'user' => ['Akun target tidak ditemukan atau tidak aktif.'],
                ]);
            }

            $this->assertNoDuplicateActiveAssignment($lockedTarget, $role, $rwId, $rtId);

            try {
                $assignment = UserRole::create([
                    'user_id' => $lockedTarget->getKey(),
                    'role_id' => $role->getKey(),
                    'rw_id' => $rwId,
                    'rt_id' => $rtId,
                    'valid_from' => $validFrom,
                    'valid_until' => $validUntil,
                    'assignment_status' => UserRole::STATUS_ACTIVE,
                    'assigned_by' => $actor->getKey(),
                ]);
            } catch (QueryException $e) {
                if ($this->isDuplicateKey($e)) {
                    throw ValidationException::withMessages([
                        'role_code' => ['Pengguna sudah memiliki penugasan role aktif dengan scope yang sama.'],
                    ]);
                }

                throw $e;
            }

            $this->audit->write(
                'role.assigned',
                'user_roles',
                (int) $assignment->getKey(),
                $actor,
                $rwId,
                $rtId,
                [],
                [
                    'user_id' => (int) $lockedTarget->getKey(),
                    'role_code' => $role->code,
                    'scope' => ['rw_id' => $rwId, 'rt_id' => $rtId],
                    'valid_from' => $validFrom,
                    'valid_until' => $validUntil,
                ],
                $request,
            );

            return $assignment->load('role');
        });
    }

    public function revoke(User $actor, User $target, UserRole $assignment, Request $request): UserRole
    {
        if ((int) $assignment->user_id !== (int) $target->getKey()) {
            throw ApiException::unprocessable('Penugasan role tidak sesuai dengan pengguna target.');
        }

        return DB::transaction(function () use ($actor, $target, $assignment, $request): UserRole {
            User::query()->whereKey($target->getKey())->lockForUpdate()->first();

            $locked = UserRole::query()->whereKey($assignment->getKey())->lockForUpdate()->first();

            if ($locked === null) {
                throw ApiException::unprocessable('Penugasan role tidak ditemukan.');
            }

            if ($locked->assignment_status === UserRole::STATUS_REVOKED) {
                return $locked->load('role');
            }

            $locked->forceFill(['assignment_status' => UserRole::STATUS_REVOKED])->save();

            $this->audit->write(
                'role.revoked',
                'user_roles',
                (int) $locked->getKey(),
                $actor,
                $locked->rw_id !== null ? (int) $locked->rw_id : null,
                $locked->rt_id !== null ? (int) $locked->rt_id : null,
                ['assignment_status' => UserRole::STATUS_ACTIVE],
                [
                    'user_id' => (int) $locked->user_id,
                    'role_id' => (int) $locked->role_id,
                    'assignment_status' => UserRole::STATUS_REVOKED,
                ],
                $request,
            );

            return $locked->load('role');
        });
    }

    /**
     * Hook internal (pembuatan akun bantuan / persetujuan klaim) untuk
     * memastikan role `warga` aktif pada akun tanpa membuat duplikat.
     */
    public function ensureWargaRole(User $target, ?User $assignedBy = null): UserRole
    {
        $role = Role::query()->firstOrCreate(
            ['code' => Role::CODE_WARGA],
            ['name' => 'Warga', 'description' => 'Akun utama rumah tangga/KK', 'is_system' => true],
        );

        if (! in_array($role->code, Role::MVP_CODES, true)) {
            throw new InvalidArgumentException('Role warga tidak valid.');
        }

        $existing = $this->findActiveAssignment($target, $role, null, null);

        if ($existing !== null) {
            return $existing->load('role');
        }

        try {
            return UserRole::create([
                'user_id' => $target->getKey(),
                'role_id' => $role->getKey(),
                'rw_id' => null,
                'rt_id' => null,
                'assignment_status' => UserRole::STATUS_ACTIVE,
                'assigned_by' => $assignedBy?->getKey(),
            ])->load('role');
        } catch (QueryException $e) {
            if (! $this->isDuplicateKey($e)) {
                throw $e;
            }

            $existing = $this->findActiveAssignment($target, $role, null, null);

            if ($existing === null) {
                throw $e;
            }

            return $existing->load('role');
        }
    }

    /**
     * @return array{0: int|null, 1: int|null}
     */
    private function resolveScope(Role $role, ?int $rwId, ?int $rtId): array
    {
        if (in_array($role->code, Role::RT_LEVEL_CODES, true)) {
            if ($rtId === null) {
                throw ValidationException::withMessages([
                    'rt_id' => ['Role tingkat RT wajib memiliki RT.'],
                ]);
            }

            $rt = Rt::query()->find($rtId);

            if ($rt === null) {
                throw ValidationException::withMessages([
                    'rt_id' => ['RT tidak ditemukan.'],
                ]);
            }

            if ($rwId !== null && (int) $rt->rw_id !== $rwId) {
                throw ValidationException::withMessages([
                    'rw_id' => ['RW tidak sesuai dengan wilayah RT.'],
                ]);
            }

            return [(int) $rt->rw_id, (int) $rt->getKey()];
        }

        if (in_array($role->code, Role::RW_LEVEL_CODES, true)) {
            if ($rwId === null) {
                throw ValidationException::withMessages([
                    'rw_id' => ['Role tingkat RW wajib memiliki RW.'],
                ]);
            }

            if ($rtId !== null) {
                throw ValidationException::withMessages([
                    'rt_id' => ['Role tingkat RW tidak boleh memiliki scope RT.'],
                ]);
            }

            if (! Rw::query()->whereKey($rwId)->exists()) {
                throw ValidationException::withMessages([
                    'rw_id' => ['RW tidak ditemukan.'],
                ]);
            }

            return [$rwId, null];
        }

        // warga: scope wilayah mengikuti KK yang tertaut, bukan user_roles.
        if ($rwId !== null || $rtId !== null) {
            throw ValidationException::withMessages([
                'rw_id' => ['Role warga tidak memakai scope wilayah pada penugasan.'],
            ]);
        }

        return [null, null];
    }

    private function assertNoDuplicateActiveAssignment(User $target, Role $role, ?int $rwId, ?int $rtId): void
    {
        if ($this->findActiveAssignment($target, $role, $rwId, $rtId) !== null) {
            throw ValidationException::withMessages([
                'role_code' => ['Pengguna sudah memiliki penugasan role aktif dengan scope yang sama.'],
            ]);
        }
    }

    private function findActiveAssignment(User $target, Role $role, ?int $rwId, ?int $rtId): ?UserRole
    {
        $query = UserRole::query()
            ->where('user_id', $target->getKey())
            ->where('role_id', $role->getKey())
            ->where('assignment_status', UserRole::STATUS_ACTIVE);

        if ($rwId === null) {
            $query->whereNull('rw_id');
        } else {
            $query->where('rw_id', $rwId);
        }

        if ($rtId === null) {
            $query->whereNull('rt_id');
        } else {
            $query->where('rt_id', $rtId);
        }

        return $query->first();
    }

    private function parseDate(string $value, string $field): string
    {
        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);

            if ($date === false) {
                throw new \RuntimeException('Invalid date');
            }

            return $date->toDateString();
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                $field => ['Format tanggal tidak valid.'],
            ]);
        }
    }

    private function isDuplicateKey(QueryException $e): bool
    {
        return (string) $e->getCode() === '23000';
    }
}
