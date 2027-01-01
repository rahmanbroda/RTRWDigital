import { apiFetch } from "@/lib/api/client";
import { buildQuery, toPagedResult } from "@/lib/api/pagination";
import type {
  HouseholdCreateInput,
  HouseholdItem,
  HouseholdUpdateInput,
  PagedResult,
  ResidentCreateInput,
  ResidentDocumentItem,
  ResidentDocumentUploadInput,
  ResidentEventCreateInput,
  ResidentEventItem,
  ResidentItem,
  ResidentUpdateInput,
} from "@/lib/population/types";

export async function listHouseholds(params: {
  rt_id?: number;
  status?: string;
  kk_number?: string;
  q?: string;
  page?: number;
  per_page?: number;
} = {}): Promise<PagedResult<HouseholdItem>> {
  const query = buildQuery(params);
  const response = await apiFetch<HouseholdItem[]>(`/api/v1/households${query}`);
  return toPagedResult(response.data, response.meta);
}

export async function getHousehold(id: number): Promise<HouseholdItem> {
  const response = await apiFetch<HouseholdItem>(`/api/v1/households/${id}`);
  return response.data;
}

export async function createHousehold(
  input: HouseholdCreateInput,
): Promise<HouseholdItem> {
  const response = await apiFetch<HouseholdItem>("/api/v1/households", {
    method: "POST",
    body: input as unknown as Record<string, unknown>,
  });
  return response.data;
}

export async function updateHousehold(
  id: number,
  input: HouseholdUpdateInput,
): Promise<HouseholdItem> {
  const response = await apiFetch<HouseholdItem>(`/api/v1/households/${id}`, {
    method: "PATCH",
    body: input as unknown as Record<string, unknown>,
  });
  return response.data;
}

export async function deleteHousehold(id: number): Promise<void> {
  await apiFetch<null>(`/api/v1/households/${id}`, { method: "DELETE" });
}

export async function listResidents(params: {
  rt_id?: number;
  household_id?: number;
  status?: string;
  gender?: string;
  kk_number?: string;
  q?: string;
  page?: number;
  per_page?: number;
} = {}): Promise<PagedResult<ResidentItem>> {
  const query = buildQuery(params);
  const response = await apiFetch<ResidentItem[]>(`/api/v1/residents${query}`);
  return toPagedResult(response.data, response.meta);
}

export async function getResident(id: number): Promise<ResidentItem> {
  const response = await apiFetch<ResidentItem>(`/api/v1/residents/${id}`);
  return response.data;
}

export async function createResident(
  input: ResidentCreateInput,
): Promise<ResidentItem> {
  const response = await apiFetch<ResidentItem>("/api/v1/residents", {
    method: "POST",
    body: input as unknown as Record<string, unknown>,
  });
  return response.data;
}

export async function updateResident(
  id: number,
  input: ResidentUpdateInput,
): Promise<ResidentItem> {
  const response = await apiFetch<ResidentItem>(`/api/v1/residents/${id}`, {
    method: "PATCH",
    body: input as Record<string, unknown>,
  });
  return response.data;
}

export async function deleteResident(id: number): Promise<void> {
  await apiFetch<null>(`/api/v1/residents/${id}`, { method: "DELETE" });
}

export async function listResidentEvents(params: {
  resident_id?: number;
  event_type?: string;
  page?: number;
  per_page?: number;
} = {}): Promise<PagedResult<ResidentEventItem>> {
  const query = buildQuery(params);
  const response = await apiFetch<ResidentEventItem[]>(`/api/v1/events${query}`);
  return toPagedResult(response.data, response.meta);
}

export async function listHouseholdEvents(
  householdId: number,
  params: { event_type?: string; resident_id?: number; page?: number; per_page?: number } = {},
): Promise<PagedResult<ResidentEventItem>> {
  const query = buildQuery(params);
  const response = await apiFetch<ResidentEventItem[]>(
    `/api/v1/households/${householdId}/events${query}`,
  );
  return toPagedResult(response.data, response.meta);
}

export async function listEventsForResident(
  residentId: number,
  params: { event_type?: string; page?: number; per_page?: number } = {},
): Promise<PagedResult<ResidentEventItem>> {
  const query = buildQuery(params);
  const response = await apiFetch<ResidentEventItem[]>(
    `/api/v1/residents/${residentId}/events${query}`,
  );
  return toPagedResult(response.data, response.meta);
}

export async function createHouseholdEvent(
  householdId: number,
  input: ResidentEventCreateInput,
): Promise<ResidentEventItem> {
  const response = await apiFetch<ResidentEventItem>(
    `/api/v1/households/${householdId}/events`,
    {
      method: "POST",
      body: input as unknown as Record<string, unknown>,
    },
  );
  return response.data;
}

export async function listResidentDocuments(
  residentId: number,
  params: { page?: number; per_page?: number } = {},
): Promise<PagedResult<ResidentDocumentItem>> {
  const query = buildQuery(params);
  const response = await apiFetch<ResidentDocumentItem[]>(
    `/api/v1/residents/${residentId}/documents${query}`,
  );
  return toPagedResult(response.data, response.meta);
}

export async function uploadResidentDocument(
  residentId: number,
  input: ResidentDocumentUploadInput,
): Promise<ResidentDocumentItem> {
  const form = new FormData();
  form.append("file", input.file);
  form.append("document_type", input.documentType);
  if (input.documentDate) {
    form.append("document_date", input.documentDate);
  }
  if (input.notes) {
    form.append("notes", input.notes);
  }
  if (input.residentEventId !== undefined) {
    form.append("resident_event_id", String(input.residentEventId));
  }

  const response = await apiFetch<ResidentDocumentItem>(
    `/api/v1/residents/${residentId}/documents`,
    { method: "POST", body: form },
  );
  return response.data;
}
