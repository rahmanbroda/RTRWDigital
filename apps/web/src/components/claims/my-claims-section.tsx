"use client";

import { useEffect, useState } from "react";
import { RefreshCw } from "lucide-react";
import { OwnerClaimCard } from "@/components/claims/owner-claim-card";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import { getApiErrorMessage } from "@/lib/api/errors";
import type { AuthUser } from "@/lib/auth/types";
import type { KkClaim } from "@/lib/claims/types";
import { listClaims } from "@/services/claims.service";

/**
 * Daftar klaim KK milik akun yang sedang masuk.
 * Backend tetap membatasi data yang boleh dilihat aktor.
 */
export function MyClaimsSection({ user }: { user: AuthUser }) {
  const [claims, setClaims] = useState<KkClaim[] | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [reloadKey, setReloadKey] = useState(0);

  useEffect(() => {
    let active = true;

    listClaims({ per_page: 100 })
      .then((result) => {
        if (active) {
          setClaims(result.claims.filter((claim) => claim.userId === user.id));
          setError(null);
        }
      })
      .catch((caught) => {
        if (active) {
          setClaims([]);
          setError(getApiErrorMessage(caught, "Gagal memuat klaim KK."));
        }
      });

    return () => {
      active = false;
    };
  }, [user.id, reloadKey]);

  const handleReload = () => {
    setClaims(null);
    setError(null);
    setReloadKey((key) => key + 1);
  };

  const handleClaimChange = (updated: KkClaim) => {
    setClaims((current) =>
      current === null
        ? current
        : current.map((claim) => (claim.id === updated.id ? updated : claim)),
    );
  };

  return (
    <Card>
      <CardHeader>
        <div className="flex flex-wrap items-start justify-between gap-2">
          <div>
            <CardTitle>Status Klaim KK Saya</CardTitle>
            <CardDescription>
              Identitas ditampilkan tersamar. Perbaiki bila diminta pengurus
              atau tarik klaim selama masih menunggu.
            </CardDescription>
          </div>
          <Button
            type="button"
            variant="outline"
            size="sm"
            onClick={handleReload}
            disabled={claims === null && error === null}
          >
            <RefreshCw aria-hidden="true" />
            Muat ulang
          </Button>
        </div>
      </CardHeader>
      <CardContent className="flex flex-col gap-3">
        {error && (
          <Alert variant="destructive">
            <AlertTitle>Gagal memuat klaim</AlertTitle>
            <AlertDescription>{error}</AlertDescription>
          </Alert>
        )}

        {claims === null && error === null && (
          <div className="flex flex-col gap-2" aria-label="Memuat klaim KK">
            <Skeleton className="h-24 w-full" />
            <Skeleton className="h-16 w-2/3" />
          </div>
        )}

        {claims !== null && claims.length === 0 && error === null && (
          <Alert>
            <AlertTitle>Belum ada klaim KK</AlertTitle>
            <AlertDescription>
              Akun ini belum memiliki klaim KK yang tercatat. Klaim dibuat saat
              pendaftaran akun mandiri atau oleh pengurus RT.
            </AlertDescription>
          </Alert>
        )}

        {claims !== null &&
          claims.map((claim) => (
            <OwnerClaimCard
              key={claim.id}
              claim={claim}
              onClaimChange={handleClaimChange}
            />
          ))}
      </CardContent>
    </Card>
  );
}
