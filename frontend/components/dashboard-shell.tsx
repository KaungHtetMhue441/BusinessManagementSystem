"use client";

import { LogOut } from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useState, type ReactNode } from "react";
import { useAuth } from "@/components/auth-provider";
import { MobileNav } from "@/components/mobile-nav";
import { SidebarNav } from "@/components/sidebar-nav";
import { LanguageSwitcher } from "@/components/language-switcher";
import { useLanguage } from "@/components/language-provider";
import { Button } from "@/components/ui/button";

export function DashboardShell({ children }: { children: ReactNode }) {
  const { session, logout, reload } = useAuth();
  const { t } = useLanguage();
  const router = useRouter();
  const [logoutError, setLogoutError] = useState<string | null>(null);

  useEffect(() => {
    if (session.status === "guest") {
      router.replace("/login");
    }
  }, [session.status, router]);

  const authenticated = session.status === "authenticated";

  async function handleLogout() {
    try {
      setLogoutError(null);
      await logout();
    } catch (error) {
      setLogoutError(error instanceof Error ? error.message : "Could not sign out.");
    }
  }

  return (
    <div className="flex flex-1">
      <aside className="sticky top-0 hidden h-dvh w-64 shrink-0 flex-col border-r bg-card md:flex print:hidden">
        <p className="shrink-0 border-b px-6 py-5 text-base font-semibold tracking-tight">{t("Business Manager")}</p>
        <div className="min-h-0 flex-1 overflow-y-auto overscroll-contain">
          <SidebarNav />
        </div>
      </aside>
      <div className="flex min-w-0 flex-1 flex-col">
        <header className="sticky top-0 z-20 flex items-center gap-3 border-b bg-background/95 px-4 py-3 shadow-sm backdrop-blur md:px-6 print:hidden">
          <MobileNav />
          <LanguageSwitcher />
          {authenticated ? (
            <>
              <Link href="/dashboard/account" className="ml-auto min-w-0 rounded-md px-2 text-right text-sm hover:bg-muted">
                <span className="block truncate font-medium">{session.user.name}</span>
                <span className="block truncate text-xs text-muted-foreground">{session.user.roles.join(", ")}</span>
              </Link>
              <Button onClick={() => void handleLogout()}>
                <LogOut className="size-4" aria-hidden />
                <span className="sr-only sm:not-sr-only">{t("Log out")}</span>
              </Button>
            </>
          ) : (
            <span className="ml-auto text-sm text-muted-foreground">{t("Business Manager")}</span>
          )}
        </header>
        {session.status === "loading" && <p role="status" className="mx-4 mt-4 md:mx-6">{t("Checking your session…")}</p>}
        {session.status === "guest" && <p role="status" className="mx-4 mt-4 md:mx-6">{t("You are not signed in. Redirecting…")}</p>}
        {session.status === "error" && (
          <div role="alert" className="mx-4 mt-4 flex flex-wrap items-center justify-between gap-3 md:mx-6">
            <p>{session.message}</p>
            <Button onClick={() => void reload()}>{t("Try again")}</Button>
          </div>
        )}
        {logoutError && (
          <p role="alert" className="px-6 py-2 text-sm text-destructive">
            {logoutError}
          </p>
        )}
        <main className="min-w-0 flex-1 bg-muted/20 p-4 md:p-6 lg:p-8">
          <div hidden={!authenticated} aria-hidden={!authenticated}>
            {children}
          </div>
        </main>
      </div>
    </div>
  );
}
