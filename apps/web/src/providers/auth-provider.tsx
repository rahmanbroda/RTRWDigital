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
import { apiFetch } from "@/lib/api/client";
import type { AuthState, AuthUser } from "@/lib/auth/types";

interface AuthContextValue extends AuthState {
  /** Memuat ulang status autentikasi dari Laravel. */
  refresh: () => Promise<void>;
}

const AuthContext = createContext<AuthContextValue | null>(null);

const GUEST_STATE: AuthState = { status: "guest", user: null };

/**
 * Menyediakan state autentikasi global berbasis cookie/session Sanctum.
 *
 * Catatan Phase 0: endpoint /api/v1/auth/me belum tersedia, sehingga semua
 * pengunjung berstatus "guest". Endpoint tersebut dibuat pada Phase 1
 * (Autentikasi & Peran). Jangan menyimpan kredensial/token di localStorage.
 */
export function AuthProvider({ children }: { children: ReactNode }) {
  const [state, setState] = useState<AuthState>({
    status: "unknown",
    user: null,
  });
  const [reloadKey, setReloadKey] = useState(0);

  useEffect(() => {
    let active = true;

    apiFetch<AuthUser>("/api/v1/auth/me")
      .then((response) => {
        if (active) {
          setState({ status: "authenticated", user: response.data });
        }
      })
      .catch(() => {
        // 401 (belum masuk) atau endpoint belum tersedia (Phase 0) → guest.
        if (active) {
          setState(GUEST_STATE);
        }
      });

    return () => {
      active = false;
    };
  }, [reloadKey]);

  const refresh = useCallback(async () => {
    setReloadKey((key) => key + 1);
  }, []);

  const value = useMemo<AuthContextValue>(
    () => ({ ...state, refresh }),
    [state, refresh],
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
