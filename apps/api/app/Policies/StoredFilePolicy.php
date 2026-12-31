<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\CashAccount;
use App\Models\CashEntry;
use App\Models\CashReport;
use App\Models\CashTransfer;
use App\Models\Household;
use App\Models\OfficerTerm;
use App\Models\OrganizationPosition;
use App\Models\Payment;
use App\Models\Resident;
use App\Models\ResidentDocument;
use App\Models\Role;
use App\Models\Rt;
use App\Models\Rw;
use App\Models\StoredFile;
use App\Models\User;

/**
 * Policy unduhan file privat (Phase 1C).
 *
 * Fail-closed berlapis:
 * 1. Metadata wajib valid: disk `local`, path acak `stored-files/YYYY/MM/<32hex>.<ext>`,
 *    ekstensi/MIME konsisten, ukuran wajar, klasifikasi dikenal, tidak soft-deleted.
 * 2. File wajib direferensikan TEPAT SATU entitas pemakai melalui relasi yang
 *    ada di skema (rws, resident_documents, officer_terms, cash_transfers,
 *    cash_entries, cash_reports, payments). Orphan/ambigu ditolak.
 * 3. Akses mengikuti PRD 6.3: pemilik/KK sendiri atau pengurus berwenang pada
 *    scope RT/RW yang melekat dan masih aktif (valid_from/valid_until).
 * 4. Hanya klasifikasi `public` yang boleh membuka akses tanpa pemeriksaan
 *    role/scope pada entitas yang memang boleh publik (laporan RW terbit).
 *    `internal`, `personal`, dan `sensitive` selalu wajib lolos pemeriksaan
 *    pemilik/role/scope RT-RW.
 */
class StoredFilePolicy
{
    private const DISK = 'local';

    private const PATH_PATTERN = '/^stored-files\/\d{4}\/\d{2}\/[0-9a-f]{32}\.(pdf|jpg|png|webp)$/D';

    private const GENERATED_FILENAME_PATTERN = '/^[0-9a-f]{32}\.(pdf|jpg|png|webp)$/D';

    /**
     * Ekstensi kanonik yang dihasilkan StoredFileService => MIME yang terdeteksi dari isi.
     *
     * @var array<string, string>
     */
    private const EXTENSION_MIME = [
        'pdf' => 'application/pdf',
        'jpg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
    ];

    /**
     * @var list<string>
     */
    private const CLASSIFICATIONS = ['public', 'internal', 'personal', 'sensitive'];

    /**
     * @var list<string>
     */
    private const CASH_TRANSFER_STATUSES = ['draft', 'sent', 'received', 'rejected', 'cancelled'];

    /**
     * @var list<string>
     */
    private const CASH_ENTRY_STATUSES = ['draft', 'pending_approval', 'posted', 'reversed', 'void'];

    /**
     * @var list<string>
     */
    private const CASH_REPORT_STATUSES = ['draft', 'published', 'archived'];

    /**
     * @var list<string>
     */
    private const PAYMENT_STATUSES = ['pending_verification', 'verified', 'rejected', 'reversed'];

    public function download(User $user, StoredFile $storedFile): bool
    {
        if (! $user->isActiveAccount()) {
            return false;
        }

        if (! $this->metadataIsValid($storedFile)) {
            return false;
        }

        $reference = $this->resolveSingleReference($storedFile);

        if ($reference === null) {
            return false;
        }

        [$type, $entity] = $reference;

        return match ($type) {
            'rw_logo' => $this->canViewRwLogo($user, $entity, $storedFile),
            'resident_document' => $this->canViewResidentDocument($user, $entity),
            'officer_photo' => $this->canViewOfficerPhoto($user, $entity, $storedFile),
            'cash_transfer' => $this->canViewCashTransfer($user, $entity),
            'cash_entry' => $this->canViewCashEntry($user, $entity),
            'cash_report' => $this->canViewCashReport($user, $entity, $storedFile),
            'payment' => $this->canViewPayment($user, $entity),
            default => false,
        };
    }

    private function metadataIsValid(StoredFile $file): bool
    {
        if ($file->getKey() === null || $file->deleted_at !== null) {
            return false;
        }

        if ($file->disk !== self::DISK) {
            return false;
        }

        $path = $file->storage_path;
        $generated = $file->generated_filename;
        $extension = $file->extension;
        $mime = $file->mime_type;
        $classification = $file->classification;
        $original = $file->original_filename;

        if (! is_string($path) || ! preg_match(self::PATH_PATTERN, $path, $pathMatch)) {
            return false;
        }

        if (! is_string($generated) || ! preg_match(self::GENERATED_FILENAME_PATTERN, $generated, $genMatch)) {
            return false;
        }

        if (basename($path) !== $generated) {
            return false;
        }

        if (! is_string($extension) || ! is_string($mime)) {
            return false;
        }

        $pathExtension = strtolower($pathMatch[1]);
        $generatedExtension = strtolower($genMatch[1]);
        $extension = strtolower($extension);

        if ($extension === '' || $extension !== $pathExtension || $extension !== $generatedExtension) {
            return false;
        }

        $expectedMime = self::EXTENSION_MIME[$extension] ?? null;

        if ($expectedMime === null || strtolower($mime) !== $expectedMime) {
            return false;
        }

        if (! is_string($classification) || ! in_array($classification, self::CLASSIFICATIONS, true)) {
            return false;
        }

        if (! is_string($original)) {
            return false;
        }

        $original = trim($original);

        if (
            $original === ''
            || $original === '.'
            || $original === '..'
            || mb_strlen($original, 'UTF-8') > 255
            || str_contains($original, '/')
            || str_contains($original, '\\')
            || preg_match('/[\x00-\x1F\x7F]/', $original) === 1
        ) {
            return false;
        }

        $size = $file->size_bytes;

        if (! is_int($size) || $size <= 0) {
            return false;
        }

        $maxBytes = $expectedMime === 'application/pdf'
            ? (int) config('filesystems.private_uploads.max_pdf_bytes', 5 * 1024 * 1024)
            : (int) config('filesystems.private_uploads.max_image_bytes', 2 * 1024 * 1024);

        if ($maxBytes > 0 && $size > $maxBytes) {
            return false;
        }

        if ($file->sha256_hash !== null && (! is_string($file->sha256_hash) || strlen($file->sha256_hash) !== 32)) {
            return false;
        }

        return true;
    }

    /**
     * Resolusi relasi pemakai. Hanya tepat satu referensi dari tabel yang
     * memiliki FK ke stored_files yang diizinkan; nol atau lebih dari satu ditolak.
     *
     * @return array{0: string, 1: mixed}|null
     */
    private function resolveSingleReference(StoredFile $file): ?array
    {
        $id = $file->getKey();

        $sources = [
            'rw_logo' => [Rw::class, 'logo_file_id'],
            'resident_document' => [ResidentDocument::class, 'file_id'],
            'officer_photo' => [OfficerTerm::class, 'photo_file_id'],
            'cash_transfer' => [CashTransfer::class, 'proof_file_id'],
            'cash_entry' => [CashEntry::class, 'attachment_file_id'],
            'cash_report' => [CashReport::class, 'pdf_file_id'],
            'payment' => [Payment::class, 'proof_file_id'],
        ];

        $found = null;

        foreach ($sources as $type => [$modelClass, $column]) {
            $rows = $modelClass::query()->where($column, $id)->get();

            foreach ($rows as $row) {
                if ($found !== null) {
                    return null;
                }

                $found = [$type, $row];
            }
        }

        return $found;
    }

    private function isUploader(User $user, StoredFile $file): bool
    {
        return $file->uploaded_by !== null && (int) $file->uploaded_by === (int) $user->getKey();
    }

    private function canViewRwLogo(User $user, mixed $rw, StoredFile $file): bool
    {
        if (! $rw instanceof Rw) {
            return false;
        }

        if ((int) $rw->getKey() <= 0) {
            return false;
        }

        $classification = (string) $file->classification;

        // Hanya logo berklasifikasi public yang terbuka untuk semua akun aktif.
        // Klasifikasi internal tetap wajib melewati pemeriksaan peran/scope.
        if ($classification === 'public') {
            return true;
        }

        if ($this->isUploader($user, $file)) {
            return true;
        }

        return $this->hasRwRole($user, [Role::CODE_KETUA_RW, Role::CODE_SEKRETARIS_RW], (int) $rw->getKey());
    }

    private function canViewResidentDocument(User $user, mixed $document): bool
    {
        if (! $document instanceof ResidentDocument) {
            return false;
        }

        $resident = Resident::withTrashed()->find($document->resident_id);

        if ($resident === null || $resident->trashed()) {
            return false;
        }

        $rwId = (int) $resident->rw_id;

        if ($rwId <= 0 || ! Rw::query()->whereKey($rwId)->exists()) {
            return false;
        }

        $rtId = null;

        if ($resident->household_id !== null) {
            $household = Household::withTrashed()->find($resident->household_id);

            if ($household === null || $household->trashed() || (int) $household->rw_id !== $rwId) {
                return false;
            }

            $rt = Rt::query()->find($household->rt_id);

            if ($rt === null || (int) $rt->rw_id !== $rwId) {
                return false;
            }

            $rtId = (int) $rt->getKey();

            // Pemilik data: akun utama KK yang sama.
            if ($user->household_id !== null && (int) $user->household_id === (int) $household->getKey()) {
                return true;
            }
        }

        if ($this->hasRwRole($user, [Role::CODE_KETUA_RW, Role::CODE_SEKRETARIS_RW], $rwId)) {
            return true;
        }

        if ($rtId === null) {
            return false;
        }

        return $this->hasRtRole(
            $user,
            [Role::CODE_KETUA_RT, Role::CODE_SEKRETARIS_RT, Role::CODE_BENDAHARA_RT],
            $rtId,
        );
    }

    private function canViewOfficerPhoto(User $user, mixed $term, StoredFile $file): bool
    {
        if (! $term instanceof OfficerTerm) {
            return false;
        }

        $position = OrganizationPosition::query()->find($term->position_id);

        if ($position === null) {
            return false;
        }

        $rwId = (int) $position->rw_id;

        if ($rwId <= 0 || ! Rw::query()->whereKey($rwId)->exists()) {
            return false;
        }

        $rtId = null;

        if ($position->scope_type === 'rw') {
            if ($position->rt_id !== null) {
                return false;
            }
        } elseif ($position->scope_type === 'rt') {
            if ($position->rt_id === null) {
                return false;
            }

            $rt = Rt::query()->find($position->rt_id);

            if ($rt === null || (int) $rt->rw_id !== $rwId) {
                return false;
            }

            $rtId = (int) $rt->getKey();
        } else {
            return false;
        }

        $classification = (string) $file->classification;

        // Hanya foto berklasifikasi public yang terbuka untuk semua akun aktif.
        // Klasifikasi internal tetap wajib melewati pemeriksaan peran/scope.
        if ($classification === 'public') {
            return true;
        }

        if ($term->user_id !== null && (int) $term->user_id === (int) $user->getKey()) {
            return true;
        }

        if ($this->isUploader($user, $file)) {
            return true;
        }

        if ($this->hasRwRole($user, [Role::CODE_KETUA_RW, Role::CODE_SEKRETARIS_RW], $rwId)) {
            return true;
        }

        return $rtId !== null && $this->hasRtRole(
            $user,
            [Role::CODE_KETUA_RT, Role::CODE_SEKRETARIS_RT],
            $rtId,
        );
    }

    private function canViewCashTransfer(User $user, mixed $transfer): bool
    {
        if (! $transfer instanceof CashTransfer) {
            return false;
        }

        $rwId = (int) $transfer->rw_id;

        if ($rwId <= 0 || ! Rw::query()->whereKey($rwId)->exists()) {
            return false;
        }

        if (! in_array((string) $transfer->status, self::CASH_TRANSFER_STATUSES, true)) {
            return false;
        }

        if ((int) $transfer->source_cash_account_id === (int) $transfer->destination_cash_account_id) {
            return false;
        }

        $source = CashAccount::query()->find($transfer->source_cash_account_id);
        $destination = CashAccount::query()->find($transfer->destination_cash_account_id);

        $sourceScope = $this->resolveCashAccountScope($source);
        $destinationScope = $this->resolveCashAccountScope($destination);

        if ($sourceScope === null || $destinationScope === null) {
            return false;
        }

        if ($sourceScope['rw'] !== $rwId || $destinationScope['rw'] !== $rwId) {
            return false;
        }

        if ($this->hasRwRole($user, [Role::CODE_KETUA_RW, Role::CODE_BENDAHARA_RW], $rwId)) {
            return true;
        }

        $rtIds = [];

        if ($sourceScope['rt'] !== null) {
            $rtIds[] = $sourceScope['rt'];
        }

        if ($destinationScope['rt'] !== null) {
            $rtIds[] = $destinationScope['rt'];
        }

        foreach (array_unique($rtIds) as $rtId) {
            if ($this->hasRtRole(
                $user,
                [Role::CODE_KETUA_RT, Role::CODE_SEKRETARIS_RT, Role::CODE_BENDAHARA_RT],
                $rtId,
            )) {
                return true;
            }
        }

        return false;
    }

    private function canViewCashEntry(User $user, mixed $entry): bool
    {
        if (! $entry instanceof CashEntry) {
            return false;
        }

        if (! in_array((string) $entry->status, self::CASH_ENTRY_STATUSES, true)) {
            return false;
        }

        $account = CashAccount::query()->find($entry->cash_account_id);
        $scope = $this->resolveCashAccountScope($account);

        if ($scope === null) {
            return false;
        }

        if ($scope['rt'] === null) {
            // Kas RW: Ketua RW dan Bendahara RW.
            return $this->hasRwRole($user, [Role::CODE_KETUA_RW, Role::CODE_BENDAHARA_RW], $scope['rw']);
        }

        // Kas RT: Ketua RW (pengawasan) dan Bendahara RW (rekonsiliasi baca-saja),
        // atau pengurus RT pada RT yang sama.
        if ($this->hasRwRole($user, [Role::CODE_KETUA_RW, Role::CODE_BENDAHARA_RW], $scope['rw'])) {
            return true;
        }

        return $this->hasRtRole(
            $user,
            [Role::CODE_KETUA_RT, Role::CODE_SEKRETARIS_RT, Role::CODE_BENDAHARA_RT],
            $scope['rt'],
        );
    }

    private function canViewCashReport(User $user, mixed $report, StoredFile $file): bool
    {
        if (! $report instanceof CashReport) {
            return false;
        }

        if (! in_array((string) $report->report_status, self::CASH_REPORT_STATUSES, true)) {
            return false;
        }

        $account = CashAccount::query()->find($report->cash_account_id);
        $scope = $this->resolveCashAccountScope($account);

        if ($scope === null) {
            return false;
        }

        $classification = (string) $file->classification;

        // Hanya rekap Kas RW terpublikasi berklasifikasi public yang boleh
        // diakses tanpa pemeriksaan role/scope. Rekap Kas RT tidak pernah
        // dipublikasikan pada MVP; klasifikasi internal tetap wajib lolos
        // pemeriksaan role/scope di bawah.
        if (
            $report->report_status === 'published'
            && $scope['rt'] === null
            && $classification === 'public'
        ) {
            return true;
        }

        if ($scope['rt'] === null) {
            return $this->hasRwRole(
                $user,
                [Role::CODE_KETUA_RW, Role::CODE_SEKRETARIS_RW, Role::CODE_BENDAHARA_RW],
                $scope['rw'],
            );
        }

        if ($this->hasRwRole($user, [Role::CODE_KETUA_RW, Role::CODE_BENDAHARA_RW], $scope['rw'])) {
            return true;
        }

        return $this->hasRtRole(
            $user,
            [Role::CODE_KETUA_RT, Role::CODE_BENDAHARA_RT],
            $scope['rt'],
        );
    }

    private function canViewPayment(User $user, mixed $payment): bool
    {
        if (! $payment instanceof Payment) {
            return false;
        }

        if (! in_array((string) $payment->status, self::PAYMENT_STATUSES, true)) {
            return false;
        }

        $rwId = (int) $payment->rw_id;

        if ($rwId <= 0 || ! Rw::query()->whereKey($rwId)->exists()) {
            return false;
        }

        $household = Household::withTrashed()->find($payment->household_id);

        if ($household === null || $household->trashed() || (int) $household->rw_id !== $rwId) {
            return false;
        }

        $rt = Rt::query()->find($household->rt_id);

        if ($rt === null || (int) $rt->rw_id !== $rwId) {
            return false;
        }

        $account = CashAccount::query()->find($payment->cash_account_id);
        $scope = $this->resolveCashAccountScope($account);

        if ($scope === null || $scope['rw'] !== $rwId) {
            return false;
        }

        $isOwner = ($user->household_id !== null && (int) $user->household_id === (int) $household->getKey())
            || ($payment->payer_user_id !== null && (int) $payment->payer_user_id === (int) $user->getKey());

        if ($isOwner) {
            return true;
        }

        if ($this->hasRwRole($user, [Role::CODE_KETUA_RW, Role::CODE_BENDAHARA_RW], $rwId)) {
            return true;
        }

        return $this->hasRtRole(
            $user,
            [Role::CODE_KETUA_RT, Role::CODE_BENDAHARA_RT],
            (int) $rt->getKey(),
        );
    }

    /**
     * @return array{rw: int, rt: int|null}|null
     */
    private function resolveCashAccountScope(?CashAccount $account): ?array
    {
        if ($account === null) {
            return null;
        }

        $rwId = (int) $account->rw_id;

        if ($rwId <= 0 || ! Rw::query()->whereKey($rwId)->exists()) {
            return null;
        }

        if ($account->scope_type === 'rw') {
            return $account->rt_id === null ? ['rw' => $rwId, 'rt' => null] : null;
        }

        if ($account->scope_type === 'rt') {
            if ($account->rt_id === null) {
                return null;
            }

            $rt = Rt::query()->find($account->rt_id);

            if ($rt === null || (int) $rt->rw_id !== $rwId) {
                return null;
            }

            return ['rw' => $rwId, 'rt' => (int) $rt->getKey()];
        }

        return null;
    }

    /**
     * Role tingkat RW harus aktif pada tanggal hari ini, berlingkup RW tersebut,
     * dan bukan penugasan tingkat RT.
     *
     * @param  string|list<string>  $roleCodes
     */
    private function hasRwRole(User $user, string|array $roleCodes, int $rwId): bool
    {
        if ($rwId <= 0) {
            return false;
        }

        return $user->activeAssignmentsQuery($roleCodes)
            ->where('user_roles.rw_id', $rwId)
            ->whereNull('user_roles.rt_id')
            ->exists();
    }

    /**
     * Role tingkat RT harus aktif, melekat pada RT tersebut, dan rw_id penugasan
     * cocok dengan RW milik RT (fail-closed terhadap data scope tidak konsisten).
     *
     * @param  string|list<string>  $roleCodes
     */
    private function hasRtRole(User $user, string|array $roleCodes, int $rtId): bool
    {
        if ($rtId <= 0) {
            return false;
        }

        $rt = Rt::query()->find($rtId);

        if ($rt === null) {
            return false;
        }

        return $user->activeAssignmentsQuery($roleCodes)
            ->where('user_roles.rt_id', $rtId)
            ->where('user_roles.rw_id', (int) $rt->rw_id)
            ->exists();
    }
}
