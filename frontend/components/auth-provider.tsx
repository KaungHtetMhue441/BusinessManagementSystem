"use client";

import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from "react";
import { api, ApiError, fetchCsrfCookie, onUnauthorized } from "@/lib/api";
import type { ApiResource, AuthUser } from "@/types/auth";

type Session =
  | { status: "loading" }
  | { status: "error"; message: string }
  | { status: "guest"; expired: boolean }
  | { status: "authenticated"; user: AuthUser };

interface AuthContextValue {
  session: Session;
  login: (email: string, password: string) => Promise<void>;
  logout: () => Promise<void>;
  reload: () => Promise<void>;
  can: (permission: string) => boolean;
}

const AuthContext = createContext<AuthContextValue | null>(null);

export function AuthProvider({ children }: { children: ReactNode }) {
  const [session, setSession] = useState<Session>({ status: "loading" });

  const reload = useCallback(async () => {
    try {
      const { data } = await api<ApiResource<AuthUser>>("/auth/me");
      setSession({ status: "authenticated", user: data });
    } catch (error) {
      if (error instanceof ApiError && error.status === 401) {
        setSession((current) => (current.status === "guest" ? current : { status: "guest", expired: false }));
      } else {
        setSession({ status: "error", message: error instanceof Error ? error.message : "Something went wrong." });
      }
    }
  }, []);

  useEffect(() => {
    onUnauthorized(() =>
      setSession((current) => (current.status === "authenticated" ? { status: "guest", expired: true } : current)),
    );
    // eslint-disable-next-line react-hooks/set-state-in-effect -- state is set after the request resolves
    void reload();
  }, [reload]);

  const login = useCallback(async (email: string, password: string) => {
    await fetchCsrfCookie();
    const { data } = await api<ApiResource<AuthUser>>("/auth/login", { method: "POST", body: { email, password } });
    setSession({ status: "authenticated", user: data });
  }, []);

  const logout = useCallback(async () => {
    try {
      await api<void>("/auth/logout", { method: "POST" });
    } catch (error) {
      if (!(error instanceof ApiError && error.status === 401)) {
        throw error;
      }
    }

    setSession({ status: "guest", expired: false });
  }, []);

  const can = useCallback(
    (permission: string) => session.status === "authenticated" && session.user.permissions.includes(permission),
    [session],
  );

  return <AuthContext value={{ session, login, logout, reload, can }}>{children}</AuthContext>;
}

export function useAuth(): AuthContextValue {
  const context = useContext(AuthContext);

  if (!context) {
    throw new Error("useAuth must be used inside AuthProvider.");
  }

  return context;
}
