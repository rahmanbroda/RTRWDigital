<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Akun pengguna (tabel `users`, skema v1.5) — Phase 1A.2.1.
 *
 * - Integrasi Laravel Sanctum dipertahankan (HasApiTokens).
 * - SoftDeletes: akun dinonaktifkan/diarsipkan, bukan dihapus permanen.
 * - Kolom identitas sensitif `phone_ciphertext` + `phone_hmac` tidak memiliki
 *   accessor/mutator enkripsi di tahap ini (algoritma di Phase 1B) dan
 *   disembunyikan bersama password & remember_token dari serialisasi.
 * - Relasi balik aditif Phase 1A.4d: `periodClosingsClosed()`,
 *   `periodClosingsReopened()`, dan `reportsPublished()` (hasMany ke
 *   CashPeriodClosing/CashReport via FK ON DELETE SET NULL).
 * - Relasi balik aditif Phase 1A.3e: `notifications()` (hasMany
 *   Notification via `user_id`, FK ON DELETE RESTRICT).
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    public const STATUS_PENDING = 'pending';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUS_DISABLED = 'disabled';

    /**
     * @var list<string>
     */
    public const ACCOUNT_STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_ACTIVE,
        self::STATUS_SUSPENDED,
        self::STATUS_DISABLED,
    ];

    protected $table = 'users';

    protected $fillable = [
        'household_id',
        'username',
        'phone_ciphertext',
        'phone_hmac',
        'email',
        'email_verified_at',
        'password',
        'account_status',
        'must_change_password',
        'password_changed_at',
        'failed_login_count',
        'locked_until',
        'last_login_at',
        'remember_token',
        'created_by',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'phone_ciphertext',
        'phone_hmac',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'locked_until' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'failed_login_count' => 'integer',
        ];
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    public function userRoles(): HasMany
    {
        return $this->hasMany(UserRole::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function createdUsers(): HasMany
    {
        return $this->hasMany(self::class, 'created_by');
    }

    public function kkClaims(): HasMany
    {
        return $this->hasMany(KkClaim::class, 'user_id');
    }

    public function reviewedKkClaims(): HasMany
    {
        return $this->hasMany(KkClaim::class, 'reviewed_by');
    }

    public function officerTerms(): HasMany
    {
        return $this->hasMany(OfficerTerm::class, 'user_id');
    }

    public function storedFiles(): HasMany
    {
        return $this->hasMany(StoredFile::class, 'uploaded_by');
    }

    public function settingsUpdated(): HasMany
    {
        return $this->hasMany(Setting::class, 'updated_by');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'user_id');
    }

    public function cashAccountsCreated(): HasMany
    {
        return $this->hasMany(CashAccount::class, 'created_by');
    }

    public function dueTypesCreated(): HasMany
    {
        return $this->hasMany(DueType::class, 'created_by');
    }

    public function cashTransfersCreated(): HasMany
    {
        return $this->hasMany(CashTransfer::class, 'created_by');
    }

    public function cashTransfersSent(): HasMany
    {
        return $this->hasMany(CashTransfer::class, 'sent_by');
    }

    public function cashTransfersReceived(): HasMany
    {
        return $this->hasMany(CashTransfer::class, 'received_by');
    }

    public function cashEntriesCreated(): HasMany
    {
        return $this->hasMany(CashEntry::class, 'created_by');
    }

    public function cashEntriesApproved(): HasMany
    {
        return $this->hasMany(CashEntry::class, 'approved_by');
    }

    public function transferLogsAsActor(): HasMany
    {
        return $this->hasMany(CashTransferLog::class, 'actor_user_id');
    }

    public function periodClosingsClosed(): HasMany
    {
        return $this->hasMany(CashPeriodClosing::class, 'closed_by');
    }

    public function periodClosingsReopened(): HasMany
    {
        return $this->hasMany(CashPeriodClosing::class, 'reopened_by');
    }

    public function reportsPublished(): HasMany
    {
        return $this->hasMany(CashReport::class, 'published_by');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class, 'user_id');
    }

    public function paymentAllocationsCreated(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class, 'created_by');
    }

    public function creditLedgerEntriesCreated(): HasMany
    {
        return $this->hasMany(HouseholdCreditLedger::class, 'created_by');
    }

    /**
     * Apakah akun berstatus active dan tidak dihapus lunak?
     */
    public function isActiveAccount(): bool
    {
        return $this->deleted_at === null && $this->account_status === self::STATUS_ACTIVE;
    }

    /**
     * Query penugasan role yang sedang berlaku pada tanggal tertentu:
     * `assignment_status = active` serta `valid_from`/`valid_until` terpenuhi.
     *
     * @param  string|list<string>|null  $roleCodes
     */
    public function activeAssignmentsQuery(string|array|null $roleCodes = null, ?CarbonInterface $on = null): Builder
    {
        $query = UserRole::query()
            ->where('user_roles.user_id', $this->getKey())
            ->active($on);

        if ($roleCodes !== null) {
            $codes = is_array($roleCodes) ? $roleCodes : [$roleCodes];

            if ($codes === []) {
                return $query->whereRaw('1 = 0');
            }

            $query->forRoleCodes($codes);
        }

        return $query;
    }

    /**
     * Penugasan aktif beserta role-nya (tanpa lazy loading).
     *
     * @param  string|list<string>|null  $roleCodes
     * @return EloquentCollection<int, UserRole>
     */
    public function activeAssignments(string|array|null $roleCodes = null, ?CarbonInterface $on = null): EloquentCollection
    {
        return $this->activeAssignmentsQuery($roleCodes, $on)
            ->with('role')
            ->orderBy('user_roles.id')
            ->get();
    }

    /**
     * Kode role unik dari penugasan yang sedang berlaku.
     *
     * @return list<string>
     */
    public function roleCodes(?CarbonInterface $on = null): array
    {
        return $this->activeAssignmentsQuery(null, $on)
            ->join('roles', 'roles.id', '=', 'user_roles.role_id')
            ->orderBy('roles.code')
            ->pluck('roles.code')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Kode role tunggal HANYA bila penugasan aktif benar-benar tunggal.
     *
     * Mengembalikan null bila tidak ada penugasan atau terdapat lebih dari
     * satu penugasan (tidak pernah memilih role pertama secara otomatis).
     */
    public function roleCode(?CarbonInterface $on = null): ?string
    {
        $assignments = $this->activeAssignments(null, $on);

        if ($assignments->count() !== 1) {
            return null;
        }

        return $assignments->first()->role?->code;
    }

    /**
     * Cek apakah pengguna memiliki salah satu kode role pada penugasan aktif.
     *
     * @param  string|list<string>  $roleCodes
     */
    public function hasRole(string|array $roleCodes, ?CarbonInterface $on = null): bool
    {
        return $this->activeAssignmentsQuery($roleCodes, $on)->exists();
    }

    /**
     * Cek role yang melekat pada RT tertentu (scope rt_id harus sama).
     *
     * @param  string|list<string>  $roleCodes
     */
    public function hasRoleInRt(string|array $roleCodes, ?int $rtId, ?CarbonInterface $on = null): bool
    {
        if ($rtId === null || $rtId <= 0) {
            return false;
        }

        return $this->activeAssignmentsQuery($roleCodes, $on)
            ->where('user_roles.rt_id', $rtId)
            ->exists();
    }

    /**
     * Cek role tingkat RW pada RW tertentu (scope rt_id harus NULL).
     *
     * @param  string|list<string>  $roleCodes
     */
    public function hasRoleInRw(string|array $roleCodes, ?int $rwId, ?CarbonInterface $on = null): bool
    {
        if ($rwId === null || $rwId <= 0) {
            return false;
        }

        return $this->activeAssignmentsQuery($roleCodes, $on)
            ->where('user_roles.rw_id', $rwId)
            ->whereNull('user_roles.rt_id')
            ->exists();
    }

    /**
     * ID RT tunggal dari penugasan aktif (opsional difilter kode role).
     * Mengembalikan null bila tidak ada atau ambigu (lebih dari satu RT).
     */
    public function rtId(?string $roleCode = null, ?CarbonInterface $on = null): ?int
    {
        $values = $this->activeAssignmentsQuery($roleCode, $on)
            ->whereNotNull('user_roles.rt_id')
            ->pluck('user_roles.rt_id')
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values();

        return $values->count() === 1 ? $values->first() : null;
    }

    /**
     * ID RW tunggal dari penugasan aktif (opsional difilter kode role).
     * Mengembalikan null bila tidak ada atau ambigu (lebih dari satu RW).
     */
    public function rwId(?string $roleCode = null, ?CarbonInterface $on = null): ?int
    {
        $values = $this->activeAssignmentsQuery($roleCode, $on)
            ->whereNotNull('user_roles.rw_id')
            ->pluck('user_roles.rw_id')
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values();

        return $values->count() === 1 ? $values->first() : null;
    }
}
