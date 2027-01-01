"use client";

import { useCallback, useEffect, useState, type FormEvent } from "react";
import {
  CheckCircle2,
  RefreshCw,
  Upload,
  XCircle,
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
import { getApiErrorMessage, getApiFieldErrors } from "@/lib/api/errors";
import type { AuthUser } from "@/lib/auth/types";
import { formatDateTime } from "@/lib/format";
import type {
  ImportBatchItem,
  ImportRowItem,
  ImportType,
  PageMeta,
  RtItem,
} from "@/lib/population/types";
import {
  cancelImportBatch,
  commitImportBatch,
  getImportBatch,
  listImportBatches,
  listImportRows,
  uploadImportFile,
  validateImportBatch,
} from "@/services/imports.service";
import { listRts } from "@/services/region.service";

const WRITE_ROLES = ["sekretaris_rw", "ketua_rt", "sekretaris_rt"];

const IMPORT_TYPES: Array<{ value: ImportType; label: string }> = [
  { value: "houses", label: "Rumah" },
  { value: "households", label: "Kartu Keluarga (KK)" },
  { value: "residents", label: "Warga" },
];

const ROW_STATUS_VARIANT: Record<string, "secondary" | "destructive" | "outline"> =
  {
    valid: "secondary",
    invalid: "destructive",
    imported: "outline",
    skipped: "outline",
  };

function previewText(value: unknown): string {
  if (value === null || value === undefined) {
    return "-";
  }
  if (typeof value === "string" || typeof value === "number") {
    return String(value);
  }
  if (typeof value === "boolean") {
    return value ? "ya" : "tidak";
  }
  return "-";
}

export function ImportsSection({ user }: { user: AuthUser }) {
  const canWrite = user.roles.some((role) => WRITE_ROLES.includes(role.code));

  const [rts, setRts] = useState<RtItem[]>([]);
  const [batches, setBatches] = useState<ImportBatchItem[] | null>(null);
  const [meta, setMeta] = useState<PageMeta>({
    current_page: 1,
    last_page: 1,
    per_page: 25,
    total: 0,
  });
  const [page, setPage] = useState(1);
  const [statusFilter, setStatusFilter] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [reloadKey, setReloadKey] = useState(0);

  const [uploadType, setUploadType] = useState<ImportType>("houses");
  const [uploadRtId, setUploadRtId] = useState("");
  const [uploadFile, setUploadFile] = useState<File | null>(null);
  const [uploading, setUploading] = useState(false);
  const [uploadErrors, setUploadErrors] = useState<Record<string, string>>({});

  const [selectedBatchId, setSelectedBatchId] = useState<number | null>(null);
  const [selectedBatch, setSelectedBatch] = useState<ImportBatchItem | null>(
    null,
  );
  const [rows, setRows] = useState<ImportRowItem[] | null>(null);
  const [rowsMeta, setRowsMeta] = useState<PageMeta>({
    current_page: 1,
    last_page: 1,
    per_page: 25,
    total: 0,
  });
  const [rowsPage, setRowsPage] = useState(1);
  const [rowStatusFilter, setRowStatusFilter] = useState("");
  const [detailError, setDetailError] = useState<string | null>(null);
  const [actionBusy, setActionBusy] = useState<string | null>(null);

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
    return () => {
      active = false;
    };
  }, []);

  useEffect(() => {
    let active = true;
    listImportBatches({
      status: statusFilter || undefined,
      page,
      per_page: 25,
    })
      .then((result) => {
        if (active) {
          setBatches(result.items);
          setMeta(result.meta);
          setError(null);
        }
      })
      .catch((caught) => {
        if (active) {
          setBatches([]);
          setError(getApiErrorMessage(caught, "Gagal memuat batch impor."));
        }
      });
    return () => {
      active = false;
    };
  }, [statusFilter, page, reloadKey]);

  useEffect(() => {
    if (selectedBatchId === null) {
      return;
    }
    let active = true;

    getImportBatch(selectedBatchId)
      .then((batch) => {
        if (active) {
          setSelectedBatch(batch);
        }
      })
      .catch((caught) => {
        if (active) {
          setDetailError(
            getApiErrorMessage(caught, "Gagal memuat detail batch impor."),
          );
        }
      });

    listImportRows(selectedBatchId, {
      status: rowStatusFilter || undefined,
      page: rowsPage,
      per_page: 25,
    })
      .then((result) => {
        if (active) {
          setRows(result.items);
          setRowsMeta(result.meta);
        }
      })
      .catch((caught) => {
        if (active) {
          setRows([]);
          setDetailError(
            getApiErrorMessage(caught, "Gagal memuat pratinjau baris."),
          );
        }
      });

    return () => {
      active = false;
    };
  }, [selectedBatchId, rowsPage, rowStatusFilter, reloadKey]);

  const handleUpload = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    setError(null);
    setNotice(null);
    setUploadErrors({});

    const rtId = Number(uploadRtId);
    if (!Number.isInteger(rtId) || rtId <= 0) {
      setUploadErrors({ rt_id: "Pilih RT tujuan impor." });
      return;
    }
    if (uploadFile === null) {
      setUploadErrors({ file: "Pilih berkas CSV/XLSX." });
      return;
    }

    setUploading(true);
    try {
      const batch = await uploadImportFile({
        file: uploadFile,
        importType: uploadType,
        rtId,
      });
      setUploadFile(null);
      setNotice(
        `Berkas "${batch.sourceFilename}" diunggah (${batch.totalRows} baris). Jalankan validasi untuk pratinjau.`,
      );
      setSelectedBatchId(batch.id);
      setRowsPage(1);
      reload();
    } catch (caught) {
      setError(getApiErrorMessage(caught, "Gagal mengunggah berkas impor."));
      setUploadErrors(getApiFieldErrors(caught));
    } finally {
      setUploading(false);
    }
  };

  const runBatchAction = async (
    action: "validate" | "commit" | "cancel",
  ): Promise<void> => {
    if (selectedBatchId === null) {
      return;
    }
    setError(null);
    setNotice(null);
    setActionBusy(action);
    try {
      let updated: ImportBatchItem;
      if (action === "validate") {
        updated = await validateImportBatch(selectedBatchId);
        setNotice(`Validasi selesai: ${updated.validRows} valid, ${updated.invalidRows} tidak valid.`);
      } else if (action === "commit") {
        updated = await commitImportBatch(selectedBatchId);
        setNotice(`Impor dikomit: ${updated.importedRows} baris tersimpan.`);
      } else {
        updated = await cancelImportBatch(selectedBatchId);
        setNotice("Batch impor dibatalkan.");
      }
      setSelectedBatch(updated);
      reload();
    } catch (caught) {
      setError(getApiErrorMessage(caught, `Gagal menjalankan ${action} batch.`));
    } finally {
      setActionBusy(null);
    }
  };

  const rtLabel = (rtId: number | null) => {
    if (rtId === null) {
      return "-";
    }
    const rt = rts.find((item) => item.id === rtId);
    return rt ? `RT ${rt.rtNumber}` : `RT #${rtId}`;
  };

  return (
    <div className="flex flex-col gap-6">
      <Card>
        <CardHeader>
          <div className="flex flex-wrap items-start justify-between gap-2">
            <div>
              <CardTitle>Impor Data Warga (CSV/XLSX)</CardTitle>
              <CardDescription>
                Unggah → validasi → pratinjau baris → komit. Identitas sensitif
                disimpan terenkripsi; baris invalid ditolak dengan alasan.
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

          {canWrite && (
            <form
              className="flex flex-col gap-3 rounded-lg border p-3"
              onSubmit={handleUpload}
              noValidate
            >
              <p className="text-sm font-medium">Unggah berkas impor</p>
              <div className="grid gap-4 sm:grid-cols-3">
                <div className="grid gap-2">
                  <Label htmlFor="import_type">Jenis impor</Label>
                  <Select
                    id="import_type"
                    value={uploadType}
                    onChange={(event) =>
                      setUploadType(event.target.value as ImportType)
                    }
                    disabled={uploading}
                  >
                    {IMPORT_TYPES.map((option) => (
                      <option key={option.value} value={option.value}>
                        {option.label}
                      </option>
                    ))}
                  </Select>
                </div>
                <div className="grid gap-2">
                  <Label htmlFor="import_rt">RT tujuan</Label>
                  <Select
                    id="import_rt"
                    value={uploadRtId}
                    onChange={(event) => setUploadRtId(event.target.value)}
                    aria-invalid={uploadErrors.rt_id ? true : undefined}
                    disabled={uploading}
                  >
                    <option value="">Pilih RT</option>
                    {rts.map((rt) => (
                      <option key={rt.id} value={rt.id}>
                        RT {rt.rtNumber}
                        {rt.name ? ` - ${rt.name}` : ""}
                      </option>
                    ))}
                  </Select>
                  {uploadErrors.rt_id && (
                    <p className="text-sm text-destructive">
                      {uploadErrors.rt_id}
                    </p>
                  )}
                </div>
                <div className="grid gap-2">
                  <Label htmlFor="import_file">Berkas (CSV/XLSX, maks 5 MB)</Label>
                  <Input
                    id="import_file"
                    type="file"
                    accept=".csv,.xlsx"
                    onChange={(event) =>
                      setUploadFile(event.target.files?.[0] ?? null)
                    }
                    aria-invalid={uploadErrors.file ? true : undefined}
                    disabled={uploading}
                  />
                  {uploadErrors.file && (
                    <p className="text-sm text-destructive">
                      {uploadErrors.file}
                    </p>
                  )}
                </div>
              </div>
              <div>
                <Button type="submit" size="sm" disabled={uploading}>
                  <Upload aria-hidden="true" />
                  {uploading ? "Mengunggah..." : "Unggah & validasi awal"}
                </Button>
              </div>
            </form>
          )}

          <div className="grid gap-3 sm:max-w-xs">
            <Label htmlFor="import_status_filter">Filter status batch</Label>
            <Select
              id="import_status_filter"
              value={statusFilter}
              onChange={(event) => {
                setPage(1);
                setStatusFilter(event.target.value);
              }}
            >
              <option value="">Semua status</option>
              <option value="uploaded">Diunggah</option>
              <option value="ready">Siap dikomit</option>
              <option value="imported">Terimpor</option>
              <option value="cancelled">Dibatalkan</option>
            </Select>
          </div>

          {batches === null && (
            <div className="flex flex-col gap-2">
              <Skeleton className="h-12 w-full" />
              <Skeleton className="h-12 w-full" />
            </div>
          )}

          {batches !== null && batches.length === 0 && !error && (
            <Alert>
              <AlertDescription>Belum ada batch impor.</AlertDescription>
            </Alert>
          )}

          {batches !== null && batches.length > 0 && (
            <div className="overflow-x-auto">
              <table className="w-full min-w-[860px] text-left text-sm">
                <thead className="border-b text-muted-foreground">
                  <tr>
                    <th className="py-2 pr-3 font-medium">ID</th>
                    <th className="py-2 pr-3 font-medium">Jenis</th>
                    <th className="py-2 pr-3 font-medium">Berkas</th>
                    <th className="py-2 pr-3 font-medium">RT</th>
                    <th className="py-2 pr-3 font-medium">Baris</th>
                    <th className="py-2 pr-3 font-medium">Status</th>
                    <th className="py-2 font-medium">Aksi</th>
                  </tr>
                </thead>
                <tbody>
                  {batches.map((batch) => (
                    <tr key={batch.id} className="border-b last:border-b-0">
                      <td className="py-2 pr-3">{batch.id}</td>
                      <td className="py-2 pr-3">{batch.importType}</td>
                      <td className="py-2 pr-3">
                        {batch.sourceFilename}
                        <p className="text-xs text-muted-foreground">
                          {batch.creatorName ?? batch.createdBy} ·{" "}
                          {batch.createdAt ? formatDateTime(batch.createdAt) : "-"}
                        </p>
                      </td>
                      <td className="py-2 pr-3">{rtLabel(batch.rtId)}</td>
                      <td className="py-2 pr-3">
                        {batch.importedRows}/{batch.totalRows}
                        <p className="text-xs text-muted-foreground">
                          valid {batch.validRows} · invalid {batch.invalidRows}
                        </p>
                      </td>
                      <td className="py-2 pr-3">
                        <Badge variant="secondary">{batch.status}</Badge>
                      </td>
                      <td className="py-2">
                        <Button
                          type="button"
                          variant="outline"
                          size="sm"
                          onClick={() => {
                            setSelectedBatchId(batch.id);
                            setSelectedBatch(null);
                            setRows(null);
                            setDetailError(null);
                            setRowsPage(1);
                          }}
                        >
                          Pratinjau
                        </Button>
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
                batch)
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

      {selectedBatchId !== null && (
        <Card>
          <CardHeader>
            <div className="flex flex-wrap items-start justify-between gap-2">
              <div>
                <CardTitle>
                  Pratinjau batch #{selectedBatchId}
                  {selectedBatch
                    ? ` — ${selectedBatch.importType} (${selectedBatch.totalRows} baris)`
                    : ""}
                </CardTitle>
                <CardDescription>
                  {selectedBatch
                    ? `Status ${selectedBatch.status}; ${selectedBatch.validRows} valid, ${selectedBatch.invalidRows} tidak valid.`
                    : "Memuat pratinjau baris."}
                </CardDescription>
              </div>
              {canWrite && selectedBatch !== null && (
                <div className="flex flex-wrap gap-2">
                  {selectedBatch.status !== "imported" &&
                    selectedBatch.status !== "cancelled" && (
                      <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => void runBatchAction("validate")}
                        disabled={actionBusy !== null}
                      >
                        <RefreshCw aria-hidden="true" />
                        {actionBusy === "validate" ? "Memvalidasi..." : "Validasi"}
                      </Button>
                    )}
                  {selectedBatch.status === "ready" && (
                    <Button
                      type="button"
                      size="sm"
                      onClick={() => void runBatchAction("commit")}
                      disabled={actionBusy !== null}
                    >
                      <CheckCircle2 aria-hidden="true" />
                      {actionBusy === "commit" ? "Mengkomit..." : "Komit"}
                    </Button>
                  )}
                  {selectedBatch.status !== "imported" && (
                    <Button
                      type="button"
                      variant="destructive"
                      size="sm"
                      onClick={() => void runBatchAction("cancel")}
                      disabled={actionBusy !== null}
                    >
                      <XCircle aria-hidden="true" />
                      {actionBusy === "cancel" ? "Membatalkan..." : "Batalkan"}
                    </Button>
                  )}
                </div>
              )}
            </div>
          </CardHeader>
          <CardContent className="flex flex-col gap-4">
            {detailError && (
              <Alert variant="destructive">
                <AlertDescription>{detailError}</AlertDescription>
              </Alert>
            )}

            <div className="grid gap-3 sm:max-w-xs">
              <Label htmlFor="row_status_filter">Filter status baris</Label>
              <Select
                id="row_status_filter"
                value={rowStatusFilter}
                onChange={(event) => {
                  setRowsPage(1);
                  setRowStatusFilter(event.target.value);
                }}
              >
                <option value="">Semua status</option>
                <option value="valid">Valid</option>
                <option value="invalid">Tidak valid</option>
                <option value="imported">Terimpor</option>
                <option value="skipped">Dilewati</option>
              </Select>
            </div>

            {rows === null && (
              <div className="flex flex-col gap-2">
                <Skeleton className="h-10 w-full" />
                <Skeleton className="h-10 w-full" />
              </div>
            )}

            {rows !== null && rows.length === 0 && !detailError && (
              <Alert>
                <AlertDescription>
                  Tidak ada baris pada filter ini.
                </AlertDescription>
              </Alert>
            )}

            {rows !== null && rows.length > 0 && (
              <div className="overflow-x-auto">
                <table className="w-full min-w-[880px] text-left text-sm">
                  <thead className="border-b text-muted-foreground">
                    <tr>
                      <th className="py-2 pr-3 font-medium">Baris</th>
                      <th className="py-2 pr-3 font-medium">Status</th>
                      <th className="py-2 pr-3 font-medium">Pratinjau</th>
                      <th className="py-2 font-medium">Error</th>
                    </tr>
                  </thead>
                  <tbody>
                    {rows.map((row) => (
                      <tr key={row.id} className="border-b last:border-b-0">
                        <td className="py-2 pr-3">{row.rowNumber}</td>
                        <td className="py-2 pr-3">
                          <Badge
                            variant={
                              ROW_STATUS_VARIANT[row.validationStatus] ??
                              "outline"
                            }
                          >
                            {row.validationStatus}
                          </Badge>
                          {row.importedEntityType !== null && (
                            <p className="text-xs text-muted-foreground">
                              {row.importedEntityType} #{row.importedEntityId}
                            </p>
                          )}
                        </td>
                        <td className="py-2 pr-3">
                          <dl className="grid max-w-md gap-1 text-xs">
                            {Object.entries(row.preview)
                              .filter(([, value]) => value !== null)
                              .slice(0, 8)
                              .map(([key, value]) => (
                                <div key={key} className="flex gap-2">
                                  <dt className="font-medium">{key}:</dt>
                                  <dd>{previewText(value)}</dd>
                                </div>
                              ))}
                          </dl>
                        </td>
                        <td className="py-2">
                          {Object.keys(row.validationErrors).length === 0 ? (
                            <span className="text-muted-foreground">-</span>
                          ) : (
                            <ul className="list-disc space-y-1 pl-4 text-xs text-destructive">
                              {Object.entries(row.validationErrors).map(
                                ([field, messages]) => (
                                  <li key={field}>
                                    <span className="font-medium">{field}:</span>{" "}
                                    {(Array.isArray(messages) ? messages : [messages])
                                      .map(String)
                                      .join("; ")}
                                  </li>
                                ),
                              )}
                            </ul>
                          )}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}

            {rowsMeta.last_page > 1 && (
              <div className="flex items-center justify-between text-sm">
                <span className="text-muted-foreground">
                  Halaman {rowsMeta.current_page} dari {rowsMeta.last_page} (
                  {rowsMeta.total} baris)
                </span>
                <div className="flex gap-2">
                  <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={rowsPage <= 1}
                    onClick={() => setRowsPage((current) => Math.max(1, current - 1))}
                  >
                    Sebelumnya
                  </Button>
                  <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={rowsPage >= rowsMeta.last_page}
                    onClick={() => setRowsPage((current) => current + 1)}
                  >
                    Berikutnya
                  </Button>
                </div>
              </div>
            )}
          </CardContent>
        </Card>
      )}
    </div>
  );
}
