"use client";

import { useEffect, useState } from "react";
import { RefreshCw } from "lucide-react";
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
import { Skeleton } from "@/components/ui/skeleton";
import { getApiErrorMessage } from "@/lib/api/errors";
import { formatDate } from "@/lib/format";
import type { PageMeta, ResidentEventItem } from "@/lib/population/types";
import { listResidentEvents } from "@/services/population.service";

const EVENT_LABELS: Record<string, string> = {
  birth: "Kelahiran",
  death: "Kematian",
  move_in: "Pindah masuk",
  move_out: "Pindah keluar",
};

export function EventsSection() {
  const [events, setEvents] = useState<ResidentEventItem[] | null>(null);
  const [meta, setMeta] = useState<PageMeta>({
    current_page: 1,
    last_page: 1,
    per_page: 25,
    total: 0,
  });
  const [page, setPage] = useState(1);
  const [eventType, setEventType] = useState("");
  const [residentId, setResidentId] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [reloadKey, setReloadKey] = useState(0);

  useEffect(() => {
    let active = true;
    listResidentEvents({
      event_type: eventType || undefined,
      resident_id: residentId.trim() === "" ? undefined : Number(residentId),
      page,
      per_page: 25,
    })
      .then((result) => {
        if (active) {
          setEvents(result.items);
          setMeta(result.meta);
          setError(null);
        }
      })
      .catch((caught) => {
        if (active) {
          setEvents([]);
          setError(getApiErrorMessage(caught, "Gagal memuat peristiwa warga."));
        }
      });
    return () => {
      active = false;
    };
  }, [eventType, residentId, page, reloadKey]);

  return (
    <Card>
      <CardHeader>
        <div className="flex flex-wrap items-start justify-between gap-2">
          <div>
            <CardTitle>Peristiwa Warga</CardTitle>
            <CardDescription>
              Riwayat kelahiran, kematian, pindah masuk, dan pindah keluar.
              Peristiwa baru dicatat dari tab KK. Histori tidak dapat diubah
              atau dihapus.
            </CardDescription>
          </div>
          <Button
            type="button"
            variant="outline"
            size="sm"
            onClick={() => setReloadKey((key) => key + 1)}
          >
            <RefreshCw aria-hidden="true" />
            Muat ulang
          </Button>
        </div>
      </CardHeader>
      <CardContent className="flex flex-col gap-4">
        <div className="grid gap-3 sm:grid-cols-3">
          <div className="grid gap-2">
            <Label htmlFor="event_filter_type">Jenis peristiwa</Label>
            <Select
              id="event_filter_type"
              value={eventType}
              onChange={(event) => {
                setPage(1);
                setEventType(event.target.value);
              }}
            >
              <option value="">Semua jenis</option>
              <option value="birth">Kelahiran</option>
              <option value="death">Kematian</option>
              <option value="move_in">Pindah masuk</option>
              <option value="move_out">Pindah keluar</option>
            </Select>
          </div>
          <div className="grid gap-2">
            <Label htmlFor="event_filter_resident">ID warga</Label>
            <Input
              id="event_filter_resident"
              type="number"
              min={1}
              inputMode="numeric"
              value={residentId}
              onChange={(event) => {
                setPage(1);
                setResidentId(event.target.value);
              }}
            />
          </div>
        </div>

        {error && (
          <Alert variant="destructive">
            <AlertTitle>Gagal memuat peristiwa</AlertTitle>
            <AlertDescription>{error}</AlertDescription>
          </Alert>
        )}

        {events === null && !error && (
          <div className="flex flex-col gap-2">
            <Skeleton className="h-14 w-full" />
            <Skeleton className="h-14 w-full" />
          </div>
        )}

        {events !== null && events.length === 0 && !error && (
          <Alert>
            <AlertDescription>
              Belum ada peristiwa warga pada filter ini.
            </AlertDescription>
          </Alert>
        )}

        {events !== null && events.length > 0 && (
          <div className="overflow-x-auto">
            <table className="w-full min-w-[860px] text-left text-sm">
              <thead className="border-b text-muted-foreground">
                <tr>
                  <th className="py-2 pr-3 font-medium">Tanggal</th>
                  <th className="py-2 pr-3 font-medium">Jenis</th>
                  <th className="py-2 pr-3 font-medium">Warga</th>
                  <th className="py-2 pr-3 font-medium">Asal</th>
                  <th className="py-2 pr-3 font-medium">Tujuan</th>
                  <th className="py-2 pr-3 font-medium">Pencatat</th>
                  <th className="py-2 font-medium">Catatan</th>
                </tr>
              </thead>
              <tbody>
                {events.map((event) => (
                  <tr key={event.id} className="border-b last:border-b-0">
                    <td className="py-2 pr-3">
                      {event.eventDate ? formatDate(event.eventDate) : "-"}
                    </td>
                    <td className="py-2 pr-3">
                      <Badge variant="secondary">
                        {EVENT_LABELS[event.eventType] ?? event.eventType}
                      </Badge>
                    </td>
                    <td className="py-2 pr-3">
                      {event.resident?.fullName ?? `#${event.residentId}`}
                      {event.resident?.maskedNik ? (
                        <p className="text-xs text-muted-foreground">
                          {event.resident.maskedNik}
                        </p>
                      ) : null}
                    </td>
                    <td className="py-2 pr-3">{event.originAddress || "-"}</td>
                    <td className="py-2 pr-3">
                      {event.destinationAddress || "-"}
                      {event.destinationRt ? (
                        <p className="text-xs text-muted-foreground">
                          RT {event.destinationRt.rtNumber}
                        </p>
                      ) : null}
                    </td>
                    <td className="py-2 pr-3">
                      {event.recorderName ?? event.recordedBy ?? "-"}
                    </td>
                    <td className="py-2">{event.notes || "-"}</td>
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
