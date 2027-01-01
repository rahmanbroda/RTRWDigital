<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Resident;
use App\Models\ResidentDocument;
use App\Models\ResidentEvent;
use App\Models\Rt;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Dokumen warga privat (WRG-06/07/08) melalui StoredFileService.
 *
 * File fisik hanya disimpan di disk privat `local` dan hanya dapat diunduh
 * melalui endpoint berotorisasi (`StoredFilePolicy`). Metadata dokumen
 * mencatat tipe, tanggal, relasi peristiwa, dan pengunggah tanpa ever
 * mengekspos ciphertext/HMAC/identitas mentah.
 */
class ResidentDocumentService
{
    public function __construct(
        private readonly StoredFileService $storedFiles,
        private readonly AuditService $audit,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function payload(ResidentDocument $document): array
    {
        $document->loadMissing('file');

        return [
            'id' => (int) $document->getKey(),
            'residentId' => (int) $document->resident_id,
            'residentEventId' => $document->resident_event_id !== null ? (int) $document->resident_event_id : null,
            'documentType' => $document->document_type,
            'documentDate' => $document->document_date?->toDateString(),
            'notes' => $document->notes,
            'uploadedBy' => $document->uploaded_by !== null ? (int) $document->uploaded_by : null,
            'createdAt' => $document->created_at?->toIso8601String(),
            'fileId' => (int) $document->file_id,
            'mimeType' => $document->file?->mime_type,
            'sizeBytes' => $document->file?->size_bytes !== null ? (int) $document->file->size_bytes : null,
            'downloadUrl' => '/api/v1/stored-files/'.$document->file_id.'/download',
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function upload(
        User $actor,
        Resident $resident,
        UploadedFile $file,
        array $data,
        Request $request,
    ): ResidentDocument {
        $residentFresh = Resident::query()->whereKey($resident->getKey())->first();

        if ($residentFresh === null) {
            throw ApiException::unprocessable('Warga tidak ditemukan.');
        }

        if ($residentFresh->trashed()) {
            throw ApiException::unprocessable('Warga sudah dihapus.');
        }

        $residentFresh->loadMissing('household');
        $household = $residentFresh->household;

        $rwId = (int) $residentFresh->rw_id;
        $rtId = null;

        if ($household !== null) {
            if ((int) $household->rw_id !== $rwId) {
                throw ApiException::unprocessable(
                    'Data warga tidak konsisten dengan wilayah RW.',
                    ['rw_id' => ['RW KK tidak sesuai dengan warga.']],
                    'INCONSISTENT_SCOPE',
                );
            }

            $rt = Rt::query()
                ->whereKey($household->rt_id)
                ->where('rw_id', $rwId)
                ->first();

            if ($rt === null) {
                throw ApiException::unprocessable(
                    'Data warga tidak konsisten dengan wilayah RT/RW.',
                    ['rt_id' => ['RT KK tidak berada pada RW yang sama.']],
                    'INCONSISTENT_SCOPE',
                );
            }

            $rtId = (int) $rt->getKey();
        }

        $eventId = isset($data['resident_event_id']) && $data['resident_event_id'] !== null
            ? (int) $data['resident_event_id']
            : null;

        if ($eventId !== null) {
            $event = ResidentEvent::query()->whereKey($eventId)->first();

            if ($event === null || (int) $event->resident_id !== (int) $residentFresh->getKey()) {
                throw ValidationException::withMessages([
                    'resident_event_id' => ['Peristiwa warga tidak sesuai dengan warga ini.'],
                ]);
            }
        }

        $stored = $this->storedFiles->store($file, $actor, 'sensitive');

        try {
            $document = DB::transaction(function () use ($actor, $residentFresh, $stored, $eventId, $data, $request, $rwId, $rtId): ResidentDocument {
                $document = ResidentDocument::create([
                    'resident_id' => $residentFresh->getKey(),
                    'resident_event_id' => $eventId,
                    'document_type' => (string) $data['document_type'],
                    'file_id' => $stored->getKey(),
                    'document_date' => isset($data['document_date']) && $data['document_date'] !== null
                        ? (string) $data['document_date']
                        : null,
                    'notes' => $this->nullableString($data['notes'] ?? null),
                    'uploaded_by' => $actor->getKey(),
                ]);

                $this->audit->write(
                    'resident_document.uploaded',
                    'resident_documents',
                    (int) $document->getKey(),
                    $actor,
                    $rwId,
                    $rtId,
                    [],
                    [
                        'resident_id' => (int) $residentFresh->getKey(),
                        'resident_event_id' => $eventId,
                        'document_type' => $document->document_type,
                        'file_id' => (int) $stored->getKey(),
                    ],
                    $request,
                );

                return $document;
            });
        } catch (Throwable $e) {
            $this->cleanupStoredFile($stored);

            throw $e;
        }

        return $document->refresh()->load('file');
    }

    private function cleanupStoredFile(StoredFile $stored): void
    {
        try {
            if (is_string($stored->storage_path) && $stored->storage_path !== '') {
                Storage::disk(StoredFileService::DISK)->delete($stored->storage_path);
            }

            $stored->forceDelete();
        } catch (Throwable) {
            // Best effort: metadata/fisik yatim tidak boleh menutupi error asli.
        }
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
