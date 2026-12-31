/**
 * Tipe data klaim KK (Phase 1C — AUT-02/AUT-05).
 *
 * Backend hanya mengirim identitas yang sudah disamarkan (`maskedKk`,
 * `maskedNik`). Plaintext NIK/KK, ciphertext, dan HMAC tidak pernah
 * dikembalikan ke klien.
 */
export type ClaimType = "existing" | "new_household";

export type ClaimStatus =
  | "pending"
  | "needs_revision"
  | "approved"
  | "rejected"
  | "withdrawn";

export interface KkClaim {
  id: number;
  userId: number;
  claimType: ClaimType;
  requestedRtId: number;
  requestedHouseholdId: number | null;
  requestedHouseId: number | null;
  approvedHouseholdId: number | null;
  claimantName: string;
  proposedAddress: string | null;
  maskedKk: string;
  maskedNik: string;
  status: ClaimStatus;
  reviewNotes: string | null;
  reviewedAt: string | null;
  createdAt: string;
  updatedAt: string;
}

export type ReviewAction = "approve" | "reject" | "needs_revision";

export const CLAIM_STATUS_LABELS: Record<ClaimStatus, string> = {
  pending: "Menunggu verifikasi",
  needs_revision: "Perlu revisi",
  approved: "Disetujui",
  rejected: "Ditolak",
  withdrawn: "Ditarik",
};

export const CLAIM_TYPE_LABELS: Record<ClaimType, string> = {
  existing: "KK sudah terdata",
  new_household: "KK baru",
};
