"use client";

import { useEffect, useState, type FormEvent } from "react";
import { CheckCircle2, RefreshCw, ShieldCheck, XCircle } from "lucide-react";
import { ClaimSummary } from "@/components/claims/claim-summary";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@/components/ui/card";
import { Label } from "@/components/ui/label";
import { Select } from "@/components/ui/select";
import { Skeleton } from "@/components/ui/skeleton";
import { Textarea } from "@/components/ui/textarea";
import { getApiErrorMessage, getApiFieldErrors } from "@/lib/api/errors";
import type { KkClaim, ReviewAction } from "@/lib/claims/types";
import { listClaims, reviewClaim } from "@/services/claims.service";

const STATUS_OPTIONS = [
  { value: "pending", label: "Menunggu verifikasi" },
  { value: "needs_revision", label: "Perlu revisi" },
  { value: "approved", label: "Disetujui" },
  { value: "rejected", label: "Ditolak" },
  { value: "withdrawn", label: "Ditarik" },
  { value: "all", label: "Semua status" },
];

interface ReviewClaimCardProps {
  claim: KkClaim;
  onReviewed: () => void;
}

function ReviewClaimCard({ claim, onReviewed }: ReviewClaimCardProps) {
  const [notes, setNotes] = useState("");
  const [submitting, setSubmitting] = useState<ReviewAction | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});

  const handleReview = async (action: ReviewAction) => {
    setError(null);
    setFieldErrors({});

    if (
      (action === "reject" || action === "needs_revision") &&
      notes.trim() === ""
    ) {
      setFieldErrors({
        review_notes:
          "Catatan verifikasi wajib diisi untuk penolakan atau permintaan revisi.",
      });
      return;
    }

    setSubmitting(action);
    try {
      await reviewClaim(claim.id, {
        action,
        review_notes: notes.trim() || undefined,
      });
      setNotes("");
      onReviewed();
    } catch (caught) {
      setError(getApiErrorMessage(caught, "Gagal memproses klaim."));
      setFieldErrors(getApiFieldErrors(caught));
    } finally {
      setSubmitting(null);
    }
  };

  return (
    <div className="flex flex-col gap-3 rounded-lg border p-3">
      <ClaimSummary claim={claim} />

      {claim.status !== "pending" ? (
        <p className="text-sm text-muted-foreground">
          Klaim tidak berada pada status menunggu verifikasi. Aksi verifikasi
          hanya tersedia untuk klaim berstatus menunggu.
        </p>
      ) : (
        <form
          className="flex flex-col gap-3"
          onSubmit={(event: FormEvent<HTMLFormElement>) => {
            event.preventDefault();
            void handleReview("approve");
          }}
        >
          <div className="grid gap-2">
            <Label htmlFor={`review_notes_${claim.id}`}>
              Catatan verifikasi (wajib untuk revisi/tolak)
            </Label>
            <Textarea
              id={`review_notes_${claim.id}`}
              value={notes}
              onChange={(event) => setNotes(event.target.value)}
              aria-invalid={fieldErrors.review_notes ? true : undefined}
              disabled={submitting !== null}
              placeholder="Contoh: Data sesuai dengan KK dan NIK warga."
            />
            {fieldErrors.review_notes && (
              <p className="text-sm text-destructive">
                {fieldErrors.review_notes}
              </p>
            )}
          </div>

          {error && (
            <Alert variant="destructive">
              <AlertDescription>{error}</AlertDescription>
            </Alert>
          )}

          <div className="flex flex-wrap gap-2">
            <Button type="submit" size="sm" disabled={submitting !== null}>
              <CheckCircle2 aria-hidden="true" />
              {submitting === "approve" ? "Menyetujui..." : "Setujui"}
            </Button>
            <Button
              type="button"
              variant="outline"
              size="sm"
              onClick={() => void handleReview("needs_revision")}
              disabled={submitting !== null}
            >
              <ShieldCheck aria-hidden="true" />
              {submitting === "needs_revision"
                ? "Mengirim..."
                : "Minta revisi"}
            </Button>
            <Button
              type="button"
              variant="destructive"
              size="sm"
              onClick={() => void handleReview("reject")}
              disabled={submitting !== null}
            >
              <XCircle aria-hidden="true" />
              {submitting === "reject" ? "Menolak..." : "Tolak"}
            </Button>
          </div>
        </form>
      )}
    </div>
  );
}

/**
 * Panel verifikasi klaim untuk Ketua RT. Daftar klaim sudah dibatasi backend
 * ke RT yang menjadi scope penugasan aktif Ketua RT tersebut.
 */
export function ClaimReviewPanel() {
  const [statusFilter, setStatusFilter] = useState("pending");
  const [claims, setClaims] = useState<KkClaim[] | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [reloadKey, setReloadKey] = useState(0);
  const [notice, setNotice] = useState<string | null>(null);

  useEffect(() => {
    let active = true;

    listClaims({ status: statusFilter, per_page: 50, page: 1 })
      .then((result) => {
        if (active) {
          setClaims(result.claims);
          setError(null);
        }
      })
      .catch((caught) => {
        if (active) {
          setClaims([]);
          setError(
            getApiErrorMessage(caught, "Gagal memuat daftar klaim KK."),
          );
        }
      });

    return () => {
      active = false;
    };
  }, [statusFilter, reloadKey]);

  const handleReviewed = () => {
    setNotice("Klaim berhasil diproses.");
    setClaims(null);
    setReloadKey((key) => key + 1);
  };

  return (
    <Card>
      <CardHeader>
        <div className="flex flex-wrap items-start justify-between gap-2">
          <div>
            <CardTitle>Verifikasi Klaim KK</CardTitle>
            <CardDescription>
              Hanya klaim pada RT scope penugasan Anda yang ditampilkan dan
              dapat diverifikasi. Identitas tampil tersamar.
            </CardDescription>
          </div>
          <Button
            type="button"
            variant="outline"
            size="sm"
            onClick={() => {
              setClaims(null);
              setNotice(null);
              setReloadKey((key) => key + 1);
            }}
          >
            <RefreshCw aria-hidden="true" />
            Muat ulang
          </Button>
        </div>
      </CardHeader>
      <CardContent className="flex flex-col gap-4">
        <div className="grid max-w-xs gap-2">
          <Label htmlFor="claim_status_filter">Filter status</Label>
          <Select
            id="claim_status_filter"
            value={statusFilter}
            onChange={(event) => {
              setClaims(null);
              setStatusFilter(event.target.value);
            }}
          >
            {STATUS_OPTIONS.map((option) => (
              <option key={option.value} value={option.value}>
                {option.label}
              </option>
            ))}
          </Select>
        </div>

        {notice && (
          <Alert>
            <AlertDescription>{notice}</AlertDescription>
          </Alert>
        )}

        {error && (
          <Alert variant="destructive">
            <AlertTitle>Gagal memuat klaim</AlertTitle>
            <AlertDescription>{error}</AlertDescription>
          </Alert>
        )}

        {claims === null && error === null && (
          <div className="flex flex-col gap-2" aria-label="Memuat klaim KK">
            <Skeleton className="h-28 w-full" />
            <Skeleton className="h-20 w-full" />
          </div>
        )}

        {claims !== null && claims.length === 0 && error === null && (
          <Alert>
            <AlertTitle>Tidak ada klaim</AlertTitle>
            <AlertDescription>
              Tidak ada klaim KK pada filter status ini untuk wilayah Anda.
            </AlertDescription>
          </Alert>
        )}

        {claims !== null &&
          claims.map((claim) => (
            <ReviewClaimCard
              key={claim.id}
              claim={claim}
              onReviewed={handleReviewed}
            />
          ))}
      </CardContent>
    </Card>
  );
}
