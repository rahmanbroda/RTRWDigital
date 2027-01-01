import { apiFetch } from "@/lib/api/client";
import { buildQuery, toPagedResult } from "@/lib/api/pagination";
import type {
  ImportBatchItem,
  ImportRowItem,
  ImportType,
  PagedResult,
} from "@/lib/population/types";

export async function listImportBatches(params: {
  status?: string;
  import_type?: string;
  rt_id?: number;
  page?: number;
  per_page?: number;
} = {}): Promise<PagedResult<ImportBatchItem>> {
  const query = buildQuery(params);
  const response = await apiFetch<ImportBatchItem[]>(
    `/api/v1/data-imports${query}`,
  );
  return toPagedResult(response.data, response.meta);
}

export async function getImportBatch(id: number): Promise<ImportBatchItem> {
  const response = await apiFetch<ImportBatchItem>(`/api/v1/data-imports/${id}`);
  return response.data;
}

export async function uploadImportFile(input: {
  file: File;
  importType: ImportType;
  rtId: number;
}): Promise<ImportBatchItem> {
  const form = new FormData();
  form.append("file", input.file);
  form.append("import_type", input.importType);
  form.append("rt_id", String(input.rtId));

  const response = await apiFetch<ImportBatchItem>("/api/v1/data-imports", {
    method: "POST",
    body: form,
  });
  return response.data;
}

export async function listImportRows(
  batchId: number,
  params: { status?: string; page?: number; per_page?: number } = {},
): Promise<PagedResult<ImportRowItem>> {
  const query = buildQuery(params);
  const response = await apiFetch<ImportRowItem[]>(
    `/api/v1/data-imports/${batchId}/rows${query}`,
  );
  return toPagedResult(response.data, response.meta);
}

export async function validateImportBatch(
  batchId: number,
): Promise<ImportBatchItem> {
  const response = await apiFetch<ImportBatchItem>(
    `/api/v1/data-imports/${batchId}/validate`,
    { method: "POST" },
  );
  return response.data;
}

export async function commitImportBatch(
  batchId: number,
): Promise<ImportBatchItem> {
  const response = await apiFetch<ImportBatchItem>(
    `/api/v1/data-imports/${batchId}/commit`,
    { method: "POST" },
  );
  return response.data;
}

export async function cancelImportBatch(
  batchId: number,
): Promise<ImportBatchItem> {
  const response = await apiFetch<ImportBatchItem>(
    `/api/v1/data-imports/${batchId}/cancel`,
    { method: "POST" },
  );
  return response.data;
}
