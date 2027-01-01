"use client";

import { useState } from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { Database, Info, LogOut, UserRound } from "lucide-react";
import { ChangePasswordForm } from "@/components/auth/change-password-form";
import { ClaimReviewPanel } from "@/components/claims/claim-review-panel";
import { MyClaimsSection } from "@/components/claims/my-claims-section";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@/components/ui/card";
import { Separator } from "@/components/ui/separator";
import { Skeleton } from "@/components/ui/skeleton";
import { useAuth } from "@/providers/auth-provider";

/**
 * Portal setelah login. Menegakkan gate wajib ganti kata sandi di sisi UI
 * (backend tetap menolak endpoint lain dengan MUST_CHANGE_PASSWORD).
 */
export function PortalView() {
  const { status, user, logout } = useAuth();
  const router = useRouter();
  const [loggingOut, setLoggingOut] = useState(false);

  const handleLogout = async () => {
    setLoggingOut(true);
    try {
      await logout();
      router.replace("/login/");
    } catch {
      // State klien tetap dibersihkan oleh AuthProvider (fail-closed).
      router.replace("/login/");
    } finally {
      setLoggingOut(false);
    }
  };

  if (status === "unknown") {
    return (
      <Card aria-label="Memuat sesi">
        <CardHeader>
          <CardTitle>Memuat sesi...</CardTitle>
          <CardDescription>
            Memeriksa status autentikasi ke server.
          </CardDescription>
        </CardHeader>
        <CardContent className="flex flex-col gap-2">
          <Skeleton className="h-5 w-48" />
          <Skeleton className="h-5 w-64" />
        </CardContent>
      </Card>
    );
  }

  if (status === "guest" || !user) {
    return (
      <Card>
        <CardHeader>
          <CardTitle>Portal Warga</CardTitle>
          <CardDescription>
            Anda belum masuk. Silakan masuk terlebih dahulu untuk melihat status
            klaim KK dan layanan portal.
          </CardDescription>
        </CardHeader>
        <CardContent className="flex flex-col gap-4">
          <Alert>
            <Info aria-hidden="true" />
            <AlertTitle>Sesi belum aktif</AlertTitle>
            <AlertDescription>
              Gunakan username atau nomor HP beserta kata sandi akun Anda.
            </AlertDescription>
          </Alert>
          <div className="flex flex-wrap gap-3">
            <Button asChild>
              <Link href="/login/">Masuk</Link>
            </Button>
            <Button asChild variant="outline">
              <Link href="/register/">Daftar &amp; Klaim KK</Link>
            </Button>
          </div>
          <p className="text-sm text-muted-foreground">
            Kembali ke{" "}
            <Link className="underline underline-offset-4" href="/">
              beranda
            </Link>
            .
          </p>
        </CardContent>
      </Card>
    );
  }

  if (user.mustChangePassword) {
    return (
      <Card>
        <CardHeader>
          <CardTitle>Ganti Kata Sandi</CardTitle>
          <CardDescription>
            Akun{" "}
            <span className="font-medium text-foreground">
              {user.username}
            </span>{" "}
            wajib mengganti kata sandi sementara sebelum melanjutkan.
          </CardDescription>
        </CardHeader>
        <CardContent className="flex flex-col gap-4">
          <ChangePasswordForm forced />
          <Separator />
          <Button
            type="button"
            variant="outline"
            onClick={() => void handleLogout()}
            disabled={loggingOut}
          >
            <LogOut aria-hidden="true" />
            {loggingOut ? "Keluar..." : "Keluar"}
          </Button>
        </CardContent>
      </Card>
    );
  }

  const isKetuaRt = user.roles.some((role) => role.code === "ketua_rt");

  return (
    <div className="flex flex-col gap-6">
      <Card>
        <CardHeader>
          <div className="flex flex-wrap items-start justify-between gap-3">
            <div>
              <CardTitle className="flex items-center gap-2">
                <UserRound className="size-5" aria-hidden="true" />
                {user.username}
              </CardTitle>
              <CardDescription>
                {user.householdId !== null
                  ? `Terhubung dengan KK ID ${user.householdId}`
                  : "Akun belum terhubung dengan KK"}
              </CardDescription>
            </div>
            <Button
              type="button"
              variant="outline"
              size="sm"
              onClick={() => void handleLogout()}
              disabled={loggingOut}
            >
              <LogOut aria-hidden="true" />
              {loggingOut ? "Keluar..." : "Keluar"}
            </Button>
          </div>
        </CardHeader>
        <CardContent className="flex flex-col gap-2">
          <p className="text-sm text-muted-foreground">Peran aktif:</p>
          <div className="flex flex-wrap gap-2">
            {user.roles.length === 0 && (
              <Badge variant="outline">Belum ada peran aktif</Badge>
            )}
            {user.roles.map((role) => (
              <Badge
                key={`${role.code}-${role.scope?.rwId ?? "x"}-${role.scope?.rtId ?? "x"}`}
                variant="secondary"
              >
                {role.name} ({role.code})
                {role.scope?.rwId
                  ? ` · RW ${role.scope.rwId}`
                  : ""}
                {role.scope?.rtId ? ` · RT ${role.scope.rtId}` : ""}
              </Badge>
            ))}
          </div>
          <div className="mt-2 flex flex-wrap gap-2">
            <Button asChild size="sm">
              <Link href="/data/">
                <Database aria-hidden="true" />
                Kelola Data Wilayah & Kependudukan
              </Link>
            </Button>
          </div>
        </CardContent>
      </Card>

      <MyClaimsSection user={user} />

      {isKetuaRt && <ClaimReviewPanel />}

      <Card>
        <CardHeader>
          <CardTitle>Modul Berikutnya</CardTitle>
          <CardDescription>
            Data kependudukan, iuran, kas RT/RW, surat pengantar, dan layanan
            lain dibangun pada fase berikutnya sesuai roadmap.
          </CardDescription>
        </CardHeader>
      </Card>
    </div>
  );
}
