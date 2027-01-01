import { ApiError } from "@/lib/api/client";

/** Pesan error yang aman ditampilkan ke pengguna. */
export function getApiErrorMessage(
  error: unknown,
  fallback = "Permintaan gagal diproses.",
): string {
  if (error instanceof ApiError) {
    return error.message || fallback;
  }
  if (error instanceof Error && error.message) {
    return error.message;
  }
  return fallback;
}

/** Ratakan error validasi Laravel (string | string[]) menjadi satu pesan per field. */
export function getApiFieldErrors(error: unknown): Record<string, string> {
  if (!(error instanceof ApiError)) {
    return {};
  }

  const result: Record<string, string> = {};
  for (const [field, value] of Object.entries(error.errors)) {
    const message = Array.isArray(value) ? value[0] : value;
    if (typeof message === "string" && message !== "") {
      result[field] = message;
    }
  }
  return result;
}
