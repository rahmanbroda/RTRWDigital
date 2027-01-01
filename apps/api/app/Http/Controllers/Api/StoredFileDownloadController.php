<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\StoredFile;
use App\Services\StoredFileService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Endpoint unduh file privat (Phase 1B/1C).
 *
 * Wajib terautentikasi (auth:sanctum), akun active, dan wajib ganti sandi
 * sudah selesai; diotorisasi oleh StoredFilePolicy berdasarkan metadata file,
 * relasi entitas pemakai, klasifikasi, kepemilikan, serta scope RT/RW.
 * Kegagalan policy selalu fail-closed (403).
 */
class StoredFileDownloadController extends Controller
{
    public function __construct(private readonly StoredFileService $storedFiles) {}

    public function __invoke(Request $request, StoredFile $storedFile): StreamedResponse
    {
        $user = $request->user();

        if ($user === null) {
            abort(401);
        }

        Gate::forUser($user)->authorize('download', $storedFile);

        return $this->storedFiles->downloadResponse($storedFile);
    }
}
