/**
 * Kontrak amplop respons API — harus sejalan dengan App\Support\ApiResponse (Laravel).
 * Lihat docs/api/API_CONVENTIONS.md.
 */
export interface ApiEnvelope<TData> {
  success: true;
  message: string;
  data: TData;
  meta?: Record<string, unknown>;
}

export type ApiValidationErrors = Record<string, string | string[]>;

export interface ApiErrorEnvelope {
  success?: false;
  message?: string;
  errors?: ApiValidationErrors;
  code?: string;
}

/** Metadata pagination standar (default 25 data per halaman — PRD 11). */
export interface PaginationMeta {
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
}
