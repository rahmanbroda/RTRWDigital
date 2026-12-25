/**
 * Konfigurasi environment frontend.
 *
 * Variabel NEXT_PUBLIC_* dibaca saat BUILD (static export). Ubah nilai,
 * lalu jalankan `npm run build` ulang.
 */
const rawApiBaseUrl = process.env.NEXT_PUBLIC_API_BASE_URL ?? "";

export const env = {
  /** Origin API Laravel. Kosong berarti origin yang sama (produksi Apache/Nginx). */
  apiBaseUrl: rawApiBaseUrl.replace(/\/+$/, ""),
  appName: process.env.NEXT_PUBLIC_APP_NAME ?? "RT/RW Digital",
} as const;

/** Menggabungkan path API (mis. "/api/v1/auth/me") dengan base URL. */
export function buildApiUrl(path: string): string {
  const normalizedPath = path.startsWith("/") ? path : `/${path}`;
  return `${env.apiBaseUrl}${normalizedPath}`;
}
