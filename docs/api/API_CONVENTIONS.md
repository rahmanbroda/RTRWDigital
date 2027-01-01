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

Catatan Phase 1C: seluruh error pada rute `api/*` dirender ke amplop `success:false`
lewat handler exception di `apps/api/bootstrap/app.php` (termasuk `ApiException`,
validasi 422, autentikasi 401, otorisasi/akses 403, dan 404) dengan `code` domain;
`meta` hanya disertakan bila ada. Klien frontend (`ApiError`) menangani amplop ini.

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

- Sanctum SPA cookie/session (satu top-level domain). Tidak ada Bearer token/PAT untuk SPA.
- Alur: `GET /sanctum/csrf-cookie` → `POST /api/v1/auth/login` (body `identifier` = username
  atau nomor HP, `password`) → cookie sesi + `XSRF-TOKEN`; `apiFetch()` otomatis mengirim
  `credentials: include` dan header `X-XSRF-TOKEN` (mengambil cookie CSRF lebih dulu bila
  belum ada). Sesi diregenerasi saat login; logout mengakhiri sesi + token dan mengosongkan
  cookie. Password/token/NIK/KK tidak boleh disimpan di localStorage.
- Endpoint publik: `POST /api/v1/auth/login`, `POST /api/v1/auth/register` (membuat akun
  `pending` + klaim KK `pending`; tidak ada akun aktif/KK permanen sampai disetujui Ketua RT).
- Endpoint terautentikasi (`auth:sanctum` + middleware `account.active`):
  `GET /api/v1/auth/me`, `POST /api/v1/auth/logout`, `POST /api/v1/auth/change-password`
  (body `current_password`, `password`, `password_confirmation`). Ketiganya tetap boleh
  diakses saat `must_change_password = true`.
- Gate wajib ganti kata sandi (AUT-04): middleware `password.changed` membungkus endpoint
  lain; selama `must_change_password = true` request ditolak `403 MUST_CHANGE_PASSWORD`.
  Setelah ganti sandi berhasil, `password_changed_at` diisi, flag dihapus, dan sesi lain
  diakhiri.
- Endpoint ter-scope (butuh `account.active` + `password.changed`):
  - Klaim KK: `GET /api/v1/kk-claims` (filter `status`, pagination), `GET /api/v1/kk-claims/{id}`,
    `PATCH /api/v1/kk-claims/{id}` (revisi pemilik saat `needs_revision`),
    `POST /api/v1/kk-claims/{id}/withdraw`, `POST /api/v1/kk-claims/{id}/review`
    (Ketua RT pada RT tujuan; body `action` = `approve`/`reject`/`needs_revision`,
    `review_notes` wajib untuk reject/needs_revision).
  - Akun & role: `GET /api/v1/users`, `POST /api/v1/users/{user}/reset-password`,
    `POST /api/v1/users/{user}/roles`, `DELETE /api/v1/users/{user}/roles/{userRole}`,
    `POST /api/v1/households/{household}/account` (akun bantuan; password sementara hanya
    dikembalikan sekali di respons).
  - Unduh file privat: `GET /api/v1/stored-files/{storedFile}/download` (`StoredFilePolicy`
    nyata: pemilik/role/scope RT-RW/klasifikasi/status entitas; hanya `public` pada rekap
    Kas RW `published` yang membuka akses tanpa cek role/scope — `internal`/`personal`/
    `sensitive` tetap wajib scope, rekap Kas RT tidak pernah publik; logo/foto `internal`
    wajib role/scope. Tanpa sesi 401, tidak berwenang 403, file fisik tidak valid 404;
    tidak ada URL publik langsung).
- Otorisasi per endpoint: Laravel Policy/Gate (`UserPolicy`, `HouseholdPolicy`,
  `KkClaimPolicy`, `StoredFilePolicy`) dengan role + scope RT/RW + kepemilikan, fail-closed
  tanpa `Gate::before`. Frontend hanya menyembunyikan menu (UX); bukan kontrol keamanan.
  Hanya 7 role MVP; `petugas_keamanan` tidak dibuat/dipakai.
- Rate limit login: 5 percobaan gagal / 15 menit per akun (lock `failed_login_count`/
  `locked_until`; akun `pending`/`suspended`/`disabled` ditolak; pesan generik tidak
  membocorkan keberadaan akun), ditambah rate limit IP 30 percobaan / 15 menit (`429` +
  `Retry-After`). Identifier mentah tidak dicatat ke log.
- Password sementara (akun bantuan/reset) dibuat CSPRNG, di-hash, `must_change_password = true`,
  hanya tampil sekali di respons; audit `audit_logs` mencatat aksi dengan sanitasi field
  sensitif (password, token, NIK, KK, HP, ciphertext, HMAC, secret).

## 7. Validasi

- Semua validasi input di backend memakai FormRequest.
- Pesan error berbahasa Indonesia, dekat dengan nama field (`errors.nama`).
- Upload file: validasi MIME dari konten, ekstensi, ukuran (gambar ≤2MB, PDF ≤5MB default).

## 8. Domain Kesalahan (contoh format `code`)

| `code` | Arti |
|---|---|
| `AUTH_FAILED` | Kredensial salah (pesan generik; akun tidak aktif juga tidak dibedakan) |
| `AUTH_LOCKED` | Akun terkunci sementara karena 5 kegagalan / 15 menit (429 + `Retry-After`) |
| `AUTH_RATE_LIMITED` | Rate limit IP login terlampaui (429 + `Retry-After`) |
| `UNAUTHENTICATED` | Belum login / sesi tidak valid (401) |
| `ACCOUNT_INACTIVE` | Akun tidak aktif (pending/suspended/disabled) atau berubah status di tengah sesi (403) |
| `FORBIDDEN` | Policy menolak aksi / bukan pemilik / lintas scope RT-RW (403) |
| `MUST_CHANGE_PASSWORD` | Wajib ganti kata sandi sebelum lanjut (403, AUT-04) |
| `VALIDATION_ERROR` | Validasi FormRequest gagal (422; detail di `errors`) |
| `NOT_FOUND` | Resource tidak ditemukan / file fisik tidak tersedia (404) |
| `KK_ALREADY_CLAIMED` | KK sudah punya akun utama / klaim aktif |
| `KK_CLAIM_CONFLICT` | Konflik unique constraint saat registrasi/revisi klaim |
| `CLAIM_STATE_INVALID` | Transisi status klaim tidak sah |
| `CLAIM_SCOPE_INVALID` | RT tujuan klaim tidak ditemukan/tidak valid |
| `CLAIM_DATA_MISMATCH` | Data KK/NIK klaim sudah tidak cocok dengan wilayah/KK |
| `CLAIM_USER_INVALID` | Akun pemilik klaim tidak tersedia/terhapus |
| `SESSION_INVALIDATION_FAILED` | Penghapusan sesi/token lama gagal; perubahan/reset kata sandi dibatalkan (500, pesan generik) |
| `RT_SCOPE_FORBIDDEN` | Akses lintas RT ditolak |
| `CASH_ACCOUNT_SCOPE` | Akun kas tidak sesuai scope/RT |
| `TRANSFER_STATE_INVALID` | Transisi status transfer tidak sah |
| `LETTER_SLOT_INCOMPLETE` | Slot lampiran wajib belum lengkap |
| `DECISION_DOCUMENT_REQUIRED` | Keputusan bansos butuh nomor/tanggal dokumen |

(Diperluas saat implementasi tiap modul; didokumentasikan di sini, bukan ditebak di FE.)

## 9. Kontrak Frontend

- Tipe amplop & error: `apps/web/src/lib/api/contracts.ts` (harus sama dengan `ApiResponse`).
- Akses API hanya lewat `apps/web/src/services/*` → `apps/web/src/lib/api/client.ts`.
  Phase 1C: `auth.service.ts` (login/logout/me/ganti sandi/registrasi) dan
  `claims.service.ts` (daftar/detail/revisi/tarik/verifikasi klaim KK); helper error di
  `apps/web/src/lib/api/errors.ts`.
- Versi API baru → tambah file/tipe terpisah, jangan memodifikasi tipe v1 yang sedang dipakai.

## 10. Phase 1D � Wilayah & Kependudukan

- RW/RT: GET/PATCH /api/v1/rw-profile; GET/POST/PATCH/DELETE /api/v1/rts (dan GET /api/v1/rts/{rt}).
- Rumah/KK/warga: GET/POST/PATCH/DELETE /api/v1/houses, /households, /residents; relasi GET /api/v1/households/{household}/events, GET/POST /api/v1/residents/{resident}/events, GET/POST /api/v1/residents/{resident}/documents.
- Peristiwa: GET /api/v1/events, GET /api/v1/events/{residentEvent}.
- Impor: GET/POST /api/v1/data-imports, GET /api/v1/data-imports/{batch}, GET /api/v1/data-imports/{batch}/rows, POST .../validate, .../commit, .../cancel.
- Semua endpoint memakai uth:sanctum, ccount.active, password.changed, policy/scope RT-RW, dan amplop respons standar.
