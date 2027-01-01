import { apiFetch } from "@/lib/api/client";
import type { PaginationMeta } from "@/lib/api/contracts";
import type { KkClaim, ReviewAction } from "@/lib/claims/types";

export interface ListClaimsParams {
  status?: string;
  page?: number;
  per_page?: number;
}

export interface ListClaimsResult {
  claims: KkClaim[];
  meta: PaginationMeta;
}

export interface ReviseClaimInput {
  kk_number: string;
  claimant_nik: string;
  claimant_name: string;
  requested_house_id?: number;
  proposed_address?: string;
}

export interface ReviewClaimInput {
  action: ReviewAction;
  review_notes?: string;
}

/**
 * GET /api/v1/kk-claims — daftar klaim yang boleh dilihat aktor.
 * Backend membatasi warga ke klaim sendiri dan pengurus ke scope wilayahnya.
 */
export async function listClaims(
  params: ListClaimsParams = {},
): Promise<ListClaimsResult> {
  const query = new URLSearchParams();
  if (params.status && params.status !== "all") {
    query.set("status", params.status);
  }
  if (params.page && params.page > 0) {
    query.set("page", String(params.page));
  }
  if (params.per_page && params.per_page > 0) {
    query.set("per_page", String(params.per_page));
  }

  const suffix = query.toString() ? `?${query.toString()}` : "";
  const response = await apiFetch<KkClaim[]>(`/api/v1/kk-claims${suffix}`);
  const rawMeta = (response.meta ?? {}) as Partial<PaginationMeta>;
  const meta: PaginationMeta = {
    current_page: Number(rawMeta.current_page ?? 1),
    last_page: Number(rawMeta.last_page ?? 1),
    per_page: Number(rawMeta.per_page ?? response.data.length),
    total: Number(rawMeta.total ?? response.data.length),
  };

  return { claims: response.data, meta };
}

/** PATCH /api/v1/kk-claims/{id} — revisi klaim oleh pemilik saat perlu revisi. */
export async function reviseClaim(
  id: number,
  input: ReviseClaimInput,
): Promise<KkClaim> {
  const body: Record<string, unknown> = {
    kk_number: input.kk_number,
    claimant_nik: input.claimant_nik,
    claimant_name: input.claimant_name,
  };
  if (
    input.requested_house_id !== undefined &&
    Number.isFinite(input.requested_house_id)
  ) {
    body.requested_house_id = input.requested_house_id;
  }
  if (input.proposed_address && input.proposed_address.trim() !== "") {
    body.proposed_address = input.proposed_address.trim();
  }

  const response = await apiFetch<KkClaim>(`/api/v1/kk-claims/${id}`, {
    method: "PATCH",
    body,
  });
  return response.data;
}

/** POST /api/v1/kk-claims/{id}/withdraw — tarik klaim milik sendiri. */
export async function withdrawClaim(id: number): Promise<KkClaim> {
  const response = await apiFetch<KkClaim>(
    `/api/v1/kk-claims/${id}/withdraw`,
    { method: "POST" },
  );
  return response.data;
}

/** POST /api/v1/kk-claims/{id}/review — verifikasi oleh Ketua RT berwenang. */
export async function reviewClaim(
  id: number,
  input: ReviewClaimInput,
): Promise<KkClaim> {
  const body: Record<string, unknown> = { action: input.action };
  if (input.review_notes && input.review_notes.trim() !== "") {
    body.review_notes = input.review_notes.trim();
  }

  const response = await apiFetch<KkClaim>(`/api/v1/kk-claims/${id}/review`, {
    method: "POST",
    body,
  });
  return response.data;
}
