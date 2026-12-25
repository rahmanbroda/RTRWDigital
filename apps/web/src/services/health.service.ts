import { apiFetch } from "@/lib/api/client";
import type { ApiEnvelope } from "@/lib/api/contracts";

export interface HealthComponentStatus {
  status: "ok" | "error";
}

export interface HealthData {
  status: "ok" | "degraded";
  application: string;
  environment: string;
  php: string;
  laravel: string;
  timezone: string;
  server_time: string;
  components: {
    database: HealthComponentStatus & { driver: string; version?: string };
    storage: HealthComponentStatus;
  };
}

/**
 * Layer service: satu-satunya tempat komponen UI mengakses data.
 * Komponen TIDAK boleh memanggil fetch langsung, sehingga transport
 * (backend asli / mock pengujian) dapat dipertukarkan tanpa mengubah UI.
 */
export function getHealth(): Promise<ApiEnvelope<HealthData>> {
  return apiFetch<HealthData>("/api/health");
}
