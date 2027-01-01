import type { PageMeta, PagedResult } from "@/lib/population/types";

export function toPageMeta(
  raw: Record<string, unknown> | undefined,
  fallbackCount: number,
): PageMeta {
  const meta = raw ?? {};
  return {
    current_page: Number(meta.current_page ?? 1),
    last_page: Number(meta.last_page ?? 1),
    per_page: Number(meta.per_page ?? fallbackCount),
    total: Number(meta.total ?? fallbackCount),
  };
}

export function toPagedResult<T>(
  data: T[],
  meta: Record<string, unknown> | undefined,
): PagedResult<T> {
  return { items: data, meta: toPageMeta(meta, data.length) };
}

export function buildQuery(
  params: Record<string, string | number | undefined | null>,
): string {
  const query = new URLSearchParams();
  for (const [key, value] of Object.entries(params)) {
    if (value === undefined || value === null || value === "") {
      continue;
    }
    query.set(key, String(value));
  }
  const suffix = query.toString();
  return suffix === "" ? "" : `?${suffix}`;
}
