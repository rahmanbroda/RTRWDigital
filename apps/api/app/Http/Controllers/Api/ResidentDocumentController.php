<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Population\ListResidentDocumentRequest;
use App\Http\Requests\Population\UploadResidentDocumentRequest;
use App\Models\Resident;
use App\Models\ResidentDocument;
use App\Models\User;
use App\Services\ResidentDocumentService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Dokumen warga privat (Phase 1D).
 *
 * Metadata didaftar/diunggah lewat endpoint ini; unduhan file hanya lewat
 * `/api/v1/stored-files/{storedFile}/download` dengan `StoredFilePolicy`.
 */
class ResidentDocumentController extends Controller
{
    public function __construct(private readonly ResidentDocumentService $documents) {}

    public function index(ListResidentDocumentRequest $request, Resident $resident): JsonResponse
    {
        $actor = $this->actor($request);
        Gate::forUser($actor)->authorize('viewAny', [ResidentDocument::class, $resident]);

        $validated = $request->validated();
        $perPage = max(1, min(100, (int) ($validated['per_page'] ?? 25)));

        $paginator = ResidentDocument::query()
            ->where('resident_id', $resident->getKey())
            ->with('file')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        $payload = collect($paginator->items())
            ->map(fn (ResidentDocument $document): array => $this->documents->payload($document))
            ->all();

        return ApiResponse::success($payload, [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ]);
    }

    public function store(UploadResidentDocumentRequest $request, Resident $resident): JsonResponse
    {
        $actor = $this->actor($request);
        Gate::forUser($actor)->authorize('create', [ResidentDocument::class, $resident]);

        $file = $request->file('file');

        if (! $file instanceof UploadedFile) {
            throw ValidationException::withMessages([
                'file' => ['Berkas dokumen wajib diunggah.'],
            ]);
        }

        $document = $this->documents->upload($actor, $resident, $file, $request->validated(), $request);

        return ApiResponse::success(
            $this->documents->payload($document),
            message: 'Dokumen warga berhasil diunggah.',
            status: 201,
        );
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
