"use client";

import { useState, type FormEvent } from "react";
import { KeyRound } from "lucide-react";
import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { getApiErrorMessage, getApiFieldErrors } from "@/lib/api/errors";
import { useAuth } from "@/providers/auth-provider";

interface ChangePasswordFormProps {
  /** True saat akun wajib ganti kata sandi sebelum mengakses fitur lain. */
  forced?: boolean;
}

/**
 * Formulir ganti kata sandi sendiri (AUT-04).
 * Saat `forced`, backend hanya mengizinkan me/logout/change-password.
 */
export function ChangePasswordForm({ forced = false }: ChangePasswordFormProps) {
  const { changePassword } = useAuth();
  const [currentPassword, setCurrentPassword] = useState("");
  const [password, setPassword] = useState("");
  const [passwordConfirmation, setPasswordConfirmation] = useState("");
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [success, setSuccess] = useState<string | null>(null);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});

  const handleSubmit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    setError(null);
    setSuccess(null);
    setFieldErrors({});

    if (currentPassword === "" || password === "") {
      setError("Kata sandi saat ini dan kata sandi baru wajib diisi.");
      return;
    }
    if (password.length < 8) {
      setFieldErrors({ password: "Kata sandi baru minimal 8 karakter." });
      return;
    }
    if (password !== passwordConfirmation) {
      setFieldErrors({
        password_confirmation: "Konfirmasi kata sandi tidak sama.",
      });
      return;
    }
    if (password === currentPassword) {
      setFieldErrors({
        password: "Kata sandi baru harus berbeda dari kata sandi saat ini.",
      });
      return;
    }

    setSubmitting(true);
    try {
      await changePassword({
        current_password: currentPassword,
        password,
        password_confirmation: passwordConfirmation,
      });
      setCurrentPassword("");
      setPassword("");
      setPasswordConfirmation("");
      setSuccess("Kata sandi berhasil diganti. Sesi lain telah diakhiri.");
    } catch (caught) {
      setError(getApiErrorMessage(caught, "Gagal mengganti kata sandi."));
      setFieldErrors(getApiFieldErrors(caught));
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <div className="flex flex-col gap-4">
      {forced && (
        <Alert>
          <KeyRound aria-hidden="true" />
          <AlertTitle>Wajib ganti kata sandi</AlertTitle>
          <AlertDescription>
            Anda memakai kata sandi sementara. Ganti kata sandi terlebih
            dahulu sebelum mengakses data dan layanan lain.
          </AlertDescription>
        </Alert>
      )}

      {error && (
        <Alert variant="destructive">
          <KeyRound aria-hidden="true" />
          <AlertTitle>Gagal mengganti kata sandi</AlertTitle>
          <AlertDescription>{error}</AlertDescription>
        </Alert>
      )}

      {success && (
        <Alert>
          <KeyRound aria-hidden="true" />
          <AlertTitle>Berhasil</AlertTitle>
          <AlertDescription>{success}</AlertDescription>
        </Alert>
      )}

      <form className="flex flex-col gap-4" onSubmit={handleSubmit} noValidate>
        <div className="grid gap-2">
          <Label htmlFor="current_password">Kata sandi saat ini</Label>
          <Input
            id="current_password"
            name="current_password"
            type="password"
            autoComplete="current-password"
            value={currentPassword}
            onChange={(event) => setCurrentPassword(event.target.value)}
            aria-invalid={fieldErrors.current_password ? true : undefined}
            disabled={submitting}
            required
          />
          {fieldErrors.current_password && (
            <p className="text-sm text-destructive">
              {fieldErrors.current_password}
            </p>
          )}
        </div>

        <div className="grid gap-2">
          <Label htmlFor="new_password">Kata sandi baru</Label>
          <Input
            id="new_password"
            name="new_password"
            type="password"
            autoComplete="new-password"
            value={password}
            onChange={(event) => setPassword(event.target.value)}
            aria-invalid={fieldErrors.password ? true : undefined}
            disabled={submitting}
            required
          />
          <p className="text-xs text-muted-foreground">Minimal 8 karakter.</p>
          {fieldErrors.password && (
            <p className="text-sm text-destructive">{fieldErrors.password}</p>
          )}
        </div>

        <div className="grid gap-2">
          <Label htmlFor="password_confirmation">
            Ulangi kata sandi baru
          </Label>
          <Input
            id="password_confirmation"
            name="password_confirmation"
            type="password"
            autoComplete="new-password"
            value={passwordConfirmation}
            onChange={(event) => setPasswordConfirmation(event.target.value)}
            aria-invalid={fieldErrors.password_confirmation ? true : undefined}
            disabled={submitting}
            required
          />
          {fieldErrors.password_confirmation && (
            <p className="text-sm text-destructive">
              {fieldErrors.password_confirmation}
            </p>
          )}
        </div>

        <Button type="submit" disabled={submitting}>
          {submitting ? "Menyimpan..." : "Simpan kata sandi baru"}
        </Button>
      </form>
    </div>
  );
}
