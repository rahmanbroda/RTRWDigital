"use client";

import { useEffect, useState, type FormEvent } from "react";
import { Alert, AlertDescription } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Select } from "@/components/ui/select";
import { Textarea } from "@/components/ui/textarea";
import { getApiErrorMessage, getApiFieldErrors } from "@/lib/api/errors";
import type {
  NewResidentInput,
  ResidentEventCreateInput,
  ResidentEventItem,
  ResidentItem,
  RtItem,
} from "@/lib/population/types";
import { createHouseholdEvent, listResidents } from "@/services/population.service";

const EVENT_TYPES = [
  { value: "birth", label: "Kelahiran" },
  { value: "death", label: "Kematian" },
  { value: "move_in", label: "Pindah masuk" },
  { value: "move_out", label: "Pindah keluar" },
] as const;

interface ResidentEventFormProps {
  householdId: number;
  householdResidents: ResidentItem[];
  headResidentId: number | null;
  rts: RtItem[];
  onCreated: (event: ResidentEventItem) => void;
}

export function ResidentEventForm({
  householdId,
  householdResidents,
  headResidentId,
  rts,
  onCreated,
}: ResidentEventFormProps) {
  const [eventType, setEventType] = useState<string>("birth");
  const [eventDate, setEventDate] = useState("");
  const [residentId, setResidentId] = useState("");
  const [replacementHeadId, setReplacementHeadId] = useState("");
  const [originAddress, setOriginAddress] = useState("");
  const [destinationAddress, setDestinationAddress] = useState("");
  const [destinationRtId, setDestinationRtId] = useState("");
  const [notes, setNotes] = useState("");
  const [allResidents, setAllResidents] = useState<ResidentItem[]>([]);
  const [newResident, setNewResident] = useState({
    nik: "",
    fullName: "",
    gender: "",
    birthPlace: "",
    birthDate: "",
    relationship: "",
    phone: "",
    isHead: false,
  });
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});

  useEffect(() => {
    if (eventType !== "move_in") {
      return;
    }
    let active = true;
    listResidents({ per_page: 100 })
      .then((result) => {
        if (active) {
          setAllResidents(result.items);
        }
      })
      .catch(() => {
        if (active) {
          setAllResidents([]);
        }
      });
    return () => {
      active = false;
    };
  }, [eventType]);

  const selectedResident = householdResidents.find(
    (resident) => String(resident.id) === residentId,
  );
  const selectedIsHead =
    selectedResident !== undefined &&
    (selectedResident.isHouseholdHead ||
      (headResidentId !== null && selectedResident.id === headResidentId));
  const needsNewResident =
    eventType === "birth" || (eventType === "move_in" && residentId === "");

  const handleSubmit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    setError(null);
    setFieldErrors({});

    if (eventDate.trim() === "") {
      setFieldErrors({ event_date: "Tanggal peristiwa wajib diisi." });
      return;
    }
    if (
      (eventType === "death" || eventType === "move_out") &&
      residentId === ""
    ) {
      setFieldErrors({ resident_id: "Warga target wajib dipilih." });
      return;
    }
    if (eventType === "move_out" && destinationAddress.trim() === "") {
      setFieldErrors({
        destination_address: "Alamat tujuan wajib diisi.",
      });
      return;
    }
    if (eventType === "move_in" && originAddress.trim() === "") {
      setFieldErrors({ origin_address: "Alamat asal wajib diisi." });
      return;
    }
    if (needsNewResident) {
      if (newResident.nik.trim() === "" || newResident.fullName.trim() === "") {
        setFieldErrors({
          "new_resident.nik": "NIK anggota baru wajib diisi 16 digit.",
          "new_resident.full_name": "Nama lengkap anggota baru wajib diisi.",
        });
        return;
      }
    }

    const payload: ResidentEventCreateInput = {
      event_type: eventType as ResidentEventCreateInput["event_type"],
      event_date: eventDate.trim(),
    };

    if (residentId !== "") {
      payload.resident_id = Number(residentId);
    }
    if (replacementHeadId !== "") {
      payload.replacement_head_resident_id = Number(replacementHeadId);
    }
    if (originAddress.trim() !== "") {
      payload.origin_address = originAddress.trim();
    }
    if (destinationAddress.trim() !== "") {
      payload.destination_address = destinationAddress.trim();
    }
    if (destinationRtId !== "") {
      payload.destination_rt_id = Number(destinationRtId);
    }
    if (notes.trim() !== "") {
      payload.notes = notes.trim();
    }
    if (needsNewResident) {
      const created: NewResidentInput = {
        nik: newResident.nik.trim(),
        full_name: newResident.fullName.trim(),
      };
      if (newResident.gender !== "") {
        created.gender = newResident.gender;
      }
      if (newResident.birthPlace.trim() !== "") {
        created.birth_place = newResident.birthPlace.trim();
      }
      if (newResident.birthDate.trim() !== "") {
        created.birth_date = newResident.birthDate.trim();
      }
      if (newResident.relationship.trim() !== "") {
        created.relationship_to_head = newResident.relationship.trim();
      }
      if (newResident.phone.trim() !== "") {
        created.phone = newResident.phone.trim();
      }
      if (newResident.isHead) {
        created.is_household_head = true;
      }
      payload.new_resident = created;
    }

    setSubmitting(true);
    try {
      const created = await createHouseholdEvent(householdId, payload);
      setEventType("birth");
      setEventDate("");
      setResidentId("");
      setReplacementHeadId("");
      setOriginAddress("");
      setDestinationAddress("");
      setDestinationRtId("");
      setNotes("");
      setNewResident({
        nik: "",
        fullName: "",
        gender: "",
        birthPlace: "",
        birthDate: "",
        relationship: "",
        phone: "",
        isHead: false,
      });
      onCreated(created);
    } catch (caught) {
      setError(getApiErrorMessage(caught, "Gagal mencatat peristiwa warga."));
      setFieldErrors(getApiFieldErrors(caught));
    } finally {
      setSubmitting(false);
    }
  };

  const moveInCandidates = allResidents.filter(
    (resident) => resident.householdId !== householdId,
  );

  return (
    <form className="flex flex-col gap-4" onSubmit={handleSubmit} noValidate>
      <div className="grid gap-4 sm:grid-cols-2">
        <div className="grid gap-2">
          <Label htmlFor="event_type">Jenis peristiwa</Label>
          <Select
            id="event_type"
            value={eventType}
            onChange={(event) => {
              setEventType(event.target.value);
              setResidentId("");
              setReplacementHeadId("");
              setFieldErrors({});
            }}
            disabled={submitting}
          >
            {EVENT_TYPES.map((option) => (
              <option key={option.value} value={option.value}>
                {option.label}
              </option>
            ))}
          </Select>
        </div>
        <div className="grid gap-2">
          <Label htmlFor="event_date">Tanggal peristiwa</Label>
          <Input
            id="event_date"
            type="date"
            value={eventDate}
            onChange={(event) => setEventDate(event.target.value)}
            aria-invalid={fieldErrors.event_date ? true : undefined}
            disabled={submitting}
            required
          />
          {fieldErrors.event_date && (
            <p className="text-sm text-destructive">{fieldErrors.event_date}</p>
          )}
        </div>
      </div>

      {(eventType === "death" || eventType === "move_out") && (
        <div className="grid gap-4 sm:grid-cols-2">
          <div className="grid gap-2">
            <Label htmlFor="event_resident_id">Warga target</Label>
            <Select
              id="event_resident_id"
              value={residentId}
              onChange={(event) => setResidentId(event.target.value)}
              aria-invalid={fieldErrors.resident_id ? true : undefined}
              disabled={submitting}
            >
              <option value="">Pilih warga</option>
              {householdResidents.map((resident) => (
                <option key={resident.id} value={resident.id}>
                  {resident.fullName} ({resident.maskedNik ?? "-"})
                </option>
              ))}
            </Select>
            {fieldErrors.resident_id && (
              <p className="text-sm text-destructive">
                {fieldErrors.resident_id}
              </p>
            )}
          </div>
          {selectedIsHead && (
            <div className="grid gap-2">
              <Label htmlFor="replacement_head_resident_id">
                Kepala keluarga pengganti
              </Label>
              <Select
                id="replacement_head_resident_id"
                value={replacementHeadId}
                onChange={(event) => setReplacementHeadId(event.target.value)}
                aria-invalid={
                  fieldErrors.replacement_head_resident_id ? true : undefined
                }
                disabled={submitting}
              >
                <option value="">Pilih pengganti</option>
                {householdResidents
                  .filter((resident) => resident.id !== selectedResident?.id)
                  .map((resident) => (
                    <option key={resident.id} value={resident.id}>
                      {resident.fullName}
                    </option>
                  ))}
              </Select>
              {fieldErrors.replacement_head_resident_id && (
                <p className="text-sm text-destructive">
                  {fieldErrors.replacement_head_resident_id}
                </p>
              )}
            </div>
          )}
        </div>
      )}

      {eventType === "move_in" && (
        <div className="grid gap-4 sm:grid-cols-2">
          <div className="grid gap-2 sm:col-span-2">
            <Label htmlFor="move_in_resident_id">
              Warga terdata (opsional; kosongkan untuk warga baru)
            </Label>
            <Select
              id="move_in_resident_id"
              value={residentId}
              onChange={(event) => setResidentId(event.target.value)}
              disabled={submitting}
            >
              <option value="">Warga baru (isi data di bawah)</option>
              {moveInCandidates.map((resident) => (
                <option key={resident.id} value={resident.id}>
                  {resident.fullName} ({resident.maskedNik ?? "-"})
                </option>
              ))}
            </Select>
          </div>
          <div className="grid gap-2 sm:col-span-2">
            <Label htmlFor="origin_address">Alamat asal</Label>
            <Textarea
              id="origin_address"
              value={originAddress}
              onChange={(event) => setOriginAddress(event.target.value)}
              aria-invalid={fieldErrors.origin_address ? true : undefined}
              disabled={submitting}
              required
            />
            {fieldErrors.origin_address && (
              <p className="text-sm text-destructive">
                {fieldErrors.origin_address}
              </p>
            )}
          </div>
        </div>
      )}

      {eventType === "move_out" && (
        <div className="grid gap-4 sm:grid-cols-2">
          <div className="grid gap-2 sm:col-span-2">
            <Label htmlFor="destination_address">Alamat tujuan</Label>
            <Textarea
              id="destination_address"
              value={destinationAddress}
              onChange={(event) => setDestinationAddress(event.target.value)}
              aria-invalid={fieldErrors.destination_address ? true : undefined}
              disabled={submitting}
              required
            />
            {fieldErrors.destination_address && (
              <p className="text-sm text-destructive">
                {fieldErrors.destination_address}
              </p>
            )}
          </div>
        </div>
      )}

      {(eventType === "move_in" || eventType === "move_out") && (
        <div className="grid gap-2 sm:max-w-sm">
          <Label htmlFor="destination_rt_id">RT tujuan (opsional)</Label>
          <Select
            id="destination_rt_id"
            value={destinationRtId}
            onChange={(event) => setDestinationRtId(event.target.value)}
            disabled={submitting}
          >
            <option value="">Tidak ditentukan</option>
            {rts.map((rt) => (
              <option key={rt.id} value={rt.id}>
                RT {rt.rtNumber}
                {rt.name ? ` - ${rt.name}` : ""}
              </option>
            ))}
          </Select>
        </div>
      )}

      {needsNewResident && (
        <fieldset className="flex flex-col gap-3 rounded-lg border p-3">
          <legend className="px-1 text-sm font-medium">Data anggota baru</legend>
          <div className="grid gap-4 sm:grid-cols-2">
            <div className="grid gap-2">
              <Label htmlFor="new_nik">NIK (16 digit)</Label>
              <Input
                id="new_nik"
                inputMode="numeric"
                maxLength={16}
                autoComplete="off"
                value={newResident.nik}
                onChange={(event) =>
                  setNewResident((previous) => ({
                    ...previous,
                    nik: event.target.value,
                  }))
                }
                aria-invalid={fieldErrors["new_resident.nik"] ? true : undefined}
                disabled={submitting}
                required
              />
              {fieldErrors["new_resident.nik"] && (
                <p className="text-sm text-destructive">
                  {fieldErrors["new_resident.nik"]}
                </p>
              )}
            </div>
            <div className="grid gap-2">
              <Label htmlFor="new_full_name">Nama lengkap</Label>
              <Input
                id="new_full_name"
                value={newResident.fullName}
                onChange={(event) =>
                  setNewResident((previous) => ({
                    ...previous,
                    fullName: event.target.value,
                  }))
                }
                aria-invalid={
                  fieldErrors["new_resident.full_name"] ? true : undefined
                }
                disabled={submitting}
                required
              />
              {fieldErrors["new_resident.full_name"] && (
                <p className="text-sm text-destructive">
                  {fieldErrors["new_resident.full_name"]}
                </p>
              )}
            </div>
            <div className="grid gap-2">
              <Label htmlFor="new_gender">Jenis kelamin</Label>
              <Select
                id="new_gender"
                value={newResident.gender}
                onChange={(event) =>
                  setNewResident((previous) => ({
                    ...previous,
                    gender: event.target.value,
                  }))
                }
                disabled={submitting}
              >
                <option value="">Tidak diisi</option>
                <option value="L">Laki-laki</option>
                <option value="P">Perempuan</option>
              </Select>
            </div>
            <div className="grid gap-2">
              <Label htmlFor="new_birth_place">Tempat lahir</Label>
              <Input
                id="new_birth_place"
                value={newResident.birthPlace}
                onChange={(event) =>
                  setNewResident((previous) => ({
                    ...previous,
                    birthPlace: event.target.value,
                  }))
                }
                disabled={submitting}
              />
            </div>
            <div className="grid gap-2">
              <Label htmlFor="new_birth_date">Tanggal lahir</Label>
              <Input
                id="new_birth_date"
                type="date"
                value={newResident.birthDate}
                onChange={(event) =>
                  setNewResident((previous) => ({
                    ...previous,
                    birthDate: event.target.value,
                  }))
                }
                aria-invalid={
                  fieldErrors["new_resident.birth_date"] ? true : undefined
                }
                disabled={submitting}
              />
            </div>
            <div className="grid gap-2">
              <Label htmlFor="new_relationship">Hubungan dengan kepala</Label>
              <Input
                id="new_relationship"
                value={newResident.relationship}
                onChange={(event) =>
                  setNewResident((previous) => ({
                    ...previous,
                    relationship: event.target.value,
                  }))
                }
                disabled={submitting}
                placeholder="anak / istri / kepala"
              />
            </div>
            <div className="grid gap-2">
              <Label htmlFor="new_phone">Nomor HP (opsional)</Label>
              <Input
                id="new_phone"
                type="tel"
                value={newResident.phone}
                onChange={(event) =>
                  setNewResident((previous) => ({
                    ...previous,
                    phone: event.target.value,
                  }))
                }
                aria-invalid={fieldErrors["new_resident.phone"] ? true : undefined}
                disabled={submitting}
              />
            </div>
            {eventType === "move_in" && (
              <label className="flex items-center gap-2 text-sm">
                <input
                  type="checkbox"
                  checked={newResident.isHead}
                  onChange={(event) =>
                    setNewResident((previous) => ({
                      ...previous,
                      isHead: event.target.checked,
                    }))
                  }
                  disabled={submitting}
                />
                Tetapkan sebagai kepala keluarga
              </label>
            )}
          </div>
        </fieldset>
      )}

      <div className="grid gap-2">
        <Label htmlFor="event_notes">Catatan</Label>
        <Textarea
          id="event_notes"
          value={notes}
          onChange={(event) => setNotes(event.target.value)}
          disabled={submitting}
        />
      </div>

      {error && (
        <Alert variant="destructive">
          <AlertDescription>{error}</AlertDescription>
        </Alert>
      )}

      <div>
        <Button type="submit" size="sm" disabled={submitting}>
          {submitting ? "Menyimpan..." : "Catat peristiwa"}
        </Button>
      </div>
    </form>
  );
}
