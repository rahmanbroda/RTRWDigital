"use client";

import { useState, type FormEvent } from "react";
import Link from "next/link";
import { CheckCircle2, UserPlus } from "lucide-react";
import { ClaimSummary } from "@/components/claims/claim-summary";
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
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Select } from "@/components/ui/select";
import { Textarea } from "@/components/ui/textarea";
import { getApiErrorMessage, getApiFieldErrors } from "@/lib/api/errors";
import type { RegisterAccountResult } from "@/services/auth.service";
import { registerAccount } from "@/services/auth.service";

const INITIAL_FORM = {
  username: "",
  phone: "",
  email: "",
  password: "",
  passwordConfirmation: "",
  claimType: "existing",
  kkNumber: "",
  claimantNik: "",
  claimantName: "",
  requestedRtId: "",
  requestedHouseId: "",
  proposedAddress: "",
};

/**
 * Registrasi mandiri akun + klaim KK (AUT-02).
 *
 * Akun dibuat berstatus pending sampai Ketua RT memverifikasi klaim. Nilai
 * NIK/KK/password hanya hidup di state komponen (tidak pernah localStorage).
 */
export function RegisterClaimForm() {
  const [form, setForm] = useState(INITIAL_FORM);
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});
  const [result, setResult] = useState<RegisterAccountResult | null>(null);

  const updateField = (field: keyof typeof INITIAL_FORM, value: string) => {
    setForm((previous) => ({ ...previous, [field]: value }));
  };

  const handleSubmit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    setError(null);
    setFieldErrors({});

    if (form.username.trim() === "") {
      setFieldErrors({ username: "Username wajib diisi." });
      return;
    }
    if (form.password.length < 8) {
      setFieldErrors({ password: "Kata sandi minimal 8 karakter." });
      return;
    }
    if (form.password !== form.passwordConfirmation) {
      setFieldErrors({
        password_confirmation: "Konfirmasi kata sandi tidak sama.",
      });
      return;
    }
    if (!/^\d{16}$/.test(form.kkNumber.trim())) {
      setFieldErrors({ kk_number: "Nomor KK harus 16 digit angka." });
      return;
    }
    if (!/^\d{16}$/.test(form.claimantNik.trim())) {
      setFieldErrors({ claimant_nik: "NIK harus 16 digit angka." });
      return;
    }
    if (form.claimantName.trim() === "") {
      setFieldErrors({ claimant_name: "Nama pemohon wajib diisi." });
      return;
    }
    const requestedRtId = Number(form.requestedRtId);
    if (!Number.isInteger(requestedRtId) || requestedRtId <= 0) {
      setFieldErrors({ requested_rt_id: "ID RT tujuan tidak valid." });
      return;
    }

    setSubmitting(true);
    try {
      const requestedHouseId =
        form.requestedHouseId.trim() === ""
          ? undefined
          : Number(form.requestedHouseId);

      const registered = await registerAccount({
        username: form.username.trim(),
        phone: form.phone.trim() || undefined,
        email: form.email.trim() || undefined,
        password: form.password,
        password_confirmation: form.passwordConfirmation,
        claim_type:
          form.claimType === "new_household" ? "new_household" : "existing",
        kk_number: form.kkNumber.trim(),
        claimant_nik: form.claimantNik.trim(),
        claimant_name: form.claimantName.trim(),
        requested_rt_id: requestedRtId,
        requested_house_id:
          requestedHouseId !== undefined && Number.isFinite(requestedHouseId)
            ? requestedHouseId
            : undefined,
        proposed_address: form.proposedAddress.trim() || undefined,
      });

      // Bersihkan rahasia/identitas dari state setelah berhasil.
      setForm(INITIAL_FORM);
      setResult(registered);
    } catch (caught) {
      setError(getApiErrorMessage(caught, "Pendaftaran gagal diproses."));
      setFieldErrors(getApiFieldErrors(caught));
    } finally {
      setSubmitting(false);
    }
  };

  if (result) {
    return (
      <Card>
        <CardHeader>
          <div className="flex items-center gap-2">
            <CheckCircle2 className="size-5 text-primary" aria-hidden="true" />
            <CardTitle>Pendaftaran diterima</CardTitle>
          </div>
          <CardDescription>
            Akun Anda menunggu verifikasi pengurus RT sebelum dapat masuk.
          </CardDescription>
        </CardHeader>
        <CardContent className="flex flex-col gap-4">
          <Alert>
            <CheckCircle2 aria-hidden="true" />
            <AlertTitle>Klaim KK tercatat</AlertTitle>
            <AlertDescription>
              Username{" "}
              <span className="font-medium text-foreground">
                {result.account.username}
              </span>{" "}
              berstatus <Badge variant="secondary">{result.account.status}</Badge>.
              Simpan bukti ini; identitas hanya ditampilkan tersamar.
            </AlertDescription>
          </Alert>

          <ClaimSummary claim={result.claim} />

          <p className="text-sm text-muted-foreground">
            Setelah disetujui, Anda dapat{" "}
            <Link className="underline underline-offset-4" href="/login/">
              masuk di halaman login
            </Link>{" "}
            dan wajib mengganti kata sandi bila akun dibuat oleh pengurus.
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

  return (
    <Card>
      <CardHeader>
        <CardTitle>Daftar Akun &amp; Klaim KK</CardTitle>
        <CardDescription>
          Isi data KK yang sudah terdata di wilayah, atau ajukan KK baru untuk
          diverifikasi Ketua RT. Identitas disimpan terenkripsi dan ditampilkan
          tersamar.
        </CardDescription>
      </CardHeader>
      <CardContent className="flex flex-col gap-4">
        {error && (
          <Alert variant="destructive">
            <UserPlus aria-hidden="true" />
            <AlertTitle>Pendaftaran gagal</AlertTitle>
            <AlertDescription>{error}</AlertDescription>
          </Alert>
        )}

        <form className="flex flex-col gap-5" onSubmit={handleSubmit} noValidate>
          <div className="grid gap-4 sm:grid-cols-2">
            <div className="grid gap-2">
              <Label htmlFor="username">Username</Label>
              <Input
                id="username"
                name="username"
                autoComplete="username"
                value={form.username}
                onChange={(event) => updateField("username", event.target.value)}
                aria-invalid={fieldErrors.username ? true : undefined}
                disabled={submitting}
                required
              />
              {fieldErrors.username && (
                <p className="text-sm text-destructive">{fieldErrors.username}</p>
              )}
            </div>

            <div className="grid gap-2">
              <Label htmlFor="claimant_name">Nama pemohon</Label>
              <Input
                id="claimant_name"
                name="claimant_name"
                autoComplete="name"
                value={form.claimantName}
                onChange={(event) =>
                  updateField("claimantName", event.target.value)
                }
                aria-invalid={fieldErrors.claimant_name ? true : undefined}
                disabled={submitting}
                required
              />
              {fieldErrors.claimant_name && (
                <p className="text-sm text-destructive">
                  {fieldErrors.claimant_name}
                </p>
              )}
            </div>

            <div className="grid gap-2">
              <Label htmlFor="phone">Nomor HP (opsional)</Label>
              <Input
                id="phone"
                name="phone"
                type="tel"
                autoComplete="tel"
                placeholder="08xxxxxxxxxx"
                value={form.phone}
                onChange={(event) => updateField("phone", event.target.value)}
                aria-invalid={fieldErrors.phone ? true : undefined}
                disabled={submitting}
              />
              {fieldErrors.phone && (
                <p className="text-sm text-destructive">{fieldErrors.phone}</p>
              )}
            </div>

            <div className="grid gap-2">
              <Label htmlFor="email">Email (opsional)</Label>
              <Input
                id="email"
                name="email"
                type="email"
                autoComplete="email"
                value={form.email}
                onChange={(event) => updateField("email", event.target.value)}
                aria-invalid={fieldErrors.email ? true : undefined}
                disabled={submitting}
              />
              {fieldErrors.email && (
                <p className="text-sm text-destructive">{fieldErrors.email}</p>
              )}
            </div>

            <div className="grid gap-2">
              <Label htmlFor="password">Kata sandi</Label>
              <Input
                id="password"
                name="password"
                type="password"
                autoComplete="new-password"
                value={form.password}
                onChange={(event) => updateField("password", event.target.value)}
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
                Ulangi kata sandi
              </Label>
              <Input
                id="password_confirmation"
                name="password_confirmation"
                type="password"
                autoComplete="new-password"
                value={form.passwordConfirmation}
                onChange={(event) =>
                  updateField("passwordConfirmation", event.target.value)
                }
                aria-invalid={
                  fieldErrors.password_confirmation ? true : undefined
                }
                disabled={submitting}
                required
              />
              {fieldErrors.password_confirmation && (
                <p className="text-sm text-destructive">
                  {fieldErrors.password_confirmation}
                </p>
              )}
            </div>
          </div>

          <div className="grid gap-4 sm:grid-cols-2">
            <div className="grid gap-2">
              <Label htmlFor="claim_type">Jenis klaim</Label>
              <Select
                id="claim_type"
                name="claim_type"
                value={form.claimType}
                onChange={(event) => updateField("claimType", event.target.value)}
                disabled={submitting}
              >
                <option value="existing">KK sudah terdata di RT tujuan</option>
                <option value="new_household">KK baru (belum terdata)</option>
              </Select>
              {fieldErrors.claim_type && (
                <p className="text-sm text-destructive">
                  {fieldErrors.claim_type}
                </p>
              )}
            </div>

            <div className="grid gap-2">
              <Label htmlFor="requested_rt_id">ID RT tujuan</Label>
              <Input
                id="requested_rt_id"
                name="requested_rt_id"
                type="number"
                min={1}
                inputMode="numeric"
                value={form.requestedRtId}
                onChange={(event) =>
                  updateField("requestedRtId", event.target.value)
                }
                aria-invalid={fieldErrors.requested_rt_id ? true : undefined}
                disabled={submitting}
                required
              />
              <p className="text-xs text-muted-foreground">
                Minta ID RT/rumah kepada pengurus bila belum mengetahuinya.
              </p>
              {fieldErrors.requested_rt_id && (
                <p className="text-sm text-destructive">
                  {fieldErrors.requested_rt_id}
                </p>
              )}
            </div>

            <div className="grid gap-2">
              <Label htmlFor="kk_number">Nomor KK (16 digit)</Label>
              <Input
                id="kk_number"
                name="kk_number"
                inputMode="numeric"
                autoComplete="off"
                maxLength={16}
                value={form.kkNumber}
                onChange={(event) => updateField("kkNumber", event.target.value)}
                aria-invalid={fieldErrors.kk_number ? true : undefined}
                disabled={submitting}
                required
              />
              {fieldErrors.kk_number && (
                <p className="text-sm text-destructive">
                  {fieldErrors.kk_number}
                </p>
              )}
            </div>

            <div className="grid gap-2">
              <Label htmlFor="claimant_nik">NIK pemohon (16 digit)</Label>
              <Input
                id="claimant_nik"
                name="claimant_nik"
                inputMode="numeric"
                autoComplete="off"
                maxLength={16}
                value={form.claimantNik}
                onChange={(event) =>
                  updateField("claimantNik", event.target.value)
                }
                aria-invalid={fieldErrors.claimant_nik ? true : undefined}
                disabled={submitting}
                required
              />
              {fieldErrors.claimant_nik && (
                <p className="text-sm text-destructive">
                  {fieldErrors.claimant_nik}
                </p>
              )}
            </div>

            <div className="grid gap-2">
              <Label htmlFor="requested_house_id">
                ID rumah (opsional, khusus KK baru)
              </Label>
              <Input
                id="requested_house_id"
                name="requested_house_id"
                type="number"
                min={1}
                inputMode="numeric"
                value={form.requestedHouseId}
                onChange={(event) =>
                  updateField("requestedHouseId", event.target.value)
                }
                aria-invalid={fieldErrors.requested_house_id ? true : undefined}
                disabled={submitting}
              />
              {fieldErrors.requested_house_id && (
                <p className="text-sm text-destructive">
                  {fieldErrors.requested_house_id}
                </p>
              )}
            </div>

            <div className="grid gap-2 sm:col-span-2">
              <Label htmlFor="proposed_address">
                Alamat usulan (opsional, khusus KK baru)
              </Label>
              <Textarea
                id="proposed_address"
                name="proposed_address"
                value={form.proposedAddress}
                onChange={(event) =>
                  updateField("proposedAddress", event.target.value)
                }
                aria-invalid={fieldErrors.proposed_address ? true : undefined}
                disabled={submitting}
              />
              {fieldErrors.proposed_address && (
                <p className="text-sm text-destructive">
                  {fieldErrors.proposed_address}
                </p>
              )}
            </div>
          </div>

          <Button type="submit" disabled={submitting}>
            {submitting ? "Mengirim..." : "Kirim pendaftaran & klaim KK"}
          </Button>
        </form>

        <p className="text-sm text-muted-foreground">
          Sudah memiliki akun?{" "}
          <Link className="underline underline-offset-4" href="/login/">
            Masuk
          </Link>
          . Kembali ke{" "}
          <Link className="underline underline-offset-4" href="/">
            beranda
          </Link>
          .
        </p>
      </CardContent>
    </Card>
  );
}
