"use client";

import { useCallback, useEffect, useState, type FormEvent } from "react";
import { Pencil, Plus, RefreshCw, Trash2, X } from "lucide-react";
import { Alert, AlertDescription } from "@/components/ui/alert";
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
import type { HouseItem, PageMeta, RtItem } from "@/lib/population/types";
import {
  createHouse,
  deleteHouse,
  listHouses,
  listRts,
  updateHouse,
} from "@/services/region.service";

const WRITE_ROLES = ["sekretaris_rw", "ketua_rt", "sekretaris_rt"];

const EMPTY_HOUSE = {
  rtId: "",
  houseCode: "",
  streetName: "",
  houseNumber: "",
  blockName: "",
  addressDetail: "",
  occupancyStatus: "occupied",
  notes: "",
};

function houseToForm(house: HouseItem) {
  return {
    rtId: String(house.rtId),
    houseCode: house.houseCode ?? "",
    streetName: house.streetName ?? "",
    houseNumber: house.houseNumber ?? "",
    blockName: house.blockName ?? "",
    addressDetail: house.addressDetail ?? "",
    occupancyStatus: house.occupancyStatus ?? "occupied",
    notes: house.notes ?? "",
  };
}

export function HousesSection({ user }: { user: AuthUser }) {
  const canWrite = user.roles.some((role) => WRITE_ROLES.includes(role.code));
  const [rts, setRts] = useState<RtItem[]>([]);
  const [houses, setHouses] = useState<HouseItem[] | null>(null);
  const [meta, setMeta] = useState<PageMeta>({
    current_page: 1,
    last_page: 1,
    per_page: 25,
    total: 0,
  });
  const [page, setPage] = useState(1);
  const [filterRtId, setFilterRtId] = useState("");
  const [filterOccupancy, setFilterOccupancy] = useState("");
  const [filterQuery, setFilterQuery] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [form, setForm] = useState(EMPTY_HOUSE);
  const [editingId, setEditingId] = useState<number | null>(null);
  const [saving, setSaving] = useState(false);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});
  const [reloadKey, setReloadKey] = useState(0);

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
    return () => {
      active = false;
    };
  }, []);

  useEffect(() => {
    let active = true;
    listHouses({
      rt_id: filterRtId === "" ? undefined : Number(filterRtId),
      occupancy_status: filterOccupancy || undefined,
      q: filterQuery.trim() || undefined,
      page,
      per_page: 25,
    })
      .then((result) => {
        if (active) {
          setHouses(result.items);
          setMeta(result.meta);
          setError(null);
        }
      })
      .catch((caught) => {
        if (active) {
          setHouses([]);
          setError(getApiErrorMessage(caught, "Gagal memuat data rumah."));
        }
      });
    return () => {
      active = false;
    };
  }, [filterRtId, filterOccupancy, filterQuery, page, reloadKey]);

  const rtLabel = (rtId: number) => {
    const rt = rts.find((item) => item.id === rtId);
    return rt ? `RT ${rt.rtNumber}` : `RT #${rtId}`;
  };

  const reload = useCallback(() => {
    setReloadKey((key) => key + 1);
  }, []);

  const resetForm = () => {
    setForm(EMPTY_HOUSE);
    setEditingId(null);
    setFieldErrors({});
  };

  const handleSubmit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    setError(null);
    setNotice(null);
    setFieldErrors({});

    const isEdit = editingId !== null;
    const rtId = Number(isEdit ? form.rtId : form.rtId || rts[0]?.id);
    if (!isEdit && (!Number.isInteger(rtId) || rtId <= 0)) {
      setFieldErrors({ rt_id: "Pilih RT tujuan." });
      return;
    }
    if (
      form.houseCode.trim() === "" &&
      form.streetName.trim() === "" &&
      form.houseNumber.trim() === ""
    ) {
      setFieldErrors({
        house_code: "Isi kode rumah atau minimal nama jalan/nomor rumah.",
      });
      return;
    }

    setSaving(true);
    try {
      if (isEdit) {
        const updated = await updateHouse(editingId, {
          house_code: form.houseCode.trim() || null,
          street_name: form.streetName.trim() || null,
          house_number: form.houseNumber.trim() || null,
          block_name: form.blockName.trim() || null,
          address_detail: form.addressDetail.trim() || null,
          occupancy_status: form.occupancyStatus.trim() || "occupied",
          notes: form.notes.trim() || null,
        });
        setNotice(`Rumah ${updated.houseCode ?? updated.id} berhasil diperbarui.`);
      } else {
        const created = await createHouse({
          rt_id: rtId,
          house_code: form.houseCode.trim() || null,
          street_name: form.streetName.trim() || null,
          house_number: form.houseNumber.trim() || null,
          block_name: form.blockName.trim() || null,
          address_detail: form.addressDetail.trim() || null,
          occupancy_status: form.occupancyStatus.trim() || "occupied",
          notes: form.notes.trim() || null,
        });
        setNotice(`Rumah ${created.houseCode ?? created.id} berhasil ditambahkan.`);
      }
      resetForm();
      reload();
    } catch (caught) {
      setError(getApiErrorMessage(caught, "Gagal menyimpan data rumah."));
      setFieldErrors(getApiFieldErrors(caught));
    } finally {
      setSaving(false);
    }
  };

  const handleDelete = async (house: HouseItem) => {
    if (
      typeof window !== "undefined" &&
      !window.confirm(
        `Hapus rumah ${house.houseCode ?? house.id}? Hanya rumah tanpa KK yang dapat dihapus.`,
      )
    ) {
      return;
    }
    setError(null);
    setNotice(null);
    try {
      await deleteHouse(house.id);
      setNotice("Rumah berhasil dihapus.");
      if (editingId === house.id) {
        resetForm();
      }
      reload();
    } catch (caught) {
      setError(getApiErrorMessage(caught, "Gagal menghapus rumah."));
    }
  };

  return (
    <Card>
      <CardHeader>
        <div className="flex flex-wrap items-start justify-between gap-2">
          <div>
            <CardTitle>Data Rumah</CardTitle>
            <CardDescription>
              Rumah per RT. Warga hanya melihat rumah KK-nya sendiri; pengurus
              melihat sesuai scope wilayah.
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
            <Label htmlFor="house_filter_rt">Filter RT</Label>
            <Select
              id="house_filter_rt"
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
            <Label htmlFor="house_filter_status">Status hunian</Label>
            <Input
              id="house_filter_status"
              placeholder="occupied / vacant"
              value={filterOccupancy}
              onChange={(event) => {
                setPage(1);
                setFilterOccupancy(event.target.value);
              }}
            />
          </div>
          <div className="grid gap-2 sm:col-span-2">
            <Label htmlFor="house_filter_q">Pencarian</Label>
            <Input
              id="house_filter_q"
              placeholder="Kode rumah, jalan, nomor, blok..."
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
            onSubmit={handleSubmit}
            noValidate
          >
            <p className="text-sm font-medium">
              {editingId === null ? "Tambah rumah" : "Ubah rumah"}
            </p>
            <div className="grid gap-4 sm:grid-cols-3">
              <div className="grid gap-2">
                <Label htmlFor="house_rt_id">RT</Label>
                <Select
                  id="house_rt_id"
                  value={form.rtId}
                  onChange={(event) =>
                    setForm((previous) => ({
                      ...previous,
                      rtId: event.target.value,
                    }))
                  }
                  aria-invalid={fieldErrors.rt_id ? true : undefined}
                  disabled={saving || editingId !== null}
                >
                  <option value="">Pilih RT</option>
                  {rts.map((rt) => (
                    <option key={rt.id} value={rt.id}>
                      RT {rt.rtNumber}
                      {rt.name ? ` - ${rt.name}` : ""}
                    </option>
                  ))}
                </Select>
                {fieldErrors.rt_id && (
                  <p className="text-sm text-destructive">{fieldErrors.rt_id}</p>
                )}
              </div>
              <div className="grid gap-2">
                <Label htmlFor="house_code">Kode rumah</Label>
                <Input
                  id="house_code"
                  value={form.houseCode}
                  onChange={(event) =>
                    setForm((previous) => ({
                      ...previous,
                      houseCode: event.target.value,
                    }))
                  }
                  aria-invalid={fieldErrors.house_code ? true : undefined}
                  disabled={saving}
                />
                {fieldErrors.house_code && (
                  <p className="text-sm text-destructive">
                    {fieldErrors.house_code}
                  </p>
                )}
              </div>
              <div className="grid gap-2">
                <Label htmlFor="house_occupancy">Status hunian</Label>
                <Input
                  id="house_occupancy"
                  value={form.occupancyStatus}
                  onChange={(event) =>
                    setForm((previous) => ({
                      ...previous,
                      occupancyStatus: event.target.value,
                    }))
                  }
                  aria-invalid={fieldErrors.occupancy_status ? true : undefined}
                  disabled={saving}
                  placeholder="occupied"
                />
                {fieldErrors.occupancy_status && (
                  <p className="text-sm text-destructive">
                    {fieldErrors.occupancy_status}
                  </p>
                )}
              </div>
              <div className="grid gap-2">
                <Label htmlFor="house_street">Nama jalan</Label>
                <Input
                  id="house_street"
                  value={form.streetName}
                  onChange={(event) =>
                    setForm((previous) => ({
                      ...previous,
                      streetName: event.target.value,
                    }))
                  }
                  aria-invalid={fieldErrors.street_name ? true : undefined}
                  disabled={saving}
                />
              </div>
              <div className="grid gap-2">
                <Label htmlFor="house_number">Nomor rumah</Label>
                <Input
                  id="house_number"
                  value={form.houseNumber}
                  onChange={(event) =>
                    setForm((previous) => ({
                      ...previous,
                      houseNumber: event.target.value,
                    }))
                  }
                  disabled={saving}
                />
              </div>
              <div className="grid gap-2">
                <Label htmlFor="house_block">Blok</Label>
                <Input
                  id="house_block"
                  value={form.blockName}
                  onChange={(event) =>
                    setForm((previous) => ({
                      ...previous,
                      blockName: event.target.value,
                    }))
                  }
                  disabled={saving}
                />
              </div>
              <div className="grid gap-2 sm:col-span-3">
                <Label htmlFor="house_detail">Detail alamat</Label>
                <Textarea
                  id="house_detail"
                  value={form.addressDetail}
                  onChange={(event) =>
                    setForm((previous) => ({
                      ...previous,
                      addressDetail: event.target.value,
                    }))
                  }
                  aria-invalid={fieldErrors.address_detail ? true : undefined}
                  disabled={saving}
                />
              </div>
              <div className="grid gap-2 sm:col-span-3">
                <Label htmlFor="house_notes">Catatan</Label>
                <Textarea
                  id="house_notes"
                  value={form.notes}
                  onChange={(event) =>
                    setForm((previous) => ({
                      ...previous,
                      notes: event.target.value,
                    }))
                  }
                  aria-invalid={fieldErrors.notes ? true : undefined}
                  disabled={saving}
                />
              </div>
            </div>
            <div className="flex flex-wrap gap-2">
              <Button type="submit" size="sm" disabled={saving}>
                {editingId === null ? <Plus aria-hidden="true" /> : null}
                {saving
                  ? "Menyimpan..."
                  : editingId === null
                    ? "Tambah rumah"
                    : "Simpan perubahan"}
              </Button>
              {editingId !== null && (
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  onClick={resetForm}
                  disabled={saving}
                >
                  <X aria-hidden="true" />
                  Batal
                </Button>
              )}
            </div>
          </form>
        )}

        {houses === null && (
          <div className="flex flex-col gap-2">
            <Skeleton className="h-12 w-full" />
            <Skeleton className="h-12 w-full" />
          </div>
        )}

        {houses !== null && houses.length === 0 && !error && (
          <Alert>
            <AlertDescription>
              Belum ada data rumah pada filter ini.
            </AlertDescription>
          </Alert>
        )}

        {houses !== null && houses.length > 0 && (
          <div className="overflow-x-auto">
            <table className="w-full min-w-[760px] text-left text-sm">
              <thead className="border-b text-muted-foreground">
                <tr>
                  <th className="py-2 pr-3 font-medium">ID</th>
                  <th className="py-2 pr-3 font-medium">RT</th>
                  <th className="py-2 pr-3 font-medium">Kode</th>
                  <th className="py-2 pr-3 font-medium">Alamat</th>
                  <th className="py-2 pr-3 font-medium">Hunian</th>
                  <th className="py-2 pr-3 font-medium">KK</th>
                  {canWrite && <th className="py-2 font-medium">Aksi</th>}
                </tr>
              </thead>
              <tbody>
                {houses.map((house) => (
                  <tr key={house.id} className="border-b last:border-b-0">
                    <td className="py-2 pr-3">{house.id}</td>
                    <td className="py-2 pr-3">{rtLabel(house.rtId)}</td>
                    <td className="py-2 pr-3 font-medium">
                      {house.houseCode || "-"}
                    </td>
                    <td className="py-2 pr-3">
                      {[
                        house.streetName,
                        house.houseNumber,
                        house.blockName,
                      ]
                        .filter(Boolean)
                        .join(" ") || "-"}
                      {house.addressDetail ? (
                        <p className="text-xs text-muted-foreground">
                          {house.addressDetail}
                        </p>
                      ) : null}
                    </td>
                    <td className="py-2 pr-3">
                      {house.occupancyStatus || "-"}
                    </td>
                    <td className="py-2 pr-3">{house.householdsCount ?? "-"}</td>
                    {canWrite && (
                      <td className="py-2">
                        <div className="flex gap-2">
                          <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => {
                              setEditingId(house.id);
                              setForm(houseToForm(house));
                              setFieldErrors({});
                              setError(null);
                              setNotice(null);
                            }}
                          >
                            <Pencil aria-hidden="true" />
                            Ubah
                          </Button>
                          <Button
                            type="button"
                            variant="destructive"
                            size="sm"
                            onClick={() => void handleDelete(house)}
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
  );
}
