"use client";

import { useCallback, useEffect, useState, type FormEvent } from "react";
import { Pencil, Plus, RefreshCw, Trash2, X } from "lucide-react";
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
import { Skeleton } from "@/components/ui/skeleton";
import { Textarea } from "@/components/ui/textarea";
import { getApiErrorMessage, getApiFieldErrors } from "@/lib/api/errors";
import type { AuthUser } from "@/lib/auth/types";
import type { RtItem, RwProfile } from "@/lib/population/types";
import {
  createRt,
  deleteRt,
  getRwProfile,
  listRts,
  updateRt,
  updateRwProfile,
} from "@/services/region.service";

const EMPTY_RT = {
  rtNumber: "",
  name: "",
  addressDescription: "",
  isActive: true,
};

const EMPTY_PROFILE = {
  code: "",
  name: "",
  villageName: "",
  subdistrictName: "",
  regencyName: "",
  provinceName: "",
  address: "",
  phone: "",
  email: "",
};

function profileToForm(profile: RwProfile) {
  return {
    code: profile.code ?? "",
    name: profile.name ?? "",
    villageName: profile.villageName ?? "",
    subdistrictName: profile.subdistrictName ?? "",
    regencyName: profile.regencyName ?? "",
    provinceName: profile.provinceName ?? "",
    address: profile.address ?? "",
    phone: profile.phone ?? "",
    email: profile.email ?? "",
  };
}

export function RegionSection({ user }: { user: AuthUser }) {
  const isKetuaRw = user.roles.some((role) => role.code === "ketua_rw");
  const [profile, setProfile] = useState<RwProfile | null>(null);
  const [profileForm, setProfileForm] = useState(EMPTY_PROFILE);
  const [editingProfile, setEditingProfile] = useState(false);
  const [profileSaving, setProfileSaving] = useState(false);
  const [profileError, setProfileError] = useState<string | null>(null);
  const [profileNotice, setProfileNotice] = useState<string | null>(null);
  const [profileFieldErrors, setProfileFieldErrors] = useState<
    Record<string, string>
  >({});

  const [rts, setRts] = useState<RtItem[] | null>(null);
  const [rtsError, setRtsError] = useState<string | null>(null);
  const [rtForm, setRtForm] = useState(EMPTY_RT);
  const [editingRtId, setEditingRtId] = useState<number | null>(null);
  const [rtSaving, setRtSaving] = useState(false);
  const [rtNotice, setRtNotice] = useState<string | null>(null);
  const [rtError, setRtError] = useState<string | null>(null);
  const [rtFieldErrors, setRtFieldErrors] = useState<Record<string, string>>(
    {},
  );
  const [reloadKey, setReloadKey] = useState(0);

  useEffect(() => {
    let active = true;
    getRwProfile()
      .then((data) => {
        if (active) {
          setProfile(data);
          setProfileForm(profileToForm(data));
          setProfileError(null);
        }
      })
      .catch((caught) => {
        if (active) {
          setProfileError(getApiErrorMessage(caught, "Gagal memuat profil RW."));
        }
      });
    return () => {
      active = false;
    };
  }, [reloadKey]);

  useEffect(() => {
    let active = true;
    listRts({ per_page: 100 })
      .then((result) => {
        if (active) {
          setRts(result.items);
          setRtsError(null);
        }
      })
      .catch((caught) => {
        if (active) {
          setRts([]);
          setRtsError(getApiErrorMessage(caught, "Gagal memuat daftar RT."));
        }
      });
    return () => {
      active = false;
    };
  }, [reloadKey]);

  const reload = useCallback(() => {
    setProfile(null);
    setRts(null);
    setReloadKey((key) => key + 1);
  }, []);

  const handleProfileSubmit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    setProfileError(null);
    setProfileNotice(null);
    setProfileFieldErrors({});

    if (profileForm.code.trim() === "" || profileForm.name.trim() === "") {
      setProfileFieldErrors({
        code: "Kode RW wajib diisi.",
        name: "Nama RW wajib diisi.",
      });
      return;
    }

    setProfileSaving(true);
    try {
      const updated = await updateRwProfile({
        code: profileForm.code.trim(),
        name: profileForm.name.trim(),
        village_name: profileForm.villageName.trim() || null,
        subdistrict_name: profileForm.subdistrictName.trim() || null,
        regency_name: profileForm.regencyName.trim() || null,
        province_name: profileForm.provinceName.trim() || null,
        address: profileForm.address.trim() || null,
        phone: profileForm.phone.trim() || null,
        email: profileForm.email.trim() || null,
      });
      setProfile(updated);
      setProfileForm(profileToForm(updated));
      setEditingProfile(false);
      setProfileNotice("Profil RW berhasil diperbarui.");
    } catch (caught) {
      setProfileError(getApiErrorMessage(caught, "Gagal memperbarui profil RW."));
      setProfileFieldErrors(getApiFieldErrors(caught));
    } finally {
      setProfileSaving(false);
    }
  };

  const handleRtSubmit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    setRtError(null);
    setRtNotice(null);
    setRtFieldErrors({});

    if (rtForm.rtNumber.trim() === "") {
      setRtFieldErrors({ rt_number: "Nomor RT wajib diisi." });
      return;
    }

    setRtSaving(true);
    try {
      const payload = {
        rt_number: rtForm.rtNumber.trim(),
        name: rtForm.name.trim() || null,
        address_description: rtForm.addressDescription.trim() || null,
        is_active: rtForm.isActive,
      };

      if (editingRtId === null) {
        await createRt(payload);
        setRtNotice("RT baru berhasil ditambahkan.");
      } else {
        await updateRt(editingRtId, payload);
        setRtNotice("RT berhasil diperbarui.");
      }

      setRtForm(EMPTY_RT);
      setEditingRtId(null);
      reload();
    } catch (caught) {
      setRtError(getApiErrorMessage(caught, "Gagal menyimpan RT."));
      setRtFieldErrors(getApiFieldErrors(caught));
    } finally {
      setRtSaving(false);
    }
  };

  const startEditRt = (rt: RtItem) => {
    setEditingRtId(rt.id);
    setRtForm({
      rtNumber: rt.rtNumber,
      name: rt.name ?? "",
      addressDescription: rt.addressDescription ?? "",
      isActive: rt.isActive,
    });
    setRtError(null);
    setRtNotice(null);
    setRtFieldErrors({});
  };

  const cancelEditRt = () => {
    setEditingRtId(null);
    setRtForm(EMPTY_RT);
    setRtFieldErrors({});
  };

  const handleDeleteRt = async (rt: RtItem) => {
    if (
      typeof window !== "undefined" &&
      !window.confirm(`Hapus RT ${rt.rtNumber}? Tindakan ini hanya bila RT kosong.`)
    ) {
      return;
    }
    setRtError(null);
    setRtNotice(null);
    try {
      await deleteRt(rt.id);
      setRtNotice(`RT ${rt.rtNumber} berhasil dihapus.`);
      if (editingRtId === rt.id) {
        cancelEditRt();
      }
      reload();
    } catch (caught) {
      setRtError(getApiErrorMessage(caught, "Gagal menghapus RT."));
    }
  };

  return (
    <div className="flex flex-col gap-6">
      <Card>
        <CardHeader>
          <div className="flex flex-wrap items-start justify-between gap-2">
            <div>
              <CardTitle>Profil RW</CardTitle>
              <CardDescription>
                {profile?.ringkas
                  ? "Tampilan ringkas untuk warga. Hubungi pengurus untuk perubahan data."
                  : "Data wilayah tingkat RW. Hanya Ketua RW yang dapat mengubah."}
              </CardDescription>
            </div>
            <div className="flex gap-2">
              <Button
                type="button"
                variant="outline"
                size="sm"
                onClick={reload}
              >
                <RefreshCw aria-hidden="true" />
                Muat ulang
              </Button>
              {isKetuaRw && profile && !editingProfile && (
                <Button
                  type="button"
                  size="sm"
                  onClick={() => {
                    setEditingProfile(true);
                    setProfileNotice(null);
                    setProfileError(null);
                  }}
                >
                  <Pencil aria-hidden="true" />
                  Ubah profil
                </Button>
              )}
            </div>
          </div>
        </CardHeader>
        <CardContent className="flex flex-col gap-4">
          {profileNotice && (
            <Alert>
              <AlertDescription>{profileNotice}</AlertDescription>
            </Alert>
          )}
          {profileError && !editingProfile && (
            <Alert variant="destructive">
              <AlertTitle>Gagal memuat profil RW</AlertTitle>
              <AlertDescription>{profileError}</AlertDescription>
            </Alert>
          )}

          {profile === null && !profileError && (
            <div className="flex flex-col gap-2">
              <Skeleton className="h-5 w-48" />
              <Skeleton className="h-5 w-64" />
              <Skeleton className="h-24 w-full" />
            </div>
          )}

          {profile && !editingProfile && (
            <dl className="grid gap-3 text-sm sm:grid-cols-2">
              <div>
                <dt className="text-muted-foreground">Kode</dt>
                <dd className="font-medium">{profile.code}</dd>
              </div>
              <div>
                <dt className="text-muted-foreground">Nama RW</dt>
                <dd className="font-medium">{profile.name}</dd>
              </div>
              <div>
                <dt className="text-muted-foreground">Desa/Kelurahan</dt>
                <dd>{profile.villageName || "-"}</dd>
              </div>
              <div>
                <dt className="text-muted-foreground">Kecamatan</dt>
                <dd>{profile.subdistrictName || "-"}</dd>
              </div>
              <div>
                <dt className="text-muted-foreground">Kabupaten/Kota</dt>
                <dd>{profile.regencyName || "-"}</dd>
              </div>
              <div>
                <dt className="text-muted-foreground">Provinsi</dt>
                <dd>{profile.provinceName || "-"}</dd>
              </div>
              {!profile.ringkas && (
                <>
                  <div className="sm:col-span-2">
                    <dt className="text-muted-foreground">Alamat sekretariat</dt>
                    <dd>{profile.address || "-"}</dd>
                  </div>
                  <div>
                    <dt className="text-muted-foreground">Telepon</dt>
                    <dd>{profile.phone || "-"}</dd>
                  </div>
                  <div>
                    <dt className="text-muted-foreground">Email</dt>
                    <dd>{profile.email || "-"}</dd>
                  </div>
                </>
              )}
              <div>
                <dt className="text-muted-foreground">Status</dt>
                <dd>
                  <Badge variant={profile.isActive ? "secondary" : "outline"}>
                    {profile.isActive ? "Aktif" : "Nonaktif"}
                  </Badge>
                </dd>
              </div>
            </dl>
          )}

          {profile && editingProfile && (
            <form
              className="flex flex-col gap-4"
              onSubmit={handleProfileSubmit}
              noValidate
            >
              {profileError && (
                <Alert variant="destructive">
                  <AlertDescription>{profileError}</AlertDescription>
                </Alert>
              )}
              <div className="grid gap-4 sm:grid-cols-2">
                {(
                  [
                    ["code", "Kode RW"],
                    ["name", "Nama RW"],
                    ["villageName", "Desa/Kelurahan"],
                    ["subdistrictName", "Kecamatan"],
                    ["regencyName", "Kabupaten/Kota"],
                    ["provinceName", "Provinsi"],
                    ["phone", "Telepon"],
                    ["email", "Email"],
                  ] as const
                ).map(([field, label]) => (
                  <div className="grid gap-2" key={field}>
                    <Label htmlFor={`rw_${field}`}>{label}</Label>
                    <Input
                      id={`rw_${field}`}
                      type={field === "email" ? "email" : "text"}
                      value={profileForm[field]}
                      onChange={(event) =>
                        setProfileForm((previous) => ({
                          ...previous,
                          [field]: event.target.value,
                        }))
                      }
                      aria-invalid={
                        profileFieldErrors[field] ? true : undefined
                      }
                      disabled={profileSaving}
                    />
                    {profileFieldErrors[field] && (
                      <p className="text-sm text-destructive">
                        {profileFieldErrors[field]}
                      </p>
                    )}
                  </div>
                ))}
                <div className="grid gap-2 sm:col-span-2">
                  <Label htmlFor="rw_address">Alamat sekretariat</Label>
                  <Textarea
                    id="rw_address"
                    value={profileForm.address}
                    onChange={(event) =>
                      setProfileForm((previous) => ({
                        ...previous,
                        address: event.target.value,
                      }))
                    }
                    aria-invalid={profileFieldErrors.address ? true : undefined}
                    disabled={profileSaving}
                  />
                  {profileFieldErrors.address && (
                    <p className="text-sm text-destructive">
                      {profileFieldErrors.address}
                    </p>
                  )}
                </div>
              </div>
              <div className="flex flex-wrap gap-2">
                <Button type="submit" size="sm" disabled={profileSaving}>
                  {profileSaving ? "Menyimpan..." : "Simpan profil"}
                </Button>
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  onClick={() => {
                    setEditingProfile(false);
                    setProfileFieldErrors({});
                    setProfileError(null);
                    if (profile) {
                      setProfileForm(profileToForm(profile));
                    }
                  }}
                  disabled={profileSaving}
                >
                  <X aria-hidden="true" />
                  Batal
                </Button>
              </div>
            </form>
          )}
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <div className="flex flex-wrap items-start justify-between gap-2">
            <div>
              <CardTitle>Daftar RT</CardTitle>
              <CardDescription>
                RT pada RW Anda sesuai scope penugasan. Penghapusan hanya untuk
                RT tanpa rumah/KK.
              </CardDescription>
            </div>
            <Button type="button" variant="outline" size="sm" onClick={reload}>
              <RefreshCw aria-hidden="true" />
              Muat ulang
            </Button>
          </div>
        </CardHeader>
        <CardContent className="flex flex-col gap-4">
          {rtNotice && (
            <Alert>
              <AlertDescription>{rtNotice}</AlertDescription>
            </Alert>
          )}
          {rtError && (
            <Alert variant="destructive">
              <AlertDescription>{rtError}</AlertDescription>
            </Alert>
          )}

          {isKetuaRw && (
            <form
              className="flex flex-col gap-3 rounded-lg border p-3"
              onSubmit={handleRtSubmit}
              noValidate
            >
              <p className="text-sm font-medium">
                {editingRtId === null ? "Tambah RT" : "Ubah RT"}
              </p>
              <div className="grid gap-4 sm:grid-cols-3">
                <div className="grid gap-2">
                  <Label htmlFor="rt_number">Nomor RT</Label>
                  <Input
                    id="rt_number"
                    value={rtForm.rtNumber}
                    onChange={(event) =>
                      setRtForm((previous) => ({
                        ...previous,
                        rtNumber: event.target.value,
                      }))
                    }
                    aria-invalid={rtFieldErrors.rt_number ? true : undefined}
                    disabled={rtSaving}
                    placeholder="01"
                  />
                  {rtFieldErrors.rt_number && (
                    <p className="text-sm text-destructive">
                      {rtFieldErrors.rt_number}
                    </p>
                  )}
                </div>
                <div className="grid gap-2">
                  <Label htmlFor="rt_name">Nama (opsional)</Label>
                  <Input
                    id="rt_name"
                    value={rtForm.name}
                    onChange={(event) =>
                      setRtForm((previous) => ({
                        ...previous,
                        name: event.target.value,
                      }))
                    }
                    aria-invalid={rtFieldErrors.name ? true : undefined}
                    disabled={rtSaving}
                  />
                  {rtFieldErrors.name && (
                    <p className="text-sm text-destructive">
                      {rtFieldErrors.name}
                    </p>
                  )}
                </div>
                <label className="flex items-end gap-2 pb-1 text-sm">
                  <input
                    type="checkbox"
                    checked={rtForm.isActive}
                    onChange={(event) =>
                      setRtForm((previous) => ({
                        ...previous,
                        isActive: event.target.checked,
                      }))
                    }
                    disabled={rtSaving}
                  />
                  Aktif
                </label>
                <div className="grid gap-2 sm:col-span-3">
                  <Label htmlFor="rt_address_description">
                    Keterangan wilayah (opsional)
                  </Label>
                  <Textarea
                    id="rt_address_description"
                    value={rtForm.addressDescription}
                    onChange={(event) =>
                      setRtForm((previous) => ({
                        ...previous,
                        addressDescription: event.target.value,
                      }))
                    }
                    aria-invalid={
                      rtFieldErrors.address_description ? true : undefined
                    }
                    disabled={rtSaving}
                  />
                </div>
              </div>
              <div className="flex flex-wrap gap-2">
                <Button type="submit" size="sm" disabled={rtSaving}>
                  {editingRtId === null ? (
                    <Plus aria-hidden="true" />
                  ) : null}
                  {rtSaving
                    ? "Menyimpan..."
                    : editingRtId === null
                      ? "Tambah RT"
                      : "Simpan perubahan"}
                </Button>
                {editingRtId !== null && (
                  <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={cancelEditRt}
                    disabled={rtSaving}
                  >
                    Batal
                  </Button>
                )}
              </div>
            </form>
          )}

          {rtsError && (
            <Alert variant="destructive">
              <AlertTitle>Gagal memuat RT</AlertTitle>
              <AlertDescription>{rtsError}</AlertDescription>
            </Alert>
          )}
          {rts === null && !rtsError && (
            <div className="flex flex-col gap-2">
              <Skeleton className="h-12 w-full" />
              <Skeleton className="h-12 w-full" />
            </div>
          )}
          {rts !== null && rts.length === 0 && !rtsError && (
            <Alert>
              <AlertDescription>Belum ada RT pada wilayah Anda.</AlertDescription>
            </Alert>
          )}
          {rts !== null && rts.length > 0 && (
            <div className="overflow-x-auto">
              <table className="w-full min-w-[640px] text-left text-sm">
                <thead className="border-b text-muted-foreground">
                  <tr>
                    <th className="py-2 pr-3 font-medium">ID</th>
                    <th className="py-2 pr-3 font-medium">Nomor RT</th>
                    <th className="py-2 pr-3 font-medium">Nama</th>
                    <th className="py-2 pr-3 font-medium">Status</th>
                    <th className="py-2 pr-3 font-medium">Rumah</th>
                    <th className="py-2 pr-3 font-medium">KK</th>
                    {isKetuaRw && (
                      <th className="py-2 font-medium">Aksi</th>
                    )}
                  </tr>
                </thead>
                <tbody>
                  {rts.map((rt) => (
                    <tr key={rt.id} className="border-b last:border-b-0">
                      <td className="py-2 pr-3">{rt.id}</td>
                      <td className="py-2 pr-3 font-medium">{rt.rtNumber}</td>
                      <td className="py-2 pr-3">
                        {rt.name || "-"}
                        {rt.addressDescription ? (
                          <p className="text-xs text-muted-foreground">
                            {rt.addressDescription}
                          </p>
                        ) : null}
                      </td>
                      <td className="py-2 pr-3">
                        <Badge variant={rt.isActive ? "secondary" : "outline"}>
                          {rt.isActive ? "Aktif" : "Nonaktif"}
                        </Badge>
                      </td>
                      <td className="py-2 pr-3">{rt.housesCount ?? "-"}</td>
                      <td className="py-2 pr-3">{rt.householdsCount ?? "-"}</td>
                      {isKetuaRw && (
                        <td className="py-2">
                          <div className="flex gap-2">
                            <Button
                              type="button"
                              variant="outline"
                              size="sm"
                              onClick={() => startEditRt(rt)}
                            >
                              <Pencil aria-hidden="true" />
                              Ubah
                            </Button>
                            <Button
                              type="button"
                              variant="destructive"
                              size="sm"
                              onClick={() => void handleDeleteRt(rt)}
                            >
                              <Trash2 aria-hidden="true" />
                              Hapus
                            </Button>
                          </div>
                        </td>
                      )}
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </CardContent>
      </Card>
    </div>
  );
}
