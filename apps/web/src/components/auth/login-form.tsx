"use client";

import { useState, type FormEvent } from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { LogIn, ShieldCheck } from "lucide-react";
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
import { getApiErrorMessage, getApiFieldErrors } from "@/lib/api/errors";
import { useAuth } from "@/providers/auth-provider";

/**
 * Formulir masuk SPA (AUT-01): username atau nomor HP + kata sandi.
 * Sesi dikelola cookie Sanctum; tidak ada kredensial/token di localStorage.
 */
export function LoginForm() {
  const { status, user, login } = useAuth();
  const router = useRouter();
  const [identifier, setIdentifier] = useState("");
  const [password, setPassword] = useState("");
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});

  if (status === "authenticated" && user) {
    return (
      <Card>
        <CardHeader>
          <CardTitle>Sudah masuk</CardTitle>
          <CardDescription>
            Sesi aktif sebagai{" "}
            <span className="font-medium text-foreground">
              {user.username}
            </span>
            .
          </CardDescription>
        </CardHeader>
        <CardContent className="flex flex-col gap-4">
          <Button asChild>
            <Link href="/portal/">
              Buka Portal
              <LogIn aria-hidden="true" />
            </Link>
          </Button>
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

  const handleSubmit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    setError(null);
    setFieldErrors({});

    const trimmedIdentifier = identifier.trim();
    if (trimmedIdentifier === "" || password === "") {
      setError("Nomor HP atau username dan kata sandi wajib diisi.");
      return;
    }

    setSubmitting(true);
    try {
      await login(trimmedIdentifier, password);
      setPassword("");
      router.replace("/portal/");
    } catch (caught) {
      setError(getApiErrorMessage(caught, "Gagal masuk. Coba lagi."));
      setFieldErrors(getApiFieldErrors(caught));
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <Card>
      <CardHeader>
        <CardTitle>Masuk</CardTitle>
        <CardDescription>
          Gunakan nomor HP atau username dan kata sandi akun KK Anda.
        </CardDescription>
      </CardHeader>
      <CardContent className="flex flex-col gap-4">
        {error && (
          <Alert variant="destructive">
            <ShieldCheck aria-hidden="true" />
            <AlertTitle>Masuk gagal</AlertTitle>
            <AlertDescription>{error}</AlertDescription>
          </Alert>
        )}

        <form className="flex flex-col gap-4" onSubmit={handleSubmit} noValidate>
          <div className="grid gap-2">
            <Label htmlFor="identifier">Nomor HP atau username</Label>
            <Input
              id="identifier"
              name="identifier"
              autoComplete="username"
              placeholder="08xxxxxxxxxx atau username"
              value={identifier}
              onChange={(event) => setIdentifier(event.target.value)}
              aria-invalid={fieldErrors.identifier ? true : undefined}
              disabled={submitting}
              required
            />
            {fieldErrors.identifier && (
              <p className="text-sm text-destructive">{fieldErrors.identifier}</p>
            )}
          </div>

          <div className="grid gap-2">
            <Label htmlFor="password">Kata sandi</Label>
            <Input
              id="password"
              name="password"
              type="password"
              autoComplete="current-password"
              value={password}
              onChange={(event) => setPassword(event.target.value)}
              aria-invalid={fieldErrors.password ? true : undefined}
              disabled={submitting}
              required
            />
            {fieldErrors.password && (
              <p className="text-sm text-destructive">{fieldErrors.password}</p>
            )}
          </div>

          <Button type="submit" disabled={submitting}>
            {submitting ? "Memproses..." : "Masuk"}
          </Button>
        </form>

        <p className="text-sm text-muted-foreground">
          Belum memiliki akun?{" "}
          <Link className="underline underline-offset-4" href="/register/">
            Ajukan pendaftaran akun &amp; klaim KK
          </Link>
          .
        </p>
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
