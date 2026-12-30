# API CONVENTIONS — RT/RW DIGITAL

Berlaku untuk seluruh endpoint Laravel REST API (`apps/api`). Sumber: PRD §11, ADR-0001.

## 1. Versioning & Prefix

| Path | Keterangan |
|---|---|
| `/api/health` | Health check publik (PRD SYS-07) — tanpa versioning |
| `/api/v1/*` | Semua endpoint bisnis versi 1 (didaftarkan di `routes/api_v1.php`) |
| `/sanctum/csrf-cookie` | Endpoint bawaan Sanctum untuk CSRF cookie SPA |
| `/install/*` | Hanya route installer (Phase 1), terkunci 404/403 setelah instalasi |

Perubahan breaking pada kontrak → naikkan versi (`/api/v2`), bukan mengubah v1.

## 2. Amplop Respons

Sukses (dari `App\Support\ApiResponse::success()`):

```json
{
  "success": true,
  "message": "OK",
  "data": { },
  "meta": { }
}
```

Gagal (dari `ApiResponse::error()` atau exception handler Laravel):

```json
{
  "success": false,
  "message": "Pesan untuk pengguna (Bahasa Indonesia)",
  "errors": { "field": ["Pesan validasi"] },
  "code": "OPSIONAL_KODE_DOMAIN"
}
```

Catatan Phase 0: error bawaan Laravel (401/403/404/422/500) dirender JSON oleh
`shouldRenderJsonWhen(api/*)` dengan bentuk standar Laravel `{ message, errors? }`.
Penyatuan penuh ke amplop `success:false` dilakukan di Phase 1 saat handler exception
API kustom dibuat. Klien frontend (`ApiError`) sudah menangani kedua bentuk.

## 3. Kode Status HTTP

| Kode | Pemakaian |
|---|---|
| 200 | Sukses (GET/PUT/PATCH/DELETE) |
| 201 | Resource dibuat (POST) |
| 204 | Sukses tanpa body (opsional; default tetap 200 + amplop) |
| 400 | Permintaan tidak valid secara umum |
| 401 | Belum terautentikasi |
| 403 | Tidak berwenang (Policy) |
| 404 | Tidak ditemukan / installer terkunci |
| 409 | Konflik state (mis. transisi status tidak sah) |
| 422 | Validasi gagal (FormRequest) — `errors` berisi map field |
| 429 | Rate limit (login, dsb.) |
| 500 | Kesalahan server (pesan generik di produksi) |

## 4. Pagination, Filter, Sort

- Pagination default **25** per halaman (PRD §11). Metadata mengikuti Laravel paginator:
  `meta: { current_page, last_page, per_page, total }` (tipe `PaginationMeta` di FE).
- Parameter: `?page=2&per_page=25` (per_page dibatasi, mis. maks. 100).
- Filter & sort **whitelist** per endpoint; field tidak dikenal → 422.
- Contoh: `GET /api/v1/articles?type=umkm&sort=-published_at&page=1`.

## 5. Request ID & Logging

- Header `X-Request-ID` dikembalikan di setiap respons API (`AssignRequestId` di grup API).
- Jika klien mengirim `X-Request-ID` dengan format aman `[A-Za-z0-9._-]{8,100}` → dipakai;
  selain itu dibuat UUID baru.
- Request ID otomatis masuk konteks `Log` (grep log lebih mudah).
- Jangan pernah mencatat password, token, NIK/KK plaintext, atau isi berkas ke log.

## 6. Autentikasi & Otorisasi

- Sanctum SPA cookie/session (satu top-level domain). Tidak ada Bearer token untuk MVP.
- Alur: `GET /sanctum/csrf-cookie` → `POST /api/v1/auth/login` → cookie sesi + XSRF-TOKEN;
  frontend `apiFetch()` otomatis mengirim `credentials: include` dan header `X-XSRF-TOKEN`.
- Backend: middleware stateful Sanctum diaktifkan lewat `$middleware->statefulApi()` di
  `apps/api/bootstrap/app.php` (cara Laravel 13). Frontend: `fetchCsrfCookie()`
  (`apps/web/src/lib/api/client.ts`) dipanggil sekali sebelum login (Phase 1) agar cookie
  `XSRF-TOKEN` tersedia sebelum request POST.
- Otorisasi per endpoint: Laravel Policy/Gate (role + scope RT/RW + kepemilikan).
  Frontend hanya menyembunyikan menu (UX); bukan kontrol keamanan.
- Endpoint unduh file privat Phase 1B: `GET /api/v1/stored-files/{id}/download`
  (`auth:sanctum`; `StoredFilePolicy` masih default-deny sampai aturan Phase 1C tersedia —
  tanpa sesi 401, terautentikasi belum berwenang 403; tidak ada URL publik langsung).
- Rate limit: login 5 percobaan gagal / 15 menit per akun (+ IP bila perlu), endpoint
  sensitif lain (register, upload, ekspor) dibatasi saat implementasinya dibuat.

## 7. Validasi

- Semua validasi input di backend memakai FormRequest.
- Pesan error berbahasa Indonesia, dekat dengan nama field (`errors.nama`).
- Upload file: validasi MIME dari konten, ekstensi, ukuran (gambar ≤2MB, PDF ≤5MB default).

## 8. Domain Kesalahan (contoh format `code`)

| `code` | Arti |
|---|---|
| `AUTH_FAILED` | Kredensial salah / akun terkunci |
| `MUST_CHANGE_PASSWORD` | Wajib ganti kata sandi sebelum lanjut (AUT-04) |
| `KK_ALREADY_CLAIMED` | KK sudah punya akun utama / klaim aktif |
| `RT_SCOPE_FORBIDDEN` | Akses lintas RT ditolak |
| `CASH_ACCOUNT_SCOPE` | Akun kas tidak sesuai scope/RT |
| `TRANSFER_STATE_INVALID` | Transisi status transfer tidak sah |
| `LETTER_SLOT_INCOMPLETE` | Slot lampiran wajib belum lengkap |
| `DECISION_DOCUMENT_REQUIRED` | Keputusan bansos butuh nomor/tanggal dokumen |

(Diperluas saat implementasi tiap modul; didokumentasikan di sini, bukan ditebak di FE.)

## 9. Kontrak Frontend

- Tipe amplop & error: `apps/web/src/lib/api/contracts.ts` (harus sama dengan `ApiResponse`).
- Akses API hanya lewat `apps/web/src/services/*` → `apps/web/src/lib/api/client.ts`.
- Versi API baru → tambah file/tipe terpisah, jangan memodifikasi tipe v1 yang sedang dipakai.
