/**
 * Utilitas format tampilan — PRD 9.1:
 * - Tanggal: DD-MM-YYYY
 * - Uang: Rp1.234.567 (rupiah bulat, tanpa desimal)
 * - Zona waktu tampilan: Asia/Jakarta; database menyimpan UTC (PRD 12.1)
 */
export const DISPLAY_TIME_ZONE = "Asia/Jakarta";

const dateFormatter = new Intl.DateTimeFormat("id-ID", {
  timeZone: DISPLAY_TIME_ZONE,
  day: "2-digit",
  month: "2-digit",
  year: "numeric",
});

const timeFormatter = new Intl.DateTimeFormat("id-ID", {
  timeZone: DISPLAY_TIME_ZONE,
  hour: "2-digit",
  minute: "2-digit",
  hour12: false,
});

const rupiahFormatter = new Intl.NumberFormat("id-ID", {
  maximumFractionDigits: 0,
});

function toDate(value: string | Date): Date | null {
  const date = value instanceof Date ? value : new Date(value);
  return Number.isNaN(date.getTime()) ? null : date;
}

function partsToMap(parts: Intl.DateTimeFormatPart[]): Record<string, string> {
  const map: Record<string, string> = {};
  for (const part of parts) {
    map[part.type] = part.value;
  }
  return map;
}

/** Contoh: "26-12-2026". Mengembalikan "-" bila tanggal tidak valid. */
export function formatDate(value: string | Date): string {
  const date = toDate(value);
  if (!date) {
    return "-";
  }

  const parts = partsToMap(dateFormatter.formatToParts(date));
  return `${parts.day}-${parts.month}-${parts.year}`;
}

/** Contoh: "26-12-2026 14:05" (waktu Asia/Jakarta). */
export function formatDateTime(value: string | Date): string {
  const date = toDate(value);
  if (!date) {
    return "-";
  }

  const parts = partsToMap(timeFormatter.formatToParts(date));
  return `${formatDate(date)} ${parts.hour}:${parts.minute}`;
}

/** Contoh: formatRupiah(1234567) → "Rp1.234.567". */
export function formatRupiah(amount: number): string {
  return `Rp${rupiahFormatter.format(Math.round(amount))}`;
}
