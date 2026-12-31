import { apiFetch, fetchCsrfCookie } from "@/lib/api/client";
import type { KkClaim } from "@/lib/claims/types";
import type { AuthUser } from "@/lib/auth/types";

export interface LoginInput {
  identifier: string;
  password: string;
}

export interface ChangePasswordInput {
  current_password: string;
  password: string;
  password_confirmation: string;
}

export interface RegisterAccountInput {
  username: string;
  phone?: string;
  email?: string;
  password: string;
  password_confirmation: string;
  claim_type: "existing" | "new_household";
  kk_number: string;
  claimant_nik: string;
  claimant_name: string;
  requested_rt_id: number;
  requested_house_id?: number;
  proposed_address?: string;
}

export interface RegisterAccountResult {
  account: {
    username: string;
    status: string;
  };
  claim: KkClaim;
}

/** GET /api/v1/auth/me — status sesi Sanctum saat ini. */
export async function getCurrentUser(): Promise<AuthUser> {
  const response = await apiFetch<AuthUser>("/api/v1/auth/me");
  return response.data;
}

/** POST /api/v1/auth/login — cookie/session Sanctum, tanpa token di localStorage. */
export async function loginAccount(input: LoginInput): Promise<AuthUser> {
  await fetchCsrfCookie();
  const response = await apiFetch<{ user: AuthUser }>("/api/v1/auth/login", {
    method: "POST",
    body: {
      identifier: input.identifier,
      password: input.password,
    },
  });
  return response.data.user;
}

/** POST /api/v1/auth/logout — mengakhiri sesi aktif. */
export async function logoutAccount(): Promise<void> {
  await apiFetch<null>("/api/v1/auth/logout", { method: "POST" });
}

/** POST /api/v1/auth/change-password — ganti kata sandi sendiri. */
export async function changeOwnPassword(
  input: ChangePasswordInput,
): Promise<AuthUser> {
  const response = await apiFetch<AuthUser>(
    "/api/v1/auth/change-password",
    {
      method: "POST",
      body: {
        current_password: input.current_password,
        password: input.password,
        password_confirmation: input.password_confirmation,
      },
    },
  );
  return response.data;
}

/** POST /api/v1/auth/register — registrasi mandiri akun + klaim KK. */
export async function registerAccount(
  input: RegisterAccountInput,
): Promise<RegisterAccountResult> {
  await fetchCsrfCookie();
  const body: Record<string, unknown> = {
    username: input.username,
    password: input.password,
    password_confirmation: input.password_confirmation,
    claim_type: input.claim_type,
    kk_number: input.kk_number,
    claimant_nik: input.claimant_nik,
    claimant_name: input.claimant_name,
    requested_rt_id: input.requested_rt_id,
  };

  if (input.phone && input.phone.trim() !== "") {
    body.phone = input.phone.trim();
  }
  if (input.email && input.email.trim() !== "") {
    body.email = input.email.trim();
  }
  if (
    input.requested_house_id !== undefined &&
    Number.isFinite(input.requested_house_id)
  ) {
    body.requested_house_id = input.requested_house_id;
  }
  if (input.proposed_address && input.proposed_address.trim() !== "") {
    body.proposed_address = input.proposed_address.trim();
  }

  const response = await apiFetch<RegisterAccountResult>(
    "/api/v1/auth/register",
    {
      method: "POST",
      body,
    },
  );
  return response.data;
}
