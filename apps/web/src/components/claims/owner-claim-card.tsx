"use client";

import { useState, type FormEvent } from "react";
import { Pencil, RotateCcw, Send, X } from "lucide-react";
import { ClaimSummary } from "@/components/claims/claim-summary";
import { Alert, AlertDescription } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { getApiErrorMessage, getApiFieldErrors } from "@/lib/api/errors";
import type { KkClaim } from "@/lib/claims/types";
import { reviseClaim, withdrawClaim } from "@/services/claims.service";

interface OwnerClaimCardProps {
  claim: KkClaim;
  onClaimChange: (claim: KkClaim) => void;
}

/**
 * Kartu klaim milik warga: status + aksi revisi (saat needs_revision) dan
 * penarikan (saat pending/needs_revision). Plaintext NIK/KK tidak pernah
 * diisi otomatis dari state lama.
 */
export function OwnerClaimCard({ claim, onClaimChange }: OwnerClaimCardProps) {
  const [revising, setRevising] = useState(false);
  const [submitting, setSubmitting] = useState<"revise" | "withdraw" | null>(
    null,
  );
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});

  const [kkNumber, setKkNumber] = useState("");
  const [claimantNik, setClaimantNik] = useState("");
  const [claimantName, setClaimantName] = useState("");
  const [requestedHouseId, setRequestedHouseId] = useState("");
  const [proposedAddress, setProposedAddress] = useState("");

  const canRevise = claim.status === "needs_revision";
  const canWithdraw =
    claim.status === "pending" || claim.status === "needs_revision";

  const handleWithdraw = async () => {
    if (
      typeof window !== "undefined" &&
      !window.confirm(
        "Tarik klaim KK ini? Klaim yang ditarik tidak dapat diverifikasi lagi.",
      )
    ) {
      return;
    }

    setError(null);
    setNotice(null);
    setSubmitting("withdraw");
    try {
      const updated = await withdrawClaim(claim.id);
      setRevising(false);
      setNotice("Klaim berhasil ditarik.");
      onClaimChange(updated);
    } catch (caught) {
      setError(getApiErrorMessage(caught, "Gagal menarik klaim."));
    } finally {
      setSubmitting(null);
    }
  };

  const handleRevise = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    setError(null);
    setNotice(null);
    setFieldErrors({});

    if (!/^\d{16}$/.test(kkNumber.trim())) {
      setFieldErrors({ kk_number: "Nomor KK harus 16 digit angka." });
      return;
    }
    if (!/^\d{16}$/.test(claimantNik.trim())) {
      setFieldErrors({ claimant_nik: "NIK harus 16 digit angka." });
      return;
    }
    if (claimantName.trim() === "") {
      setFieldErrors({ claimant_name: "Nama pemohon wajib diisi." });
      return;
    }

    setSubmitting("revise");
    try {
      const houseId =
        requestedHouseId.trim() === ""
          ? undefined
          : Number(requestedHouseId);
      const updated = await reviseClaim(claim.id, {
        kk_number: kkNumber.trim(),
        claimant_nik: claimantNik.trim(),
        claimant_name: claimantName.trim(),
        requested_house_id:
          houseId !== undefined && Number.isFinite(houseId) ? houseId : undefined,
        proposed_address: proposedAddress.trim() || undefined,
      });
      setRevising(false);
      setKkNumber("");
      setClaimantNik("");
      setClaimantName("");
      setRequestedHouseId("");
      setProposedAddress("");
      setNotice("Revisi terkirim dan menunggu verifikasi ulang Ketua RT.");
      onClaimChange(updated);
    } catch (caught) {
      setError(getApiErrorMessage(caught, "Gagal mengirim revisi."));
      setFieldErrors(getApiFieldErrors(caught));
    } finally {
      setSubmitting(null);
    }
  };

  return (
    <div className="flex flex-col gap-3">
      <ClaimSummary claim={claim} />

      {error && (
        <Alert variant="destructive">
          <AlertDescription>{error}</AlertDescription>
        </Alert>
      )}
      {notice && (
        <Alert>
          <AlertDescription>{notice}</AlertDescription>
        </Alert>
      )}

      {(canRevise || canWithdraw) && (
        <div className="flex flex-wrap gap-2">
          {canRevise && (
            <Button
              type="button"
              variant="outline"
              size="sm"
              onClick={() => setRevising((open) => !open)}
              disabled={submitting !== null}
            >
              {revising ? (
                <X aria-hidden="true" />
              ) : (
                <Pencil aria-hidden="true" />
              )}
              {revising ? "Batal revisi" : "Perbaiki klaim"}
            </Button>
          )}
          {canWithdraw && (
            <Button
              type="button"
              variant="destructive"
              size="sm"
              onClick={handleWithdraw}
              disabled={submitting !== null}
            >
              <RotateCcw aria-hidden="true" />
              {submitting === "withdraw" ? "Menarik..." : "Tarik klaim"}
            </Button>
          )}
        </div>
      )}

      {canRevise && revising && (
        <form
          className="flex flex-col gap-4 rounded-lg border bg-muted/30 p-3"
          onSubmit={handleRevise}
          noValidate
        >
          <p className="text-sm text-muted-foreground">
            Perbaiki data identitas lalu kirim ulang. Klaim kembali berstatus
            menunggu verifikasi.
          </p>
          <div className="grid gap-4 sm:grid-cols-2">
            <div className="grid gap-2">
              <Label htmlFor={`kk_number_${claim.id}`}>Nomor KK baru (16 digit)</Label>
              <Input
                id={`kk_number_${claim.id}`}
                inputMode="numeric"
                autoComplete="off"
                maxLength={16}
                value={kkNumber}
                onChange={(event) => setKkNumber(event.target.value)}
                aria-invalid={fieldErrors.kk_number ? true : undefined}
                disabled={submitting !== null}
                required
              />
              {fieldErrors.kk_number && (
                <p className="text-sm text-destructive">{fieldErrors.kk_number}</p>
              )}
            </div>
            <div className="grid gap-2">
              <Label htmlFor={`claimant_nik_${claim.id}`}>NIK baru (16 digit)</Label>
              <Input
                id={`claimant_nik_${claim.id}`}
                inputMode="numeric"
                autoComplete="off"
                maxLength={16}
                value={claimantNik}
                onChange={(event) => setClaimantNik(event.target.value)}
                aria-invalid={fieldErrors.claimant_nik ? true : undefined}
                disabled={submitting !== null}
                required
              />
              {fieldErrors.claimant_nik && (
                <p className="text-sm text-destructive">
                  {fieldErrors.claimant_nik}
                </p>
              )}
            </div>
            <div className="grid gap-2">
              <Label htmlFor={`claimant_name_${claim.id}`}>Nama pemohon</Label>
              <Input
                id={`claimant_name_${claim.id}`}
                value={claimantName}
                onChange={(event) => setClaimantName(event.target.value)}
                aria-invalid={fieldErrors.claimant_name ? true : undefined}
                disabled={submitting !== null}
                required
              />
              {fieldErrors.claimant_name && (
                <p className="text-sm text-destructive">
                  {fieldErrors.claimant_name}
                </p>
              )}
            </div>
            <div className="grid gap-2">
              <Label htmlFor={`requested_house_id_${claim.id}`}>
                ID rumah (opsional)
              </Label>
              <Input
                id={`requested_house_id_${claim.id}`}
                type="number"
                min={1}
                inputMode="numeric"
                value={requestedHouseId}
                onChange={(event) => setRequestedHouseId(event.target.value)}
                aria-invalid={fieldErrors.requested_house_id ? true : undefined}
                disabled={submitting !== null}
              />
              {fieldErrors.requested_house_id && (
                <p className="text-sm text-destructive">
                  {fieldErrors.requested_house_id}
                </p>
              )}
            </div>
            <div className="grid gap-2 sm:col-span-2">
              <Label htmlFor={`proposed_address_${claim.id}`}>
                Alamat usulan (opsional)
              </Label>
              <Textarea
                id={`proposed_address_${claim.id}`}
                value={proposedAddress}
                onChange={(event) => setProposedAddress(event.target.value)}
                aria-invalid={fieldErrors.proposed_address ? true : undefined}
                disabled={submitting !== null}
              />
              {fieldErrors.proposed_address && (
                <p className="text-sm text-destructive">
                  {fieldErrors.proposed_address}
                </p>
              )}
            </div>
          </div>
          <div>
            <Button type="submit" size="sm" disabled={submitting !== null}>
              <Send aria-hidden="true" />
              {submitting === "revise" ? "Mengirim..." : "Kirim revisi"}
            </Button>
          </div>
        </form>
      )}
    </div>
  );
}
