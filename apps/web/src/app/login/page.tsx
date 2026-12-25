import type { Metadata } from "next";
import Link from "next/link";
import { Info } from "lucide-react";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";

export const metadata: Metadata = {
  title: "Masuk",
};

/**
 * Placeholder halaman masuk.
 * Formulir diaktifkan pada Phase 1 (AUT-01) setelah endpoint
 * /api/v1/auth/login + Sanctum cookie tersedia.
 */
export default function LoginPage() {
  return (
    <main className="mx-auto flex w-full max-w-md flex-1 flex-col justify-center gap-6 px-4 py-10">
      <Card>
        <CardHeader>
          <CardTitle>Masuk</CardTitle>
          <CardDescription>
            Gunakan nomor HP atau username dan kata sandi akun KK Anda.
          </CardDescription>
        </CardHeader>
        <CardContent className="flex flex-col gap-4">
          <Alert>
            <Info aria-hidden="true" />
            <AlertTitle>Belum aktif</AlertTitle>
            <AlertDescription>
              Autentikasi dibangun pada Phase 1 setelah fondasi selesai. Detail
              ada di docs/IMPLEMENTATION_ROADMAP.md.
            </AlertDescription>
          </Alert>
          <div className="grid gap-2">
            <Label htmlFor="identifier">Nomor HP atau username</Label>
            <Input
              id="identifier"
              name="identifier"
              autoComplete="username"
              placeholder="08xxxxxxxxxx"
              disabled
            />
          </div>
          <div className="grid gap-2">
            <Label htmlFor="password">Kata sandi</Label>
            <Input
              id="password"
              name="password"
              type="password"
              autoComplete="current-password"
              disabled
            />
          </div>
          <Button disabled>Masuk</Button>
          <p className="text-sm text-muted-foreground">
            Kembali ke{" "}
            <Link className="underline underline-offset-4" href="/">
              beranda
            </Link>
            .
          </p>
        </CardContent>
      </Card>
    </main>
  );
}
