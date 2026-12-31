import { buildApiUrl } from "@/lib/env";
import type { ApiEnvelope, ApiErrorEnvelope, ApiValidationErrors } from "./contracts";

/**
 * Kesalahan terstruktur dari API.
 * `status` 0 berarti kegagalan jaringan (server tidak dapat dihubungi).
 */
export class ApiError extends Error {
  readonly status: number;
  readonly errors: ApiValidationErrors;
  readonly code?: string;

  constructor(
    message: string,
    status: number,
    errors: ApiValidationErrors = {},
    code?: string,
  ) {
    super(message);
    this.name = "ApiError";
    this.status = status;
    this.errors = errors;
    this.code = code;
  }
}

function readCookie(name: string): string | null {
  if (typeof document === "undefined") {
    return null;
  }

  const prefix = `${name}=`;
  const match = document.cookie
    .split("; ")
    .find((part) => part.startsWith(prefix));

  return match ? decodeURIComponent(match.slice(prefix.length)) : null;
}

/**
 * Mengambil CSRF cookie Sanctum. Wajib dipanggil sekali sebelum request
 * yang mengubah data (POST/PUT/PATCH/DELETE) pada autentikasi SPA cookie.
 *
 * Pemakaian untuk login (Phase 1C, AUT-01 — lihat `services/auth.service.ts`):
 *
 *   await fetchCsrfCookie(); // GET /sanctum/csrf-cookie → cookie XSRF-TOKEN + sesi
 *   await apiFetch("/api/v1/auth/login", {
 *     method: "POST",
 *     body: { identifier, password },
 *   });
 *
 * apiFetch() otomatis menyalin cookie XSRF-TOKEN ke header X-XSRF-TOKEN untuk method
 * non-GET (mengambil CSRF cookie lebih dulu bila belum tersedia), sehingga request
 * lolos verifikasi CSRF Laravel. File ini hanya transport; logika bisnis/endpoint
 * berada di `services/*`.
 */
export async function fetchCsrfCookie(): Promise<void> {
  await fetch(buildApiUrl("/sanctum/csrf-cookie"), {
    method: "GET",
    credentials: "include",
    headers: { Accept: "application/json" },
  });
}

export interface ApiRequestOptions extends Omit<RequestInit, "body"> {
  /** Objek biasa dikirim sebagai JSON; FormData/string/Blob dikirim apa adanya. */
  body?: BodyInit | Record<string, unknown> | null;
}

/**
 * HTTP client tunggal untuk seluruh akses API.
 *
 * - Mengirim cookie kredensial (Sanctum SPA) — TIDAK menyimpan token di localStorage.
 * - Otomatis menambahkan header X-XSRF-TOKEN dari cookie XSRF-TOKEN.
 * - Mengembalikan amplop ApiEnvelope atau melempar ApiError.
 */
export async function apiFetch<TData>(
  path: string,
  options: ApiRequestOptions = {},
): Promise<ApiEnvelope<TData>> {
  const { body, headers: rawHeaders, ...rest } = options;
  const method = (options.method ?? (body ? "POST" : "GET")).toUpperCase();

  const headers = new Headers(rawHeaders);
  headers.set("Accept", "application/json");

  let requestBody: BodyInit | undefined;
  if (
    body instanceof FormData ||
    typeof body === "string" ||
    body instanceof Blob
  ) {
    requestBody = body;
  } else if (body !== undefined && body !== null) {
    headers.set("Content-Type", "application/json");
    requestBody = JSON.stringify(body);
  }

  if (method !== "GET" && method !== "HEAD") {
    let xsrfToken = readCookie("XSRF-TOKEN");
    if (!xsrfToken) {
      await fetchCsrfCookie();
      xsrfToken = readCookie("XSRF-TOKEN");
    }
    if (xsrfToken) {
      headers.set("X-XSRF-TOKEN", xsrfToken);
    }
  }

  let response: Response;
  try {
    response = await fetch(buildApiUrl(path), {
      ...rest,
      method,
      headers,
      body: requestBody,
      credentials: "include",
    });
  } catch {
    throw new ApiError(
      "Tidak dapat terhubung ke server API. Periksa koneksi dan pastikan backend berjalan.",
      0,
    );
  }

  let payload: unknown = null;
  try {
    payload = await response.json();
  } catch {
    payload = null;
  }

  if (!response.ok) {
    const errorPayload = (payload ?? {}) as ApiErrorEnvelope;
    throw new ApiError(
      errorPayload.message ?? `Permintaan gagal (HTTP ${response.status}).`,
      response.status,
      errorPayload.errors ?? {},
      errorPayload.code,
    );
  }

  return payload as ApiEnvelope<TData>;
}
