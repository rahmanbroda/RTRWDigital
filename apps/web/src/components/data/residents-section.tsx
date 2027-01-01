"use client";

import { useCallback, useEffect, useState, type FormEvent } from "react";
import {
  FileUp,
  Pencil,
  Plus,
  RefreshCw,
  Trash2,
  X,
} from "lucide-react";
import { Alert, AlertDescription } from "@/components/ui/alert";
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
import { Skeleton } from "@/components/ui/skeleton";
import { Textarea } from "@/components/ui/textarea";
import { getApiErrorMessage, getApiFieldErrors } from "@/lib/api/errors";
import type { AuthUser } from "@/lib/auth/types";
import { buildApiUrl } from "@/lib/env";
import { formatDate } from "@/lib/format";
import type {
  HouseholdItem,
  PageMeta,
  ResidentDocumentItem,
  ResidentEventItem,
  ResidentItem,
  RtItem,
} from "@/lib/population/types";
import {
  createResident,
  deleteResident,
  listEventsForResident,
  listHouseholds,
  listResidentDocuments,
  listResidents,
  updateResident,
  uploadResidentDocument,
} from "@/services/population.service";
import { listRts } from "@/services/region.service";

const WRITE_ROLES = ["sekretaris_rw", "ketua_rt", "sekretaris_rt"];
const RESIDENT_STATUSES = [
  "active",
  "temporary",
  "contract",
  "moved_out",
  "deceased",
  "inactive",
];

const EMPTY_RESIDENT = {
  householdId: "",
  nik: "",
  fullName: "",
  gender: "",
  birthPlace: "",
  birthDate: "",
  maritalStatus: "",
  occupation: "",
  relationship: "",
  phone: "",
  residentStatus: "active",
  isHead: false,
  notes: "",
};

const EMPTY_EDIT = {
  fullName: "",
  gender: "",
  birthPlace: "",
  birthDate: "",
  maritalStatus: "",
  occupation: "",
  relationship: "",
  phone: "",
  residentStatus: "active",
  isHead: false,
  notes: "",
};

export function ResidentsSection({ user }: { user: AuthUser }) {
  const canWrite = user.roles.some((role) => WRITE_ROLES.includes(role.code));
  const isWarga = user.roles.some((role) => role.code === "warga");
  const canSeeEvents = user.roles.some((role) => role.code !== "warga");

  const [households, setHouseholds] = useState<HouseholdItem[]>([]);
  const [rts, setRts] = useState<RtItem[]>([]);
  const [residents, setResidents] = useState<ResidentItem[] | null>(null);
  const [meta, setMeta] = useState<PageMeta>({
    current_page: 1,
    last_page: 1,
    per_page: 25,
    total: 0,
  });
  const [page, setPage] = useState(1);
  const [filterRtId, setFilterRtId] = useState("");
  const [filterStatus, setFilterStatus] = useState("");
  const [filterGender, setFilterGender] = useState("");
  const [filterQuery, setFilterQuery] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [reloadKey, setReloadKey] = useState(0);

  const [createForm, setCreateForm] = useState(EMPTY_RESIDENT);
  const [creating, setCreating] = useState(false);
  const [createErrors, setCreateErrors] = useState<Record<string, string>>({});

  const [editingId, setEditingId] = useState<number | null>(null);
  const [editForm, setEditForm] = useState(EMPTY_EDIT);
  const [editSaving, setEditSaving] = useState(false);
  const [editErrors, setEditErrors] = useState<Record<string, string>>({});

  const [selectedId, setSelectedId] = useState<number | null>(null);
  const [selectedEvents, setSelectedEvents] = useState<ResidentEventItem[] | null>(
    null,
  );
  const [documents, setDocuments] = useState<ResidentDocumentItem[] | null>(
    null,
  );
  const [detailError, setDetailError] = useState<string | null>(null);
  const [docForm, setDocForm] = useState({
    file: null as File | null,
    documentType: "ktp",
    documentDate: "",
    notes: "",
  });
  const [docUploading, setDocUploading] = useState(false);
  const [docErrors, setDocErrors] = useState<Record<string, string>>({});

  const reload = useCallback(() => {
    setReloadKey((key) => key + 1);
  }, []);

  useEffect(() => {
    let active = true;
    listHouseholds({ per_page: 100 })
      .then((result) => {
        if (active) {
          setHouseholds(result.items);
        }
      })
      .catch(() => {
        if (active) {
          setHouseholds([]);
        }
      });
    listRts({ per_page: 100 })
      .then((result) => {
        if (active) {
          setRts(result.items);
        }
      })
      .catch(() => {
        if (active) {
          setRts([]);
        }
      });
    return () => {
      active = false;
    };
  }, []);

  useEffect(() => {
    let active = true;
    listResidents({
      rt_id: filterRtId === "" ? undefined : Number(filterRtId),
      status: filterStatus || undefined,
      gender: filterGender || undefined,
      q: filterQuery.trim() || undefined,
      page,
      per_page: 25,
    })
      .then((result) => {
        if (active) {
          setResidents(result.items);
          setMeta(result.meta);
          setError(null);
        }
      })
      .catch((caught) => {
        if (active) {
          setResidents([]);
          setError(getApiErrorMessage(caught, "Gagal memuat data warga."));
        }
      });
    return () => {
      active = false;
    };
  }, [filterRtId, filterStatus, filterGender, filterQuery, page, reloadKey]);

  useEffect(() => {
    if (selectedId === null) {
      return;
    }
    let active = true;

    if (canSeeEvents) {
      listEventsForResident(selectedId, { per_page: 50 })
        .then((result) => {
          if (active) {
            setSelectedEvents(result.items);
          }
        })
        .catch(() => {
          if (active) {
            setSelectedEvents([]);
          }
        });
    }

    listResidentDocuments(selectedId, { per_page: 50 })
      .then((result) => {
        if (active) {
          setDocuments(result.items);
        }
      })
      .catch((caught) => {
        if (active) {
          setDocuments([]);
          setDetailError(
            getApiErrorMessage(caught, "Gagal memuat dokumen warga."),
          );
        }
      });

    return () => {
      active = false;
    };
  }, [selectedId, reloadKey, canSeeEvents]);

  const rtLabel = (rtId: number | null) => {
    if (rtId === null) {
      return "-";
    }
    const rt = rts.find((item) => item.id === rtId);
    return rt ? `RT ${rt.rtNumber}` : `RT #${rtId}`;
  };

  const handleCreate = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    setError(null);
    setNotice(null);
    setCreateErrors({});

    const householdId = Number(createForm.householdId);
    if (!Number.isInteger(householdId) || householdId <= 0) {
      setCreateErrors({ household_id: "Pilih KK tujuan." });
      return;
    }
    if (!/^\d{16}$/.test(createForm.nik.trim())) {
      setCreateErrors({ nik: "NIK harus 16 digit angka." });
      return;
    }
    if (createForm.fullName.trim() === "") {
      setCreateErrors({ full_name: "Nama lengkap wajib diisi." });
      return;
    }

    setCreating(true);
    try {
      const created = await createResident({
        household_id: householdId,
        nik: createForm.nik.trim(),
        full_name: createForm.fullName.trim(),
        gender: createForm.gender || undefined,
        birth_place: createForm.birthPlace.trim() || undefined,
        birth_date: createForm.birthDate || undefined,
        marital_status: createForm.maritalStatus.trim() || undefined,
        occupation: createForm.occupation.trim() || undefined,
        relationship_to_head: createForm.relationship.trim() || undefined,
        phone: createForm.phone.trim() || undefined,
        resident_status: createForm.residentStatus,
        is_household_head: createForm.isHead,
        notes: createForm.notes.trim() || undefined,
      });
      setCreateForm(EMPTY_RESIDENT);
      setNotice(`Warga ${created.fullName} berhasil ditambahkan.`);
      setSelectedId(created.id);
      reload();
    } catch (caught) {
      setError(getApiErrorMessage(caught, "Gagal menambah warga."));
      setCreateErrors(getApiFieldErrors(caught));
    } finally {
      setCreating(false);
    }
  };

  const startEdit = (resident: ResidentItem) => {
    setEditingId(resident.id);
    setEditForm({
      fullName: resident.fullName,
      gender: resident.gender ?? "",
      birthPlace: resident.birthPlace ?? "",
      birthDate: resident.birthDate ?? "",
      maritalStatus: resident.maritalStatus ?? "",
      occupation: resident.occupation ?? "",
      relationship: resident.relationshipToHead ?? "",
      phone: "",
      residentStatus: resident.residentStatus,
      isHead: resident.isHouseholdHead,
      notes: resident.notes ?? "",
    });
    setEditErrors({});
    setError(null);
    setNotice(null);
  };

  const handleEdit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (editingId === null) {
      return;
    }
    setError(null);
    setNotice(null);
    setEditErrors({});

    setEditSaving(true);
    try {
      const payload: Record<string, unknown> = {
        full_name: editForm.fullName.trim(),
        gender: editForm.gender || null,
        birth_place: editForm.birthPlace.trim() || null,
        birth_date: editForm.birthDate || null,
        marital_status: editForm.maritalStatus.trim() || null,
        occupation: editForm.occupation.trim() || null,
        relationship_to_head: editForm.relationship.trim() || null,
        resident_status: editForm.residentStatus,
        is_household_head: editForm.isHead,
        notes: editForm.notes.trim() || null,
      };

      if (isWarga && !canWrite) {
        delete payload.gender;
        delete payload.birth_place;
        delete payload.birth_date;
        delete payload.relationship_to_head;
        delete payload.resident_status;
        delete payload.is_household_head;
        payload.occupation = editForm.occupation.trim() || null;
        payload.marital_status = editForm.maritalStatus.trim() || null;
      }

      if (editForm.phone.trim() !== "") {
        payload.phone = editForm.phone.trim();
      }

      const updated = await updateResident(editingId, payload);
      setNotice(`Data warga ${updated.fullName} berhasil diperbarui.`);
      setEditingId(null);
      reload();
    } catch (caught) {
      setError(getApiErrorMessage(caught, "Gagal memperbarui data warga."));
      setEditErrors(getApiFieldErrors(caught));
    } finally {
      setEditSaving(false);
    }
  };

  const handleDelete = async (resident: ResidentItem) => {
    if (
      typeof window !== "undefined" &&
      !window.confirm(
        `Hapus warga ${resident.fullName}? Warga dengan riwayat peristiwa/dokumen tidak dapat dihapus.`,
      )
    ) {
      return;
    }
    setError(null);
    setNotice(null);
    try {
      await deleteResident(resident.id);
      setNotice("Warga berhasil dihapus.");
      if (selectedId === resident.id) {
        setSelectedId(null);
      }
      if (editingId === resident.id) {
        setEditingId(null);
      }
      reload();
    } catch (caught) {
      setError(getApiErrorMessage(caught, "Gagal menghapus warga."));
    }
  };

  const handleDocUpload = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (selectedId === null || docForm.file === null) {
      setDocErrors({ file: "Pilih berkas dokumen." });
      return;
    }
    setDocErrors({});
    setError(null);
    setNotice(null);
    setDocUploading(true);
    try {
      await uploadResidentDocument(selectedId, {
        file: docForm.file,
        documentType: docForm.documentType.trim() || "lainnya",
        documentDate: docForm.documentDate || undefined,
        notes: docForm.notes.trim() || undefined,
      });
      setDocForm({
        file: null,
        documentType: "ktp",
        documentDate: "",
        notes: "",
      });
      setNotice("Dokumen warga berhasil diunggah.");
      reload();
    } catch (caught) {
      setDocErrors(getApiFieldErrors(caught));
      if (Object.keys(getApiFieldErrors(caught)).length === 0) {
        setError(getApiErrorMessage(caught, "Gagal mengunggah dokumen."));
      }
    } finally {
      setDocUploading(false);
    }
  };

  const selectedResident =
    residents?.find((item) => item.id === selectedId) ?? null;

  return (
    <div className="flex flex-col gap-6">
      <Card>
        <CardHeader>
          <div className="flex flex-wrap items-start justify-between gap-2">
            <div>
              <CardTitle>Data Warga</CardTitle>
              <CardDescription>
                Pencarian/filter berdasarkan RT, status, gender, KK, dan nama.
                Identitas ditampilkan tersamar.
              </CardDescription>
            </div>
            <Button type="button" variant="outline" size="sm" onClick={reload}>
              <RefreshCw aria-hidden="true" />
              Muat ulang
            </Button>
          </div>
        </CardHeader>
        <CardContent className="flex flex-col gap-4">
          {notice && (
            <Alert>
              <AlertDescription>{notice}</AlertDescription>
            </Alert>
          )}
          {error && (
            <Alert variant="destructive">
              <AlertDescription>{error}</AlertDescription>
            </Alert>
          )}

          <div className="grid gap-3 sm:grid-cols-4">
            <div className="grid gap-2">
              <Label htmlFor="res_filter_rt">Filter RT</Label>
              <Select
                id="res_filter_rt"
                value={filterRtId}
                onChange={(event) => {
                  setPage(1);
                  setFilterRtId(event.target.value);
                }}
              >
                <option value="">Semua RT</option>
                {rts.map((rt) => (
                  <option key={rt.id} value={rt.id}>
                    RT {rt.rtNumber}
                  </option>
                ))}
              </Select>
            </div>
            <div className="grid gap-2">
              <Label htmlFor="res_filter_status">Status warga</Label>
              <Select
                id="res_filter_status"
                value={filterStatus}
                onChange={(event) => {
                  setPage(1);
                  setFilterStatus(event.target.value);
                }}
              >
                <option value="">Semua status</option>
                {RESIDENT_STATUSES.map((status) => (
                  <option key={status} value={status}>
                    {status}
                  </option>
                ))}
              </Select>
            </div>
            <div className="grid gap-2">
              <Label htmlFor="res_filter_gender">Jenis kelamin</Label>
              <Select
                id="res_filter_gender"
                value={filterGender}
                onChange={(event) => {
                  setPage(1);
                  setFilterGender(event.target.value);
                }}
              >
                <option value="">Semua</option>
                <option value="L">Laki-laki</option>
                <option value="P">Perempuan</option>
              </Select>
            </div>
            <div className="grid gap-2">
              <Label htmlFor="res_filter_q">Pencarian nama</Label>
              <Input
                id="res_filter_q"
                value={filterQuery}
                onChange={(event) => {
                  setPage(1);
                  setFilterQuery(event.target.value);
                }}
              />
            </div>
          </div>

          {canWrite && (
            <form
              className="flex flex-col gap-3 rounded-lg border p-3"
              onSubmit={handleCreate}
              noValidate
            >
              <p className="text-sm font-medium">Tambah warga</p>
              <div className="grid gap-4 sm:grid-cols-3">
                <div className="grid gap-2 sm:col-span-3">
                  <Label htmlFor="res_create_hh">KK tujuan</Label>
                  <Select
                    id="res_create_hh"
                    value={createForm.householdId}
                    onChange={(event) =>
                      setCreateForm((previous) => ({
                        ...previous,
                        householdId: event.target.value,
                      }))
                    }
                    aria-invalid={createErrors.household_id ? true : undefined}
                    disabled={creating}
                  >
                    <option value="">Pilih KK</option>
                    {households.map((household) => (
                      <option key={household.id} value={household.id}>
                        KK {household.maskedKk ?? household.id} ·{" "}
                        {rtLabel(household.rtId)}
                      </option>
                    ))}
                  </Select>
                  {createErrors.household_id && (
                    <p className="text-sm text-destructive">
                      {createErrors.household_id}
                    </p>
                  )}
                </div>
                <div className="grid gap-2">
                  <Label htmlFor="res_create_nik">NIK (16 digit)</Label>
                  <Input
                    id="res_create_nik"
                    inputMode="numeric"
                    maxLength={16}
                    autoComplete="off"
                    value={createForm.nik}
                    onChange={(event) =>
                      setCreateForm((previous) => ({
                        ...previous,
                        nik: event.target.value,
                      }))
                    }
                    aria-invalid={createErrors.nik ? true : undefined}
                    disabled={creating}
                  />
                  {createErrors.nik && (
                    <p className="text-sm text-destructive">
                      {createErrors.nik}
                    </p>
                  )}
                </div>
                <div className="grid gap-2">
                  <Label htmlFor="res_create_name">Nama lengkap</Label>
                  <Input
                    id="res_create_name"
                    value={createForm.fullName}
                    onChange={(event) =>
                      setCreateForm((previous) => ({
                        ...previous,
                        fullName: event.target.value,
                      }))
                    }
                    aria-invalid={createErrors.full_name ? true : undefined}
                    disabled={creating}
                  />
                  {createErrors.full_name && (
                    <p className="text-sm text-destructive">
                      {createErrors.full_name}
                    </p>
                  )}
                </div>
                <div className="grid gap-2">
                  <Label htmlFor="res_create_gender">Jenis kelamin</Label>
                  <Select
                    id="res_create_gender"
                    value={createForm.gender}
                    onChange={(event) =>
                      setCreateForm((previous) => ({
                        ...previous,
                        gender: event.target.value,
                      }))
                    }
                    disabled={creating}
                  >
                    <option value="">Tidak diisi</option>
                    <option value="L">Laki-laki</option>
                    <option value="P">Perempuan</option>
                  </Select>
                </div>
                <div className="grid gap-2">
                  <Label htmlFor="res_create_birth_place">Tempat lahir</Label>
                  <Input
                    id="res_create_birth_place"
                    value={createForm.birthPlace}
                    onChange={(event) =>
                      setCreateForm((previous) => ({
                        ...previous,
                        birthPlace: event.target.value,
                      }))
                    }
                    disabled={creating}
                  />
                </div>
                <div className="grid gap-2">
                  <Label htmlFor="res_create_birth_date">Tanggal lahir</Label>
                  <Input
                    id="res_create_birth_date"
                    type="date"
                    value={createForm.birthDate}
                    onChange={(event) =>
                      setCreateForm((previous) => ({
                        ...previous,
                        birthDate: event.target.value,
                      }))
                    }
                    aria-invalid={createErrors.birth_date ? true : undefined}
                    disabled={creating}
                  />
                </div>
                <div className="grid gap-2">
                  <Label htmlFor="res_create_marital">Status pernikahan</Label>
                  <Input
                    id="res_create_marital"
                    value={createForm.maritalStatus}
                    onChange={(event) =>
                      setCreateForm((previous) => ({
                        ...previous,
                        maritalStatus: event.target.value,
                      }))
                    }
                    disabled={creating}
                    placeholder="menikah / belum menikah"
                  />
                </div>
                <div className="grid gap-2">
                  <Label htmlFor="res_create_occupation">Pekerjaan</Label>
                  <Input
                    id="res_create_occupation"
                    value={createForm.occupation}
                    onChange={(event) =>
                      setCreateForm((previous) => ({
                        ...previous,
                        occupation: event.target.value,
                      }))
                    }
                    disabled={creating}
                  />
                </div>
                <div className="grid gap-2">
                  <Label htmlFor="res_create_relationship">
                    Hubungan dengan kepala
                  </Label>
                  <Input
                    id="res_create_relationship"
                    value={createForm.relationship}
                    onChange={(event) =>
                      setCreateForm((previous) => ({
                        ...previous,
                        relationship: event.target.value,
                      }))
                    }
                    disabled={creating}
                  />
                </div>
                <div className="grid gap-2">
                  <Label htmlFor="res_create_phone">Nomor HP (opsional)</Label>
                  <Input
                    id="res_create_phone"
                    type="tel"
                    value={createForm.phone}
                    onChange={(event) =>
                      setCreateForm((previous) => ({
                        ...previous,
                        phone: event.target.value,
                      }))
                    }
                    aria-invalid={createErrors.phone ? true : undefined}
                    disabled={creating}
                  />
                </div>
                <div className="grid gap-2">
                  <Label htmlFor="res_create_status">Status warga</Label>
                  <Select
                    id="res_create_status"
                    value={createForm.residentStatus}
                    onChange={(event) =>
                      setCreateForm((previous) => ({
                        ...previous,
                        residentStatus: event.target.value,
                      }))
                    }
                    disabled={creating}
                  >
                    {RESIDENT_STATUSES.map((status) => (
                      <option key={status} value={status}>
                        {status}
                      </option>
                    ))}
                  </Select>
                </div>
                <label className="flex items-end gap-2 pb-1 text-sm">
                  <input
                    type="checkbox"
                    checked={createForm.isHead}
                    onChange={(event) =>
                      setCreateForm((previous) => ({
                        ...previous,
                        isHead: event.target.checked,
                      }))
                    }
                    disabled={creating}
                  />
                  Kepala keluarga
                </label>
                <div className="grid gap-2 sm:col-span-3">
                  <Label htmlFor="res_create_notes">Catatan</Label>
                  <Textarea
                    id="res_create_notes"
                    value={createForm.notes}
                    onChange={(event) =>
                      setCreateForm((previous) => ({
                        ...previous,
                        notes: event.target.value,
                      }))
                    }
                    disabled={creating}
                  />
                </div>
              </div>
              <div>
                <Button type="submit" size="sm" disabled={creating}>
                  <Plus aria-hidden="true" />
                  {creating ? "Menyimpan..." : "Tambah warga"}
                </Button>
              </div>
            </form>
          )}

          {editingId !== null && (
            <form
              className="flex flex-col gap-3 rounded-lg border border-primary/30 p-3"
              onSubmit={handleEdit}
              noValidate
            >
              <div className="flex items-center justify-between">
                <p className="text-sm font-medium">
                  Ubah warga #{editingId}
                  {isWarga && !canWrite
                    ? " (warga hanya dapat mengubah pekerjaan, status pernikahan, nomor HP, dan catatan)"
                    : ""}
                </p>
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  onClick={() => setEditingId(null)}
                  disabled={editSaving}
                >
                  <X aria-hidden="true" />
                  Tutup
                </Button>
              </div>
              <div className="grid gap-4 sm:grid-cols-3">
                <div className="grid gap-2">
                  <Label htmlFor="res_edit_name">Nama lengkap</Label>
                  <Input
                    id="res_edit_name"
                    value={editForm.fullName}
                    onChange={(event) =>
                      setEditForm((previous) => ({
                        ...previous,
                        fullName: event.target.value,
                      }))
                    }
                    aria-invalid={editErrors.full_name ? true : undefined}
                    disabled={editSaving}
                  />
                  {editErrors.full_name && (
                    <p className="text-sm text-destructive">
                      {editErrors.full_name}
                    </p>
                  )}
                </div>
                {(!isWarga || canWrite) && (
                  <>
                    <div className="grid gap-2">
                      <Label htmlFor="res_edit_gender">Jenis kelamin</Label>
                      <Select
                        id="res_edit_gender"
                        value={editForm.gender}
                        onChange={(event) =>
                          setEditForm((previous) => ({
                            ...previous,
                            gender: event.target.value,
                          }))
                        }
                        disabled={editSaving}
                      >
                        <option value="">Tidak diisi</option>
                        <option value="L">Laki-laki</option>
                        <option value="P">Perempuan</option>
                      </Select>
                    </div>
                    <div className="grid gap-2">
                      <Label htmlFor="res_edit_birth_place">Tempat lahir</Label>
                      <Input
                        id="res_edit_birth_place"
                        value={editForm.birthPlace}
                        onChange={(event) =>
                          setEditForm((previous) => ({
                            ...previous,
                            birthPlace: event.target.value,
                          }))
                        }
                        disabled={editSaving}
                      />
                    </div>
                    <div className="grid gap-2">
                      <Label htmlFor="res_edit_birth_date">Tanggal lahir</Label>
                      <Input
                        id="res_edit_birth_date"
                        type="date"
                        value={editForm.birthDate}
                        onChange={(event) =>
                          setEditForm((previous) => ({
                            ...previous,
                            birthDate: event.target.value,
                          }))
                        }
                        disabled={editSaving}
                      />
                    </div>
                    <div className="grid gap-2">
                      <Label htmlFor="res_edit_relationship">
                        Hubungan dengan kepala
                      </Label>
                      <Input
                        id="res_edit_relationship"
                        value={editForm.relationship}
                        onChange={(event) =>
                          setEditForm((previous) => ({
                            ...previous,
                            relationship: event.target.value,
                          }))
                        }
                        disabled={editSaving}
                      />
                    </div>
                    <div className="grid gap-2">
                      <Label htmlFor="res_edit_status">Status warga</Label>
                      <Select
                        id="res_edit_status"
                        value={editForm.residentStatus}
                        onChange={(event) =>
                          setEditForm((previous) => ({
                            ...previous,
                            residentStatus: event.target.value,
                          }))
                        }
                        aria-invalid={
                          editErrors.resident_status ? true : undefined
                        }
                        disabled={editSaving}
                      >
                        {RESIDENT_STATUSES.map((status) => (
                          <option key={status} value={status}>
                            {status}
                          </option>
                        ))}
                      </Select>
                      {editErrors.resident_status && (
                        <p className="text-sm text-destructive">
                          {editErrors.resident_status}
                        </p>
                      )}
                    </div>
                    <label className="flex items-end gap-2 pb-1 text-sm">
                      <input
                        type="checkbox"
                        checked={editForm.isHead}
                        onChange={(event) =>
                          setEditForm((previous) => ({
                            ...previous,
                            isHead: event.target.checked,
                          }))
                        }
                        disabled={editSaving}
                      />
                      Kepala keluarga
                    </label>
                  </>
                )}
                <div className="grid gap-2">
                  <Label htmlFor="res_edit_marital">Status pernikahan</Label>
                  <Input
                    id="res_edit_marital"
                    value={editForm.maritalStatus}
                    onChange={(event) =>
                      setEditForm((previous) => ({
                        ...previous,
                        maritalStatus: event.target.value,
                      }))
                    }
                    disabled={editSaving}
                  />
                </div>
                <div className="grid gap-2">
                  <Label htmlFor="res_edit_occupation">Pekerjaan</Label>
                  <Input
                    id="res_edit_occupation"
                    value={editForm.occupation}
                    onChange={(event) =>
                      setEditForm((previous) => ({
                        ...previous,
                        occupation: event.target.value,
                      }))
                    }
                    disabled={editSaving}
                  />
                </div>
                <div className="grid gap-2">
                  <Label htmlFor="res_edit_phone">Nomor HP baru (opsional)</Label>
                  <Input
                    id="res_edit_phone"
                    type="tel"
                    value={editForm.phone}
                    onChange={(event) =>
                      setEditForm((previous) => ({
                        ...previous,
                        phone: event.target.value,
                      }))
                    }
                    aria-invalid={editErrors.phone ? true : undefined}
                    disabled={editSaving}
                  />
                  {editErrors.phone && (
                    <p className="text-sm text-destructive">
                      {editErrors.phone}
                    </p>
                  )}
                </div>
                <div className="grid gap-2 sm:col-span-3">
                  <Label htmlFor="res_edit_notes">Catatan</Label>
                  <Textarea
                    id="res_edit_notes"
                    value={editForm.notes}
                    onChange={(event) =>
                      setEditForm((previous) => ({
                        ...previous,
                        notes: event.target.value,
                      }))
                    }
                    disabled={editSaving}
                  />
                </div>
              </div>
              <div>
                <Button type="submit" size="sm" disabled={editSaving}>
                  {editSaving ? "Menyimpan..." : "Simpan perubahan warga"}
                </Button>
              </div>
            </form>
          )}

          {residents === null && (
            <div className="flex flex-col gap-2">
              <Skeleton className="h-14 w-full" />
              <Skeleton className="h-14 w-full" />
            </div>
          )}

          {residents !== null && residents.length === 0 && !error && (
            <Alert>
              <AlertDescription>
                Belum ada data warga pada filter ini.
              </AlertDescription>
            </Alert>
          )}

          {residents !== null && residents.length > 0 && (
            <div className="overflow-x-auto">
              <table className="w-full min-w-[880px] text-left text-sm">
                <thead className="border-b text-muted-foreground">
                  <tr>
                    <th className="py-2 pr-3 font-medium">ID</th>
                    <th className="py-2 pr-3 font-medium">Nama</th>
                    <th className="py-2 pr-3 font-medium">NIK</th>
                    <th className="py-2 pr-3 font-medium">RT</th>
                    <th className="py-2 pr-3 font-medium">Status</th>
                    <th className="py-2 pr-3 font-medium">HP</th>
                    <th className="py-2 font-medium">Aksi</th>
                  </tr>
                </thead>
                <tbody>
                  {residents.map((resident) => (
                    <tr key={resident.id} className="border-b last:border-b-0">
                      <td className="py-2 pr-3">{resident.id}</td>
                      <td className="py-2 pr-3">
                        <span className="font-medium">
                          {resident.fullName}
                        </span>
                        {resident.isHouseholdHead && (
                          <Badge
                            variant="secondary"
                            className="ml-2"
                          >
                            Kepala KK
                          </Badge>
                        )}
                        <p className="text-xs text-muted-foreground">
                          {[resident.gender, resident.occupation]
                            .filter(Boolean)
                            .join(" · ") || "-"}
                        </p>
                      </td>
                      <td className="py-2 pr-3">{resident.maskedNik ?? "-"}</td>
                      <td className="py-2 pr-3">
                        {rtLabel(resident.rtId)}
                      </td>
                      <td className="py-2 pr-3">
                        <Badge variant="outline">
                          {resident.residentStatus}
                        </Badge>
                      </td>
                      <td className="py-2 pr-3">
                        {resident.maskedPhone ?? "-"}
                      </td>
                      <td className="py-2">
                        <div className="flex flex-wrap gap-2">
                          <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => {
                              setSelectedId(resident.id);
                              setSelectedEvents(null);
                              setDocuments(null);
                              setDetailError(null);
                            }}
                          >
                            Detail
                          </Button>
                          {(canWrite || (isWarga && !canWrite)) && (
                            <Button
                              type="button"
                              variant="outline"
                              size="sm"
                              onClick={() => startEdit(resident)}
                            >
                              <Pencil aria-hidden="true" />
                              Ubah
                            </Button>
                          )}
                          {canWrite && (
                            <Button
                              type="button"
                              variant="destructive"
                              size="sm"
                              onClick={() => void handleDelete(resident)}
                            >
                              <Trash2 aria-hidden="true" />
                              Hapus
                            </Button>
                          )}
                        </div>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}

          {meta.last_page > 1 && (
            <div className="flex items-center justify-between text-sm">
              <span className="text-muted-foreground">
                Halaman {meta.current_page} dari {meta.last_page} ({meta.total}{" "}
                data)
              </span>
              <div className="flex gap-2">
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  disabled={page <= 1}
                  onClick={() => setPage((current) => Math.max(1, current - 1))}
                >
                  Sebelumnya
                </Button>
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  disabled={page >= meta.last_page}
                  onClick={() => setPage((current) => current + 1)}
                >
                  Berikutnya
                </Button>
              </div>
            </div>
          )}
        </CardContent>
      </Card>

      {selectedResident && (
        <Card>
          <CardHeader>
            <CardTitle>
              Detail warga {selectedResident.fullName}
            </CardTitle>
            <CardDescription>
              NIK {selectedResident.maskedNik ?? "-"} ·{" "}
              {rtLabel(selectedResident.rtId)} · status{" "}
              {selectedResident.residentStatus}
              {selectedResident.birthPlace || selectedResident.birthDate
                ? ` · lahir ${selectedResident.birthPlace ?? ""}${selectedResident.birthDate ? `, ${formatDate(selectedResident.birthDate)}` : ""}`
                : ""}
            </CardDescription>
          </CardHeader>
          <CardContent className="flex flex-col gap-4">
            {detailError && (
              <Alert variant="destructive">
                <AlertDescription>{detailError}</AlertDescription>
              </Alert>
            )}

            {canSeeEvents && (
              <div className="flex flex-col gap-2">
                <h3 className="text-sm font-medium">Riwayat peristiwa</h3>
                {selectedEvents === null && (
                  <Skeleton className="h-10 w-full" />
                )}
                {selectedEvents !== null &&
                  selectedEvents.length === 0 && (
                    <p className="text-sm text-muted-foreground">
                      Belum ada peristiwa tercatat.
                    </p>
                  )}
                {selectedEvents !== null &&
                  selectedEvents.length > 0 && (
                    <div className="overflow-x-auto">
                      <table className="w-full min-w-[560px] text-left text-sm">
                        <thead className="border-b text-muted-foreground">
                          <tr>
                            <th className="py-2 pr-3 font-medium">Tanggal</th>
                            <th className="py-2 pr-3 font-medium">Jenis</th>
                            <th className="py-2 pr-3 font-medium">
                              Asal/Tujuan
                            </th>
                            <th className="py-2 font-medium">Catatan</th>
                          </tr>
                        </thead>
                        <tbody>
                          {selectedEvents.map((event) => (
                            <tr
                              key={event.id}
                              className="border-b last:border-b-0"
                            >
                              <td className="py-2 pr-3">
                                {event.eventDate
                                  ? formatDate(event.eventDate)
                                  : "-"}
                              </td>
                              <td className="py-2 pr-3">
                                {event.eventType}
                              </td>
                              <td className="py-2 pr-3">
                                {[
                                  event.originAddress,
                                  event.destinationAddress,
                                ]
                                  .filter(Boolean)
                                  .join(" → ") || "-"}
                              </td>
                              <td className="py-2">{event.notes || "-"}</td>
                            </tr>
                          ))}
                        </tbody>
                      </table>
                    </div>
                  )}
              </div>
            )}

            <div className="flex flex-col gap-3 border-t pt-4">
              <h3 className="flex items-center gap-2 text-sm font-medium">
                <FileUp className="size-4" aria-hidden="true" />
                Dokumen warga
              </h3>
              {documents === null && (
                <Skeleton className="h-10 w-full" />
              )}
              {documents !== null &&
                documents.length === 0 &&
                !detailError && (
                  <p className="text-sm text-muted-foreground">
                    Belum ada dokumen untuk warga ini.
                  </p>
                )}
              {documents !== null && documents.length > 0 && (
                <div className="overflow-x-auto">
                  <table className="w-full min-w-[640px] text-left text-sm">
                    <thead className="border-b text-muted-foreground">
                      <tr>
                        <th className="py-2 pr-3 font-medium">Tipe</th>
                        <th className="py-2 pr-3 font-medium">Tanggal</th>
                        <th className="py-2 pr-3 font-medium">Ukuran</th>
                        <th className="py-2 pr-3 font-medium">Catatan</th>
                        <th className="py-2 font-medium">Unduh</th>
                      </tr>
                    </thead>
                    <tbody>
                      {documents.map((document) => (
                        <tr
                          key={document.id}
                          className="border-b last:border-b-0"
                        >
                          <td className="py-2 pr-3">
                            {document.documentType}
                          </td>
                          <td className="py-2 pr-3">
                            {document.documentDate
                              ? formatDate(document.documentDate)
                              : "-"}
                          </td>
                          <td className="py-2 pr-3">
                            {document.sizeBytes !== null
                              ? `${document.sizeBytes} B`
                              : "-"}
                          </td>
                          <td className="py-2 pr-3">{document.notes || "-"}</td>
                          <td className="py-2">
                            <a
                              className="underline underline-offset-4"
                              href={buildApiUrl(document.downloadUrl)}
                              target="_blank"
                              rel="noopener noreferrer"
                            >
                              Unduh
                            </a>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}

              {canWrite && (
                <form
                  className="flex flex-col gap-3 rounded-lg border bg-muted/30 p-3"
                  onSubmit={handleDocUpload}
                  noValidate
                >
                  <p className="text-sm font-medium">Unggah dokumen</p>
                  <div className="grid gap-3 sm:grid-cols-3">
                    <div className="grid gap-2">
                      <Label htmlFor="doc_type">Tipe dokumen</Label>
                      <Input
                        id="doc_type"
                        value={docForm.documentType}
                        onChange={(event) =>
                          setDocForm((previous) => ({
                            ...previous,
                            documentType: event.target.value,
                          }))
                        }
                        aria-invalid={docErrors.document_type ? true : undefined}
                        disabled={docUploading}
                        placeholder="ktp / akta / kks"
                      />
                      {docErrors.document_type && (
                        <p className="text-sm text-destructive">
                          {docErrors.document_type}
                        </p>
                      )}
                    </div>
                    <div className="grid gap-2">
                      <Label htmlFor="doc_date">Tanggal dokumen</Label>
                      <Input
                        id="doc_date"
                        type="date"
                        value={docForm.documentDate}
                        onChange={(event) =>
                          setDocForm((previous) => ({
                            ...previous,
                            documentDate: event.target.value,
                          }))
                        }
                        aria-invalid={docErrors.document_date ? true : undefined}
                        disabled={docUploading}
                      />
                      {docErrors.document_date && (
                        <p className="text-sm text-destructive">
                          {docErrors.document_date}
                        </p>
                      )}
                    </div>
                    <div className="grid gap-2">
                      <Label htmlFor="doc_file">Berkas (PDF/JPG/PNG/WEBP)</Label>
                      <Input
                        id="doc_file"
                        type="file"
                        accept=".pdf,.jpg,.jpeg,.png,.webp"
                        onChange={(event) =>
                          setDocForm((previous) => ({
                            ...previous,
                            file: event.target.files?.[0] ?? null,
                          }))
                        }
                        aria-invalid={docErrors.file ? true : undefined}
                        disabled={docUploading}
                      />
                      {docErrors.file && (
                        <p className="text-sm text-destructive">
                          {docErrors.file}
                        </p>
                      )}
                    </div>
                    <div className="grid gap-2 sm:col-span-3">
                      <Label htmlFor="doc_notes">Catatan</Label>
                      <Textarea
                        id="doc_notes"
                        value={docForm.notes}
                        onChange={(event) =>
                          setDocForm((previous) => ({
                            ...previous,
                            notes: event.target.value,
                          }))
                        }
                        disabled={docUploading}
                      />
                    </div>
                  </div>
                  <div>
                    <Button
                      type="submit"
                      size="sm"
                      disabled={docUploading || docForm.file === null}
                    >
                      {docUploading ? "Mengunggah..." : "Unggah dokumen"}
                    </Button>
                  </div>
                </form>
              )}
            </div>
          </CardContent>
        </Card>
      )}
    </div>
  );
}
