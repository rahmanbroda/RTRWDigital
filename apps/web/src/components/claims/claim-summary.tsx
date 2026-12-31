import { Badge } from "@/components/ui/badge";
import { formatDateTime } from "@/lib/format";
import {
  CLAIM_STATUS_LABELS,
  CLAIM_TYPE_LABELS,
  type ClaimStatus,
  type KkClaim,
} from "@/lib/claims/types";

export function claimStatusBadgeVariant(
  status: ClaimStatus,
): "default" | "secondary" | "destructive" | "outline" {
  switch (status) {
    case "approved":
      return "default";
    case "pending":
      return "secondary";
    case "rejected":
      return "destructive";
    case "needs_revision":
    case "withdrawn":
    default:
      return "outline";
  }
}

export function ClaimStatusBadge({ status }: { status: ClaimStatus }) {
  return <Badge variant={claimStatusBadgeVariant(status)}>{CLAIM_STATUS_LABELS[status]}</Badge>;
}

/**
 * Ringkasan klaim KK yang hanya menampilkan identitas tersamar dari backend.
 */
export function ClaimSummary({ claim }: { claim: KkClaim }) {
  return (
    <div className="flex flex-col gap-3 rounded-lg border p-3">
      <div className="flex flex-wrap items-center gap-2">
        <span className="text-sm font-medium">Klaim #{claim.id}</span>
        <ClaimStatusBadge status={claim.status} />
        <Badge variant="outline">{CLAIM_TYPE_LABELS[claim.claimType]}</Badge>
      </div>

      <dl className="grid gap-x-4 gap-y-1 text-sm sm:grid-cols-2">
        <div className="flex gap-1">
          <dt className="text-muted-foreground">Pemohon:</dt>
          <dd className="font-medium">{claim.claimantName}</dd>
        </div>
        <div className="flex gap-1">
          <dt className="text-muted-foreground">Nomor KK:</dt>
          <dd className="font-mono">{claim.maskedKk}</dd>
        </div>
        <div className="flex gap-1">
          <dt className="text-muted-foreground">NIK pemohon:</dt>
          <dd className="font-mono">{claim.maskedNik}</dd>
        </div>
        <div className="flex gap-1">
          <dt className="text-muted-foreground">RT tujuan:</dt>
          <dd>RT ID {claim.requestedRtId}</dd>
        </div>
        {claim.requestedHouseholdId !== null && (
          <div className="flex gap-1">
            <dt className="text-muted-foreground">KK terdata:</dt>
            <dd>KK ID {claim.requestedHouseholdId}</dd>
          </div>
        )}
        {claim.requestedHouseId !== null && (
          <div className="flex gap-1">
            <dt className="text-muted-foreground">Rumah diajukan:</dt>
            <dd>Rumah ID {claim.requestedHouseId}</dd>
          </div>
        )}
        {claim.approvedHouseholdId !== null && (
          <div className="flex gap-1">
            <dt className="text-muted-foreground">KK disetujui:</dt>
            <dd>KK ID {claim.approvedHouseholdId}</dd>
          </div>
        )}
        {claim.proposedAddress && (
          <div className="flex gap-1 sm:col-span-2">
            <dt className="text-muted-foreground">Alamat usulan:</dt>
            <dd>{claim.proposedAddress}</dd>
          </div>
        )}
      </dl>

      {claim.reviewNotes && (
        <p className="rounded-md bg-muted px-2.5 py-2 text-sm">
          <span className="text-muted-foreground">Catatan pengurus: </span>
          {claim.reviewNotes}
        </p>
      )}

      <p className="text-xs text-muted-foreground">
        Diajukan {formatDateTime(claim.createdAt)}
        {claim.reviewedAt
          ? ` · Diverifikasi ${formatDateTime(claim.reviewedAt)}`
          : ""}
      </p>
    </div>
  );
}
