"use client";

import { useCallback, useEffect, useState, type FormEvent } from "react";
import {
  CalendarPlus,
  Eye,
  Pencil,
  Plus,
  RefreshCw,
  Trash2,
  X,
} from "lucide-react";
import { ResidentEventForm } from "@/components/data/resident-event-form";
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
import { formatDate } from "@/lib/format";
import type {
  HouseItem,
  HouseholdItem,
  PageMeta,
  ResidentEventItem,
  ResidentItem,
  RtItem,
} from "@/lib/population/types";
import {
  createHousehold,
  deleteHousehold,
  listHouseholds,
  updateHousehold,
} from "@/services/population.service";
import {
  listHouseholdEvents,
  listResidents,
} from "@/services/population.service";
import { listHouses, listRts } from "@/services/region.service";

const WRITE_ROLES = ["sekretaris_rw", "ketua_rt", "sekretaris_rt"];
const EVENT_LABELS: Record<string, string> = {
  birth: "Kelahiran",
  death: "Kematian",
  move_in: "Pindah masuk",
  move_out: "Pindah keluar",
};
const HOUSEHOLD_STATUSES = ["active", "inactive", "moved_out", "archived"];

const EMPTY_CREATE = {
  rtId: "",
  houseId: "",
  kkNumber: "",
  householdStatus: "active",
  addressOverride: "",
  movedInAt: "",
  notes: "",
};

const EMPTY_EDIT = {
  houseId: "",
  kkNumber: "",
  headResidentId: "",
  householdStatus: "active",
  addressOverride: "",
  movedInAt: "",
  movedOutAt: "",
  notes: "",
};

export function HouseholdsSection({ user }: { user: AuthUser }) {
  const canWrite = user.roles.some((role) => WRITE_ROLES.includes(role.code));
  const isWarga = user.roles.some((role) => role.code === "warga");
  const canViewEvents = user.roles.some((role) => role.code !== "warga");
  const canWriteEvents = canWrite;

  const [rts, setRts] = useState<RtItem[]>([]);
  const [houses, setHouses] = useState<HouseItem[]>([]);
  const [households, setHouseholds] = useState<HouseholdItem[] | null>(null);
  const [meta, setMeta] = useState<PageMeta>({
    current_page: 1,
    last_page: 1,
    per_page: 25,
    total: 0,
  });
  const [page, setPage] = useState(1);
  const [filterRtId, setFilterRtId] = useState("");
  const [filterStatus, setFilterStatus] = useState("");
  const [filterQuery, setFilterQuery] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [reloadKey, setReloadKey] = useState(0);

  const [createForm, setCreateForm] = useState(EMPTY_CREATE);
  const [creating, setCreating] = useState(false);
  const [createErrors, setCreateErrors] = useState<Record<string, string>>({});

  const [editingId, setEditingId] = useState<number | null>(null);
  const [editForm, setEditForm] = useState(EMPTY_EDIT);
  const [editSaving, setEditSaving] = useState(false);
  const [editErrors, setEditErrors] = useState<Record<string, string>>({});

  const [selectedId, setSelectedId] = useState<number | null>(null);
  const [selectedResidents, setSelectedResidents] = useState<ResidentItem[] | null>(
    null,
  );
  const [selectedEvents, setSelectedEvents] = useState<ResidentEventItem[] | null>(
    null,
  );
  const [detailError, setDetailError] = useState<string | null>(null);

  const reload = useCallback(() => {
    setReloadKey((key) => key + 1);
  }, []);

  useEffect(() => {
    let active = true;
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
    listHouses({ per_page: 100 })
      .then((result) => {
        if (active) {
          setHouses(result.items);
        }
      })
      .catch(() => {
        if (active) {
          setHouses([]);
        }
      });
    return () => {
      active = false;
    };
  }, [reloadKey]);

  useEffect(() => {
    let active = true;
    listHouseholds({
      rt_id: filterRtId === "" ? undefined : Number(filterRtId),
      status: filterStatus || undefined,
      q: filterQuery.trim() || undefined,
      page,
      per_page: 25,
    })
      .then((result) => {
        if (active) {
          setHouseholds(result.items);
          setMeta(result.meta);
          setError(null);
        }
      })
      .catch((caught) => {
        if (active) {
          setHouseholds([]);
          setError(getApiErrorMessage(caught, "Gagal memuat data KK."));
        }
      });
    return () => {
      active = false;
    };
  }, [filterRtId, filterStatus, filterQuery, page, reloadKey]);

  useEffect(() => {
    if (selectedId === null) {
      return;
    }
    let active = true;

    listResidents({ household_id: selectedId, per_page: 100 })
      .then((result) => {
        if (active) {
          setSelectedResidents(result.items);
        }
      })
      .catch((caught) => {
        if (active) {
          setSelectedResidents([]);
          setDetailError(
            getApiErrorMessage(caught, "Gagal memuat anggota KK."),
          );
        }
      });

    if (canViewEvents) {
      listHouseholdEvents(selectedId, { per_page: 50 })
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

    return () => {
      active = false;
    };
  }, [selectedId, reloadKey, canViewEvents]);

  const rtLabel = (rtId: number) => {
    const rt = rts.find((item) => item.id === rtId);
    return rt ? `RT ${rt.rtNumber}` : `RT #${rtId}`;
  };

  const houseLabel = (houseId: number | null) => {
    if (houseId === null) {
      return "-";
    }
    const house = houses.find((item) => item.id === houseId);
    if (!house) {
      return `Rumah #${houseId}`;
    }
    return [house.houseCode, house.streetName, house.houseNumber]
      .filter(Boolean)
      .join(" · ");
  };

  const handleCreate = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    setError(null);
    setNotice(null);
    setCreateErrors({});

    const rtId = Number(createForm.rtId);
    if (!Number.isInteger(rtId) || rtId <= 0) {
      setCreateErrors({ rt_id: "Pilih RT tujuan." });
      return;
    }
    if (!/^\d{16}$/.test(createForm.kkNumber.trim())) {
      setCreateErrors({ kk_number: "Nomor KK harus 16 digit angka." });
      return;
    }

    setCreating(true);
    try {
      const created = await createHousehold({
        rt_id: rtId,
        house_id: createForm.houseId === "" ? null : Number(createForm.houseId),
        kk_number: createForm.kkNumber.trim(),
        household_status: createForm.householdStatus,
        address_override: createForm.addressOverride.trim() || null,
        moved_in_at: createForm.movedInAt || null,
        notes: createForm.notes.trim() || null,
      });
      setCreateForm(EMPTY_CREATE);
      setNotice(`KK ${created.maskedKk ?? created.id} berhasil ditambahkan.`);
      setSelectedId(created.id);
      reload();
    } catch (caught) {
      setError(getApiErrorMessage(caught, "Gagal menambah KK."));
      setCreateErrors(getApiFieldErrors(caught));
    } finally {
      setCreating(false);
    }
  };

  const startEdit = (household: HouseholdItem) => {
    setEditingId(household.id);
    setEditForm({
      houseId: household.houseId !== null ? String(household.houseId) : "",
      kkNumber: "",
      headResidentId:
        household.headResidentId !== null
          ? String(household.headResidentId)
          : "",
      householdStatus: household.householdStatus,
      addressOverride: household.addressOverride ?? "",
      movedInAt: household.movedInAt ?? "",
      movedOutAt: household.movedOutAt ?? "",
      notes: household.notes ?? "",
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
      const payload: Parameters<typeof updateHousehold>[1] = {};
      payload.address_override = editForm.addressOverride.trim() || null;
      payload.notes = editForm.notes.trim() || null;

      if (canWrite) {
        if (editForm.householdStatus.trim() !== "") {
          payload.household_status = editForm.householdStatus;
        }
        payload.moved_in_at = editForm.movedInAt || null;
        payload.moved_out_at = editForm.movedOutAt || null;
        payload.house_id =
          editForm.houseId === "" ? null : Number(editForm.houseId);
        if (editForm.kkNumber.trim() !== "") {
          if (!/^\d{16}$/.test(editForm.kkNumber.trim())) {
            setEditErrors({ kk_number: "Nomor KK harus 16 digit angka." });
            setEditSaving(false);
            return;
          }
          payload.kk_number = editForm.kkNumber.trim();
        }
        if (editForm.headResidentId.trim() !== "") {
          payload.head_resident_id = Number(editForm.headResidentId);
        }
      }

      const updated = await updateHousehold(editingId, payload);
      setNotice(`KK ${updated.maskedKk ?? updated.id} berhasil diperbarui.`);
      setEditingId(null);
      reload();
    } catch (caught) {
      setError(getApiErrorMessage(caught, "Gagal memperbarui KK."));
      setEditErrors(getApiFieldErrors(caught));
    } finally {
      setEditSaving(false);
    }
  };

  const handleDelete = async (household: HouseholdItem) => {
    if (
      typeof window !== "undefined" &&
      !window.confirm(
        "Hapus KK ini? KK hanya dapat dihapus bila belum memiliki anggota warga.",
      )
    ) {
      return;
    }
    setError(null);
    setNotice(null);
    try {
      await deleteHousehold(household.id);
      setNotice("KK berhasil dihapus.");
      if (selectedId === household.id) {
        setSelectedId(null);
      }
      if (editingId === household.id) {
        setEditingId(null);
      }
      reload();
    } catch (caught) {
      setError(getApiErrorMessage(caught, "Gagal menghapus KK."));
    }
  };

  const selectedHousehold =
    households?.find((item) => item.id === selectedId) ?? null;
  const createHouses = houses.filter(
    (house) => String(house.rtId) === createForm.rtId,
  );

  return (
    <div className="flex flex-col gap-6">
      <Card>
        <CardHeader>
          <div className="flex flex-wrap items-start justify-between gap-2">
            <div>
              <CardTitle>Data KK</CardTitle>
              <CardDescription>
                Pencarian/filter berdasarkan RT, status, dan KK. Identitas KK
                ditampilkan tersamar.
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

          <div className="grid gap-3 sm:grid-cols-3">
            <div className="grid gap-2">
              <Label htmlFor="hh_filter_rt">Filter RT</Label>
              <Select
                id="hh_filter_rt"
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
              <Label htmlFor="hh_filter_status">Status KK</Label>
              <Select
                id="hh_filter_status"
                value={filterStatus}
                onChange={(event) => {
                  setPage(1);
                  setFilterStatus(event.target.value);
                }}
              >
                <option value="">Semua status</option>
                {HOUSEHOLD_STATUSES.map((status) => (
                  <option key={status} value={status}>
                    {status}
                  </option>
                ))}
              </Select>
            </div>
            <div className="grid gap-2">
              <Label htmlFor="hh_filter_q">Cari nama/alamat/catatan</Label>
              <Input
                id="hh_filter_q"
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
              <p className="text-sm font-medium">Tambah KK</p>
              <div className="grid gap-4 sm:grid-cols-3">
                <div className="grid gap-2">
                  <Label htmlFor="hh_create_rt">RT</Label>
                  <Select
                    id="hh_create_rt"
                    value={createForm.rtId}
                    onChange={(event) =>
                      setCreateForm((previous) => ({
                        ...previous,
                        rtId: event.target.value,
                        houseId: "",
                      }))
                    }
                    aria-invalid={createErrors.rt_id ? true : undefined}
                    disabled={creating}
                  >
                    <option value="">Pilih RT</option>
                    {rts.map((rt) => (
                      <option key={rt.id} value={rt.id}>
                        RT {rt.rtNumber}
                      </option>
                    ))}
                  </Select>
                  {createErrors.rt_id && (
                    <p className="text-sm text-destructive">
                      {createErrors.rt_id}
                    </p>
                  )}
                </div>
                <div className="grid gap-2">
                  <Label htmlFor="hh_create_house">Rumah (opsional)</Label>
                  <Select
                    id="hh_create_house"
                    value={createForm.houseId}
                    onChange={(event) =>
                      setCreateForm((previous) => ({
                        ...previous,
                        houseId: event.target.value,
                      }))
                    }
                    aria-invalid={createErrors.house_id ? true : undefined}
                    disabled={creating || createForm.rtId === ""}
                  >
                    <option value="">Tanpa rumah</option>
                    {createHouses.map((house) => (
                      <option key={house.id} value={house.id}>
                        {house.houseCode || `#${house.id}`} ·{" "}
                        {house.streetName ?? "-"}
                      </option>
                    ))}
                  </Select>
                  {createErrors.house_id && (
                    <p className="text-sm text-destructive">
                      {createErrors.house_id}
                    </p>
                  )}
                </div>
                <div className="grid gap-2">
                  <Label htmlFor="hh_create_kk">Nomor KK (16 digit)</Label>
                  <Input
                    id="hh_create_kk"
                    inputMode="numeric"
                    maxLength={16}
                    autoComplete="off"
                    value={createForm.kkNumber}
                    onChange={(event) =>
                      setCreateForm((previous) => ({
                        ...previous,
                        kkNumber: event.target.value,
                      }))
                    }
                    aria-invalid={createErrors.kk_number ? true : undefined}
                    disabled={creating}
                  />
                  {createErrors.kk_number && (
                    <p className="text-sm text-destructive">
                      {createErrors.kk_number}
                    </p>
                  )}
                </div>
                <div className="grid gap-2">
                  <Label htmlFor="hh_create_status">Status KK</Label>
                  <Select
                    id="hh_create_status"
                    value={createForm.householdStatus}
                    onChange={(event) =>
                      setCreateForm((previous) => ({
                        ...previous,
                        householdStatus: event.target.value,
                      }))
                    }
                    disabled={creating}
                  >
                    {HOUSEHOLD_STATUSES.map((status) => (
                      <option key={status} value={status}>
                        {status}
                      </option>
                    ))}
                  </Select>
                </div>
                <div className="grid gap-2">
                  <Label htmlFor="hh_create_moved_in">Tanggal masuk</Label>
                  <Input
                    id="hh_create_moved_in"
                    type="date"
                    value={createForm.movedInAt}
                    onChange={(event) =>
                      setCreateForm((previous) => ({
                        ...previous,
                        movedInAt: event.target.value,
                      }))
                    }
                    aria-invalid={createErrors.moved_in_at ? true : undefined}
                    disabled={creating}
                  />
                </div>
                <div className="grid gap-2">
                  <Label htmlFor="hh_create_address">
                    Alamat tambahan (opsional)
                  </Label>
                  <Input
                    id="hh_create_address"
                    value={createForm.addressOverride}
                    onChange={(event) =>
                      setCreateForm((previous) => ({
                        ...previous,
                        addressOverride: event.target.value,
                      }))
                    }
                    disabled={creating}
                  />
                </div>
                <div className="grid gap-2 sm:col-span-3">
                  <Label htmlFor="hh_create_notes">Catatan</Label>
                  <Textarea
                    id="hh_create_notes"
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
                  {creating ? "Menyimpan..." : "Tambah KK"}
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
                  Ubah KK #{editingId}
                  {isWarga
                    ? " (warga hanya dapat mengubah alamat tambahan dan catatan)"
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
                {canWrite && (
                  <>
                    <div className="grid gap-2">
                      <Label htmlFor="hh_edit_house">Rumah</Label>
                      <Select
                        id="hh_edit_house"
                        value={editForm.houseId}
                        onChange={(event) =>
                          setEditForm((previous) => ({
                            ...previous,
                            houseId: event.target.value,
                          }))
                        }
                        aria-invalid={editErrors.house_id ? true : undefined}
                        disabled={editSaving}
                      >
                        <option value="">Tanpa rumah</option>
                        {houses.map((house) => (
                          <option key={house.id} value={house.id}>
                            {rtLabel(house.rtId)} ·{" "}
                            {house.houseCode || `#${house.id}`}
                          </option>
                        ))}
                      </Select>
                      {editErrors.house_id && (
                        <p className="text-sm text-destructive">
                          {editErrors.house_id}
                        </p>
                      )}
                    </div>
                    <div className="grid gap-2">
                      <Label htmlFor="hh_edit_kk">
                        Nomor KK baru (opsional)
                      </Label>
                      <Input
                        id="hh_edit_kk"
                        inputMode="numeric"
                        maxLength={16}
                        autoComplete="off"
                        value={editForm.kkNumber}
                        onChange={(event) =>
                          setEditForm((previous) => ({
                            ...previous,
                            kkNumber: event.target.value,
                          }))
                        }
                        aria-invalid={editErrors.kk_number ? true : undefined}
                        disabled={editSaving}
                      />
                      {editErrors.kk_number && (
                        <p className="text-sm text-destructive">
                          {editErrors.kk_number}
                        </p>
                      )}
                    </div>
                    <div className="grid gap-2">
                      <Label htmlFor="hh_edit_head">
                        ID kepala keluarga (opsional)
                      </Label>
                      <Input
                        id="hh_edit_head"
                        type="number"
                        min={1}
                        inputMode="numeric"
                        value={editForm.headResidentId}
                        onChange={(event) =>
                          setEditForm((previous) => ({
                            ...previous,
                            headResidentId: event.target.value,
                          }))
                        }
                        aria-invalid={
                          editErrors.head_resident_id ? true : undefined
                        }
                        disabled={editSaving}
                      />
                      {editErrors.head_resident_id && (
                        <p className="text-sm text-destructive">
                          {editErrors.head_resident_id}
                        </p>
                      )}
                    </div>
                  </>
                )}
                <div className="grid gap-2">
                  <Label htmlFor="hh_edit_status">Status KK</Label>
                  <Select
                    id="hh_edit_status"
                    value={editForm.householdStatus}
                    onChange={(event) =>
                      setEditForm((previous) => ({
                        ...previous,
                        householdStatus: event.target.value,
                      }))
                    }
                    disabled={editSaving || isWarga}
                  >
                    {HOUSEHOLD_STATUSES.map((status) => (
                      <option key={status} value={status}>
                        {status}
                      </option>
                    ))}
                  </Select>
                </div>
                <div className="grid gap-2">
                  <Label htmlFor="hh_edit_moved_in">Tanggal masuk</Label>
                  <Input
                    id="hh_edit_moved_in"
                    type="date"
                    value={editForm.movedInAt}
                    onChange={(event) =>
                      setEditForm((previous) => ({
                        ...previous,
                        movedInAt: event.target.value,
                      }))
                    }
                    disabled={editSaving || isWarga}
                  />
                </div>
                <div className="grid gap-2">
                  <Label htmlFor="hh_edit_moved_out">Tanggal keluar</Label>
                  <Input
                    id="hh_edit_moved_out"
                    type="date"
                    value={editForm.movedOutAt}
                    onChange={(event) =>
                      setEditForm((previous) => ({
                        ...previous,
                        movedOutAt: event.target.value,
                      }))
                    }
                    aria-invalid={editErrors.moved_out_at ? true : undefined}
                    disabled={editSaving || isWarga}
                  />
                  {editErrors.moved_out_at && (
                    <p className="text-sm text-destructive">
                      {editErrors.moved_out_at}
                    </p>
                  )}
                </div>
                <div className="grid gap-2 sm:col-span-2">
                  <Label htmlFor="hh_edit_address">Alamat tambahan</Label>
                  <Input
                    id="hh_edit_address"
                    value={editForm.addressOverride}
                    onChange={(event) =>
                      setEditForm((previous) => ({
                        ...previous,
                        addressOverride: event.target.value,
                      }))
                    }
                    disabled={editSaving}
                  />
                </div>
                <div className="grid gap-2 sm:col-span-3">
                  <Label htmlFor="hh_edit_notes">Catatan</Label>
                  <Textarea
                    id="hh_edit_notes"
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
                  {editSaving ? "Menyimpan..." : "Simpan perubahan KK"}
                </Button>
              </div>
            </form>
          )}

          {households === null && (
            <div className="flex flex-col gap-2">
              <Skeleton className="h-14 w-full" />
              <Skeleton className="h-14 w-full" />
            </div>
          )}

          {households !== null && households.length === 0 && !error && (
            <Alert>
              <AlertDescription>
                Belum ada data KK pada filter ini.
              </AlertDescription>
            </Alert>
          )}

          {households !== null && households.length > 0 && (
            <div className="overflow-x-auto">
              <table className="w-full min-w-[860px] text-left text-sm">
                <thead className="border-b text-muted-foreground">
                  <tr>
                    <th className="py-2 pr-3 font-medium">ID</th>
                    <th className="py-2 pr-3 font-medium">Nomor KK</th>
                    <th className="py-2 pr-3 font-medium">Kepala</th>
                    <th className="py-2 pr-3 font-medium">RT</th>
                    <th className="py-2 pr-3 font-medium">Rumah</th>
                    <th className="py-2 pr-3 font-medium">Status</th>
                    <th className="py-2 pr-3 font-medium">Anggota</th>
                    <th className="py-2 font-medium">Aksi</th>
                  </tr>
                </thead>
                <tbody>
                  {households.map((household) => (
                    <tr key={household.id} className="border-b last:border-b-0">
                      <td className="py-2 pr-3">{household.id}</td>
                      <td className="py-2 pr-3 font-medium">
                        {household.maskedKk ?? "-"}
                      </td>
                      <td className="py-2 pr-3">
                        {household.headResident?.fullName ?? "-"}
                        {household.headResident?.maskedNik ? (
                          <p className="text-xs text-muted-foreground">
                            {household.headResident.maskedNik}
                          </p>
                        ) : null}
                      </td>
                      <td className="py-2 pr-3">
                        {rtLabel(household.rtId)}
                      </td>
                      <td className="py-2 pr-3">
                        {houseLabel(household.houseId)}
                      </td>
                      <td className="py-2 pr-3">
                        <Badge variant="secondary">
                          {household.householdStatus}
                        </Badge>
                      </td>
                      <td className="py-2 pr-3">
                        {household.residentsCount ?? "-"}
                      </td>
                      <td className="py-2">
                        <div className="flex flex-wrap gap-2">
                          <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => {
                              setSelectedId(household.id);
                              setSelectedResidents(null);
                              setSelectedEvents(null);
                              setDetailError(null);
                            }}
                          >
                            <Eye aria-hidden="true" />
                            Detail
                          </Button>
                          {(canWrite || isWarga) && (
                            <Button
                              type="button"
                              variant="outline"
                              size="sm"
                              onClick={() => startEdit(household)}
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
                              onClick={() => void handleDelete(household)}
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

      {selectedHousehold && (
        <Card>
          <CardHeader>
            <CardTitle>
              Detail KK {selectedHousehold.maskedKk ?? selectedHousehold.id}
            </CardTitle>
            <CardDescription>
              {rtLabel(selectedHousehold.rtId)} ·{" "}
              {houseLabel(selectedHousehold.houseId)} · status{" "}
              {selectedHousehold.householdStatus}
            </CardDescription>
          </CardHeader>
          <CardContent className="flex flex-col gap-4">
            {detailError && (
              <Alert variant="destructive">
                <AlertDescription>{detailError}</AlertDescription>
              </Alert>
            )}

            <div className="flex flex-col gap-2">
              <h3 className="text-sm font-medium">Anggota KK</h3>
              {selectedResidents === null && (
                <Skeleton className="h-12 w-full" />
              )}
              {selectedResidents !== null &&
                selectedResidents.length === 0 && (
                  <p className="text-sm text-muted-foreground">
                    Belum ada anggota pada KK ini.
                  </p>
                )}
              {selectedResidents !== null &&
                selectedResidents.length > 0 && (
                  <div className="overflow-x-auto">
                    <table className="w-full min-w-[520px] text-left text-sm">
                      <thead className="border-b text-muted-foreground">
                        <tr>
                          <th className="py-2 pr-3 font-medium">ID</th>
                          <th className="py-2 pr-3 font-medium">Nama</th>
                          <th className="py-2 pr-3 font-medium">NIK</th>
                          <th className="py-2 pr-3 font-medium">Status</th>
                          <th className="py-2 font-medium">Kepala</th>
                        </tr>
                      </thead>
                      <tbody>
                        {selectedResidents.map((resident) => (
                          <tr
                            key={resident.id}
                            className="border-b last:border-b-0"
                          >
                            <td className="py-2 pr-3">{resident.id}</td>
                            <td className="py-2 pr-3">{resident.fullName}</td>
                            <td className="py-2 pr-3">
                              {resident.maskedNik ?? "-"}
                            </td>
                            <td className="py-2 pr-3">
                              {resident.residentStatus}
                            </td>
                            <td className="py-2">
                              {resident.isHouseholdHead ? "Ya" : "-"}
                            </td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                )}
            </div>

            {canViewEvents && (
              <div className="flex flex-col gap-3 border-t pt-4">
                <h3 className="flex items-center gap-2 text-sm font-medium">
                  <CalendarPlus className="size-4" aria-hidden="true" />
                  Peristiwa warga KK ini
                </h3>

                {selectedEvents === null && (
                  <Skeleton className="h-12 w-full" />
                )}
                {selectedEvents !== null &&
                  selectedEvents.length === 0 && (
                    <p className="text-sm text-muted-foreground">
                      Belum ada peristiwa tercatat untuk KK ini.
                    </p>
                  )}
                {selectedEvents !== null && selectedEvents.length > 0 && (
                  <div className="overflow-x-auto">
                    <table className="w-full min-w-[640px] text-left text-sm">
                      <thead className="border-b text-muted-foreground">
                        <tr>
                          <th className="py-2 pr-3 font-medium">Tanggal</th>
                          <th className="py-2 pr-3 font-medium">Jenis</th>
                          <th className="py-2 pr-3 font-medium">Warga</th>
                          <th className="py-2 pr-3 font-medium">Asal/Tujuan</th>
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
                              {EVENT_LABELS[event.eventType] ??
                                event.eventType}
                            </td>
                            <td className="py-2 pr-3">
                              {event.resident?.fullName ?? event.residentId}
                            </td>
                            <td className="py-2 pr-3">
                              {[event.originAddress, event.destinationAddress]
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

                {canWriteEvents &&
                  selectedResidents !== null &&
                  selectedResidents.length > 0 && (
                    <div className="rounded-lg border bg-muted/30 p-3">
                      <p className="mb-3 text-sm font-medium">
                        Catat peristiwa baru
                      </p>
                      <ResidentEventForm
                        householdId={selectedHousehold.id}
                        householdResidents={selectedResidents}
                        headResidentId={selectedHousehold.headResidentId}
                        rts={rts}
                        onCreated={() => {
                          setNotice("Peristiwa warga berhasil dicatat.");
                          reload();
                        }}
                      />
                    </div>
                  )}
              </div>
            )}
          </CardContent>
        </Card>
      )}
    </div>
  );
}
