<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\House;
use App\Models\Household;
use App\Models\Resident;
use App\Models\ResidentDocument;
use App\Models\Role;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\StoredFile;
use App\Models\User;
use App\Models\UserRole;
use App\Services\IdentityService;
use Database\Seeders\RoleSeeder;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Fixture bersama Phase 1C: wilayah, KK, warga, akun, role, dan file privat.
 *
 * Tidak membuat data rahasia (password default hanya untuk test), dan tidak
 * pernah menyimpan plaintext NIK/KK pada kolom ciphertext.
 */
trait Phase1CFixtures
{
    protected function configureIdentityForTests(): void
    {
        config([
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'identity.encryption_key' => bin2hex(random_bytes(32)),
            'identity.hmac_key' => bin2hex(random_bytes(32)),
            'identity.key_version' => 1,
        ]);
    }

    protected function seedMvpRoles(): void
    {
        $this->seed(RoleSeeder::class);
    }

    /**
     * Berganti user dalam satu test harus mereset cache guard (terutama guard
     * RequestGuard `sanctum`) agar request berikutnya memakai user baru.
     */
    protected function actingAsUser(User $user, string $guard = 'web'): static
    {
        Auth::forgetGuards();

        return $this->actingAs($user, $guard);
    }

    protected function makeRw(string $code = 'RW01', array $overrides = []): Rw
    {
        return Rw::create(array_merge([
            'code' => $code,
            'name' => 'RW '.$code,
            'is_active' => true,
        ], $overrides))->refresh();
    }

    protected function makeRt(Rw $rw, string $number = '01', array $overrides = []): Rt
    {
        return Rt::create(array_merge([
            'rw_id' => $rw->getKey(),
            'rt_number' => $number,
            'name' => 'RT '.$number,
            'is_active' => true,
        ], $overrides))->refresh();
    }

    protected function makeHouse(Rt $rt, ?string $code = null, array $overrides = []): House
    {
        $code ??= 'H-'.Str::upper(Str::random(8));

        return House::create(array_merge([
            'rt_id' => $rt->getKey(),
            'house_code' => $code,
        ], $overrides))->refresh();
    }

    protected function makeHousehold(
        Rw $rw,
        Rt $rt,
        ?string $kkNumber = null,
        array $overrides = [],
    ): Household {
        $identity = $kkNumber !== null
            ? app(IdentityService::class)->identity($kkNumber)
            : null;

        return Household::create(array_merge([
            'rw_id' => $rw->getKey(),
            'rt_id' => $rt->getKey(),
            'kk_number_ciphertext' => $identity['ciphertext'] ?? null,
            'kk_number_hmac' => $identity['hmac'] ?? null,
            'household_status' => 'active',
        ], $overrides))->refresh();
    }

    protected function makeResident(
        Rw $rw,
        ?Household $household = null,
        ?string $nik = null,
        string $fullName = 'Warga Uji',
        array $overrides = [],
    ): Resident {
        $identity = $nik !== null
            ? app(IdentityService::class)->identity($nik)
            : null;

        return Resident::create(array_merge([
            'rw_id' => $rw->getKey(),
            'household_id' => $household?->getKey(),
            'nik_ciphertext' => $identity['ciphertext'] ?? null,
            'nik_hmac' => $identity['hmac'] ?? null,
            'full_name' => $fullName,
            'resident_status' => 'active',
            'is_household_head' => false,
        ], $overrides))->refresh();
    }

    protected function makeUser(array $overrides = []): User
    {
        $suffix = Str::lower(Str::random(10));

        return User::create(array_merge([
            'household_id' => null,
            'username' => 'user-'.$suffix,
            'email' => $suffix.'@example.test',
            'password' => 'RahasiaUji123!',
            'account_status' => User::STATUS_ACTIVE,
            'must_change_password' => false,
            'remember_token' => null,
        ], $overrides))->refresh();
    }

    protected function assignRole(
        User $user,
        string $roleCode,
        ?Rw $rw = null,
        ?Rt $rt = null,
        array $overrides = [],
    ): UserRole {
        $role = Role::query()->where('code', $roleCode)->first();

        if ($role === null) {
            $this->seedMvpRoles();
            $role = Role::query()->where('code', $roleCode)->firstOrFail();
        }

        if ($rt !== null && $rw === null) {
            $rw = Rw::query()->findOrFail($rt->rw_id);
        }

        return UserRole::create(array_merge([
            'user_id' => $user->getKey(),
            'role_id' => $role->getKey(),
            'rw_id' => in_array($roleCode, Role::RW_LEVEL_CODES, true)
                || in_array($roleCode, Role::RT_LEVEL_CODES, true)
                ? $rw?->getKey()
                : null,
            'rt_id' => $rt?->getKey(),
            'assignment_status' => UserRole::STATUS_ACTIVE,
        ], $overrides))->refresh();
    }

    protected function makeHouseholdUser(
        Rw $rw,
        Rt $rt,
        ?Household $household = null,
        array $userOverrides = [],
    ): User {
        $household ??= $this->makeHousehold($rw, $rt);

        $user = $this->makeUser(array_merge([
            'household_id' => $household->getKey(),
        ], $userOverrides));

        if (Role::query()->where('code', Role::CODE_WARGA)->exists()) {
            $this->assignRole($user, Role::CODE_WARGA);
        }

        return $user;
    }

    protected function makePdfStoredFile(
        string $classification = 'sensitive',
        array $overrides = [],
        ?User $uploader = null,
    ): array {
        $bytes = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
        $path = 'stored-files/2026/12/'.bin2hex(random_bytes(16)).'.pdf';
        Storage::disk('local')->put($path, $bytes);

        $file = StoredFile::create(array_merge([
            'disk' => 'local',
            'storage_path' => $path,
            'original_filename' => 'dokumen.pdf',
            'generated_filename' => basename($path),
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'size_bytes' => strlen($bytes),
            'sha256_hash' => hash('sha256', $bytes, true),
            'classification' => $classification,
            'uploaded_by' => $uploader?->getKey(),
        ], $overrides))->refresh();

        return [$file, $bytes];
    }

    protected function makeResidentDocument(
        Resident $resident,
        StoredFile $file,
        ?User $uploader = null,
    ): ResidentDocument {
        return ResidentDocument::create([
            'resident_id' => $resident->getKey(),
            'resident_event_id' => null,
            'document_type' => 'ktp',
            'file_id' => $file->getKey(),
            'uploaded_by' => $uploader?->getKey(),
        ])->refresh();
    }

    /**
     * Paksa query DELETE pada tabel tertentu untuk user tertentu melempar
     * exception dengan pesan rahasia (simulasi kegagalan DB di dalam transaksi).
     */
    protected function failDeleteQueriesFor(string $table, int $userId, string $secretMessage): void
    {
        DB::connection()->beforeExecuting(
            function (string $query, array $bindings) use ($table, $userId, $secretMessage): void {
                $normalized = strtolower(ltrim($query));

                if (! str_starts_with($normalized, 'delete') || ! str_contains($query, $table)) {
                    return;
                }

                foreach ($bindings as $binding) {
                    if (is_int($binding) || is_string($binding)) {
                        if ((int) $binding === $userId) {
                            throw new RuntimeException($secretMessage);
                        }
                    }
                }
            },
        );
    }

    /**
     * Serialisasi aman satu event log (termasuk exception) untuk pemindaian
     * kebocoran rahasia pada test.
     */
    protected function describeLogEvent(MessageLogged $event): string
    {
        $parts = [$event->level, (string) $event->message];

        foreach ($event->context as $key => $value) {
            if ($value instanceof Throwable) {
                $parts[] = $key.'='.$value::class.':'.$value->getMessage().'|'.(string) $value;

                continue;
            }

            if (is_scalar($value) || $value === null) {
                $parts[] = $key.'='.(string) $value;

                continue;
            }

            $encoded = json_encode($value);

            $parts[] = $key.'='.($encoded === false ? '[unencodable]' : $encoded);
        }

        return implode(' ', $parts);
    }
}
