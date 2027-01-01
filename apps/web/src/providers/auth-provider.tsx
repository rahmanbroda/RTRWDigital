"use client";

import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useState,
  type ReactNode,
} from "react";
import type { AuthState, AuthUser } from "@/lib/auth/types";
import {
  changeOwnPassword,
  getCurrentUser,
  loginAccount,
  logoutAccount,
  type ChangePasswordInput,
} from "@/services/auth.service";

interface AuthContextValue extends AuthState {
  /** Memuat ulang status autentikasi dari GET /api/v1/auth/me. */
  refresh: () => Promise<AuthUser | null>;
  /** Login cookie/session Sanctum; kredensial tidak pernah disimpan di browser. */
  login: (identifier: string, password: string) => Promise<AuthUser>;
  /** Mengakhiri sesi aktif dan mengosongkan state autentikasi klien. */
  logout: () => Promise<void>;
  /** Ganti kata sandi sendiri, termasuk saat wajib ganti kata sandi. */
  changePassword: (input: ChangePasswordInput) => Promise<AuthUser>;
}

const AuthContext = createContext<AuthContextValue | null>(null);

const GUEST_STATE: AuthState = { status: "guest", user: null };

/**
 * Menyediakan state autentikasi global berbasis cookie/session Sanctum.
 *
 * - Sumber kebenaran status sesi adalah backend `GET /api/v1/auth/me`.
 * - State klien hanya untuk UX; otorisasi tetap ditegakkan Laravel Policy.
 * - Tidak ada password/token/identitas yang disimpan di localStorage.
 */
export function AuthProvider({ children }: { children: ReactNode }) {
  const [state, setState] = useState<AuthState>({
    status: "unknown",
    user: null,
  });

  const loadSession = useCallback(async (): Promise<AuthUser | null> => {
    try {
      const user = await getCurrentUser();
      setState({ status: "authenticated", user });
      return user;
    } catch {
      // 401 (belum masuk) atau backend tidak dapat dihubungi: fail-closed guest.
      setState(GUEST_STATE);
      return null;
    }
  }, []);

  useEffect(() => {
    let active = true;

    getCurrentUser()
      .then((user) => {
        if (active) {
          setState({ status: "authenticated", user });
        }
      })
      .catch(() => {
        if (active) {
          setState(GUEST_STATE);
        }
      });

    return () => {
      active = false;
    };
  }, []);

  const refresh = useCallback(async (): Promise<AuthUser | null> => {
    return loadSession();
  }, [loadSession]);

  const login = useCallback(
    async (identifier: string, password: string): Promise<AuthUser> => {
      const user = await loginAccount({ identifier, password });
      setState({ status: "authenticated", user });
      return user;
    },
    [],
  );

  const logout = useCallback(async (): Promise<void> => {
    try {
      await logoutAccount();
    } finally {
      setState(GUEST_STATE);
    }
  }, []);

  const changePassword = useCallback(
    async (input: ChangePasswordInput): Promise<AuthUser> => {
      const user = await changeOwnPassword(input);
      setState({ status: "authenticated", user });
      return user;
    },
    [],
  );

  const value = useMemo<AuthContextValue>(
    () => ({ ...state, refresh, login, logout, changePassword }),
    [state, refresh, login, logout, changePassword],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

/** Hook status autentikasi. Wajib dipakai di dalam <AuthProvider>. */
export function useAuth(): AuthContextValue {
  const context = useContext(AuthContext);
  if (!context) {
    throw new Error("useAuth harus dipakai di dalam <AuthProvider>.");
  }
  return context;
}
