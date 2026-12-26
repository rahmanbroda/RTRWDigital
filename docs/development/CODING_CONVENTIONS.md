# CODING CONVENTIONS — RT/RW DIGITAL

Standar pengembangan bersama untuk `apps/api` (Laravel) dan `apps/web` (Next.js).
Dibuat pada Phase 0; wajib diikuti pada semua fase berikutnya.

## 1. Umum

- **Bahasa**: teks yang dilihat pengguna → Bahasa Indonesia; identifier kode, nama file,
  commit → Bahasa Inggris (konsisten). Istilah lokal (ronda, posyandu, notulensi, kerja bakti)
  tetap dipakai di UI.
- **Secret**: tidak ada kredensial/token di source code, test, atau log. Gunakan `.env`
  (tidak di-commit) dan `.env.example` tanpa nilai rahasia.
- **Data pribadi**: NIK/KK/HP tidak pernah ditulis ke log, URL, pesan error, atau respons
  tanpa masking. Gunakan helper masking (Phase 1).
- **Komentar** secukupnya untuk keputusan non-obvious; hindari komentar yang mengulang kode.

## 2. Penamaan

| Objek | Konvensi | Contoh |
|---|---|---|
| Tabel DB | snake_case plural | `letter_requests`, `cash_entries` |
| Kolom DB | snake_case | `current_status`, `household_id` |
| Model Eloquent | PascalCase singular | `LetterRequest`, `CashEntry` |
| Controller | PascalCase + `Controller` (di `Api/` atau subfolder domain) | `HealthController` |
| FormRequest | `<Action><Resource>Request` | `StoreKkClaimRequest` |
| Policy | `<Model>Policy` | `LetterRequestPolicy` |
| Service | `<Domain>Service` di `app/Services/<Domain>/` | `PaymentService`, `CashTransferService` |
| Enum PHP | PascalCase | `LetterRequestStatus` |
| Route name | dot-case berversi | `api.v1.articles.index` |
| Test | `<Feature>Test` | `HealthEndpointTest` |
| File FE | kebab-case | `system-status-card.tsx` |
| Komponen React | PascalCase | `SystemStatusCard` |
| Hook | `useXxx` | `useAuth` |
| Tipe TS | PascalCase | `AuthUser`, `HealthData` |
| Service FE | `<feature>.service.ts` | `health.service.ts` |

## 3. Backend (Laravel)

- **Standar gaya**: PSR-12 + Laravel Pint (`php vendor/bin/pint`); `declare(strict_types=1)` tidak wajib
  tapi dianjurkan di file baru; type hint parameter & return wajib.
- **Controller tipis**: tanpa query business logic; alur baku:
  `FormRequest → authorize (Policy) → Service → ApiResponse/Resource`.
- **Validasi** selalu di FormRequest (bukan di controller); pesan Bahasa Indonesia.
- **Otorisasi** selalu di Policy/Gate, termasuk scope RT/RW (`user_roles`), bukan hanya cek role.
- **Business logic lintas tabel** (transaksi, row lock, alokasi, transfer, penomoran) di Service
  dengan `DB::transaction()`; jangan di controller/model event.
- **Model**: `$fillable` eksplisit; cast tanggal/datetime; relasi Eloquent; tanpa lazy-loading
  tersembunyi (Model::shouldBeStrict aktif di dev → gunakan `with()`).
- **Uang**: integer rupiah (`BIGINT`), format tampilan hanya di FE (`formatRupiah`).
- **Waktu**: simpan UTC (`now()`), tampilkan Asia/Jakarta di FE (`formatDateTime`).
- **Error**: gunakan exception yang jelas; jangan menelan exception; `ApiResponse::error`
  untuk kesalahan domain; log dengan konteks `request_id`.
- **Enum status** sebagai PHP enum + konstanta yang sama dengan CHECK di DB.
- **Test wajib** untuk tiap endpoint/service: happy path, validasi, otorisasi (lintas RT),
  dan aturan unik (mis. alokasi pembayaran). Jalankan `php artisan test` sebelum commit.
  Test memakai database MySQL uji `rt_rw_digital_test` (`phpunit.xml`, ADR-0002) — bukan sqlite.
- **Migration**: jangan mengubah migration yang sudah dijalankan di staging/produksi; buat
  migration baru. Data seed idempotent (`firstOrCreate`/`upsert`).

## 4. Frontend (Next.js)

- TypeScript `strict: true`; **tanpa `any`** (gunakan `unknown` + narrowing).
- **Struktur folder**: `src/app` (rute), `src/components/ui` (hanya komponen shadcn),
  `src/components` (komponen fitur), `src/lib` (utilitas murni), `src/services` (akses API),
  `src/providers` (context), `src/hooks` (hook reusable).
- **Komponen server vs client**: default server component; tambahkan `"use client"` hanya
  bila perlu state/effect/event.
- **Akses API hanya lewat `services/*`** → `lib/api/client.ts`. Dilarang `fetch` langsung
  di komponen.
- **Tanpa logika bisnis di komponen**: perhitungan status/tagihan/otorisasi berasal dari API;
  FE hanya memformat & menampilkan.
- **Auth state** lewat `useAuth()` (`AuthProvider`); jangan simpan token/kredensial di
  localStorage/sessionStorage.
- **Format tampilan** memakai `lib/format.ts` (`formatDate` DD-MM-YYYY, `formatRupiah`,
  `formatDateTime` Asia/Jakarta).
- **Rute dinamis**: query param (`?id=123`), `trailingSlash: true`.
- **UI**: komponen shadcn/ui + token warna PRD (`globals.css`); mobile-first ≥360px; font 16px;
  tombol ≥44px; label form eksplisit (`Label htmlFor`); status pakai teks + ikon (bukan warna saja).
- **Validasi di FE hanya UX**; validasi tetap wajib di backend.
- **Lint/typecheck** wajib lulus: `npm run lint`, `npm run typecheck`, `npm run build`.

## 5. Error Handling & Loading (FE)

- Gunakan `ApiError` (status, errors, code) untuk menampilkan pesan per field atau global.
- Pola loading/error/success eksplisit di komponen (lihat `SystemStatusCard`).
- Jangan menampilkan stack trace / pesan internal server ke pengguna.

## 6. Git & Kolaborasi

- Branch: `main` (stabil) + fitur `feat/<fase>-<ringkas>`, perbaikan `fix/<ringkas>`.
- Commit mengikuti Conventional Commits: `feat(api): ...`, `fix(web): ...`, `docs: ...`, `chore: ...`.
- Satu commit = satu perubahan logis; jangan commit `.env`, `node_modules`, `vendor`, `out/`, `.next/`.
- Sebelum commit: `php artisan test` (api), `npm run lint && npm run typecheck` (web).
- Perubahan skema/keputusan produk → update dokumen di `docs/` + ADR bila keputusan arsitektur.

## 7. Review Checklist Singkat

- [ ] Otorisasi Policy ada & diuji (termasuk lintas RT).
- [ ] Validasi FormRequest lengkap; pesan Bahasa Indonesia.
- [ ] Tidak ada data pribadi/secret di log/URL/respons publik.
- [ ] Transaksi DB + row lock untuk alur uang/stok/nomor.
- [ ] Test lulus; lint & typecheck lulus.
- [ ] Dokumen API (`docs/api`) / roadmap diperbarui bila kontrak berubah.
