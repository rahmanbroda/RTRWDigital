<?php

namespace App\Models;

use Database\Factories\UserFactory;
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
}
