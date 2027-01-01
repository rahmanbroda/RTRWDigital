import { apiFetch } from "@/lib/api/client";
import { buildQuery, toPagedResult } from "@/lib/api/pagination";
import type {
  HouseInput,
  HouseItem,
  PagedResult,
  RtInput,
  RtItem,
  RwProfile,
  RwProfileUpdateInput,
} from "@/lib/population/types";

export async function getRwProfile(): Promise<RwProfile> {
  const response = await apiFetch<RwProfile>("/api/v1/rw-profile");
  return response.data;
}

export async function updateRwProfile(
  input: RwProfileUpdateInput,
): Promise<RwProfile> {
  const response = await apiFetch<RwProfile>("/api/v1/rw-profile", {
    method: "PATCH",
    body: input as Record<string, unknown>,
  });
  return response.data;
}

export async function listRts(params: {
  is_active?: boolean;
  page?: number;
  per_page?: number;
} = {}): Promise<PagedResult<RtItem>> {
  const query = buildQuery({
    is_active:
      params.is_active === undefined ? undefined : params.is_active ? 1 : 0,
    page: params.page,
    per_page: params.per_page,
  });
  const response = await apiFetch<RtItem[]>(`/api/v1/rts${query}`);
  return toPagedResult(response.data, response.meta);
}

export async function getRt(id: number): Promise<RtItem> {
  const response = await apiFetch<RtItem>(`/api/v1/rts/${id}`);
  return response.data;
}

export async function createRt(input: RtInput): Promise<RtItem> {
  const response = await apiFetch<RtItem>("/api/v1/rts", {
    method: "POST",
    body: input as Record<string, unknown>,
  });
  return response.data;
}

export async function updateRt(
  id: number,
  input: RtInput,
): Promise<RtItem> {
  const response = await apiFetch<RtItem>(`/api/v1/rts/${id}`, {
    method: "PATCH",
    body: input as Record<string, unknown>,
  });
  return response.data;
}

export async function deleteRt(id: number): Promise<void> {
  await apiFetch<null>(`/api/v1/rts/${id}`, { method: "DELETE" });
}

export async function listHouses(params: {
  rt_id?: number;
  occupancy_status?: string;
  q?: string;
  page?: number;
  per_page?: number;
} = {}): Promise<PagedResult<HouseItem>> {
  const query = buildQuery(params);
  const response = await apiFetch<HouseItem[]>(`/api/v1/houses${query}`);
  return toPagedResult(response.data, response.meta);
}

export async function getHouse(id: number): Promise<HouseItem> {
  const response = await apiFetch<HouseItem>(`/api/v1/houses/${id}`);
  return response.data;
}

export async function createHouse(input: HouseInput): Promise<HouseItem> {
  const response = await apiFetch<HouseItem>("/api/v1/houses", {
    method: "POST",
    body: input as Record<string, unknown>,
  });
  return response.data;
}

export async function updateHouse(
  id: number,
  input: HouseInput,
): Promise<HouseItem> {
  const response = await apiFetch<HouseItem>(`/api/v1/houses/${id}`, {
    method: "PATCH",
    body: input as Record<string, unknown>,
  });
  return response.data;
}

export async function deleteHouse(id: number): Promise<void> {
  await apiFetch<null>(`/api/v1/houses/${id}`, { method: "DELETE" });
}
