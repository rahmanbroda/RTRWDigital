/**
 * Tipe state autentikasi sisi klien.
 *
 * PENTING: state ini hanya untuk UX (menampilkan/menyembunyikan menu).
 * Otorisasi sebenarnya selalu ditegakkan di Laravel Policy pada setiap endpoint.
 */
export type AuthStatus = "unknown" | "authenticated" | "guest";

export interface AuthRole {
  code: string;
  name: string;
  scope?: {
    rwId: number | null;
    rtId: number | null;
  };
}

/** Bentuk user dari endpoint GET /api/v1/auth/me (diaktifkan pada Phase 1). */
export interface AuthUser {
  id: number;
  username: string | null;
  householdId: number | null;
  mustChangePassword: boolean;
  roles: AuthRole[];
}

export interface AuthState {
  status: AuthStatus;
  user: AuthUser | null;
}
