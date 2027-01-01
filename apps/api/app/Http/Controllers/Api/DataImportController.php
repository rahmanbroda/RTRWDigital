<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Import\ListDataImportRequest;
use App\Http\Requests\Import\ListImportRowsRequest;
use App\Http\Requests\Import\UploadDataImportRequest;
use App\Models\DataImportBatch;
use App\Models\DataImportRow;
use App\Models\Rt;
use App\Models\User;
use App\Services\DataImportService;
use App\Services\RegionScopeService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Impor data warga bertahap CSV/XLSX (Phase 1D, WRG-04):
 * unggah -> validasi -> pratinjau baris -> komit.
 */
class DataImportController extends Controller
{
    public function __construct(
        private readonly DataImportService $imports,
        private readonly RegionScopeService $scope,
    ) {}

    public function index(ListDataImportRequest $request): JsonResponse
    {
        $actor = $this->actor($request);
        Gate::forUser($actor)->authorize('viewAny', DataImportBatch::class);

        $validated = $request->validated();
        $perPage = max(1, min(100, (int) ($validated['per_page'] ?? 25)));

        $query = $this->scope->visibleImportBatchQuery($actor)
            ->with(['rt', 'creator'])
            ->orderByDesc('id');

        if (isset($validated['status'])) {
            $query->where('status', (string) $validated['status']);
        }

        if (isset($validated['import_type'])) {
            $query->where('import_type', (string) $validated['import_type']);
        }

        if (isset($validated['rt_id'])) {
            $query->where('rt_id', (int) $validated['rt_id']);
        }

        $paginator = $query->paginate($perPage);
        $payload = collect($paginator->items())
            ->map(fn (DataImportBatch $batch): array => $this->imports->batchPayload($batch))
            ->all();

        return ApiResponse::success($payload, [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ]);
    }

    public function show(Request $request, DataImportBatch $batch): JsonResponse
    {
        $actor = $this->actor($request);
        Gate::forUser($actor)->authorize('view', $batch);

        return ApiResponse::success($this->imports->batchPayload($batch));
    }

    public function store(UploadDataImportRequest $request): JsonResponse
    {
        $actor = $this->actor($request);
        $validated = $request->validated();
        $rtId = (int) $validated['rt_id'];

        Gate::forUser($actor)->authorize('create', [DataImportBatch::class, $rtId]);

        $file = $request->file('file');

        if (! $file instanceof UploadedFile) {
            throw ValidationException::withMessages([
                'file' => ['Berkas impor wajib diunggah.'],
            ]);
        }

        $rt = Rt::query()->findOrFail($rtId);
        $batch = $this->imports->upload($actor, $rt, (string) $validated['import_type'], $file, $request);

        return ApiResponse::success(
            $this->imports->batchPayload($batch),
            message: 'Berkas impor berhasil diunggah. Jalankan validasi untuk melihat pratinjau.',
            status: 201,
        );
    }

    public function rows(ListImportRowsRequest $request, DataImportBatch $batch): JsonResponse
    {
        $actor = $this->actor($request);
        Gate::forUser($actor)->authorize('view', $batch);

        $validated = $request->validated();
        $perPage = max(1, min(100, (int) ($validated['per_page'] ?? 25)));

        $query = DataImportRow::query()
            ->where('batch_id', $batch->getKey())
            ->orderBy('row_number');

        if (isset($validated['status'])) {
            $query->where('validation_status', (string) $validated['status']);
        }

        $paginator = $query->paginate($perPage);
        $payload = collect($paginator->items())
            ->map(fn (DataImportRow $row): array => $this->imports->rowPayload($row))
            ->all();

        return ApiResponse::success($payload, [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ]);
    }

    public function validateBatch(Request $request, DataImportBatch $batch): JsonResponse
    {
        $actor = $this->actor($request);
        Gate::forUser($actor)->authorize('validateBatch', $batch);

        $updated = $this->imports->validateBatch($actor, $batch, $request);

        return ApiResponse::success(
            $this->imports->batchPayload($updated),
            message: 'Validasi batch impor selesai.',
        );
    }

    public function commit(Request $request, DataImportBatch $batch): JsonResponse
    {
        $actor = $this->actor($request);
        Gate::forUser($actor)->authorize('commit', $batch);

        $updated = $this->imports->commit($actor, $batch, $request);

        return ApiResponse::success(
            $this->imports->batchPayload($updated),
            message: 'Impor baris valid berhasil dikomit.',
        );
    }

    public function cancel(Request $request, DataImportBatch $batch): JsonResponse
    {
        $actor = $this->actor($request);
        Gate::forUser($actor)->authorize('cancel', $batch);

        $updated = $this->imports->cancel($actor, $batch, $request);

        return ApiResponse::success(
            $this->imports->batchPayload($updated),
            message: 'Batch impor dibatalkan.',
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
