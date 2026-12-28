"use client";

import { LogOut } from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useState, type ReactNode } from "react";
import { useAuth } from "@/components/auth-provider";
import { MobileNav } from "@/components/mobile-nav";
import { SidebarNav } from "@/components/sidebar-nav";
import { Button } from "@/components/ui/button";

export function DashboardShell({ children }: { children: ReactNode }) {
  const { session, logout, reload } = useAuth();
  const router = useRouter();
  const [logoutError, setLogoutError] = useState<string | null>(null);

  useEffect(() => {
    if (session.status === "guest") {
      router.replace("/login");
    }
  }, [session.status, router]);

  if (session.status === "error") {
    return (
      <div role="alert" className="m-auto flex flex-col items-center gap-3">
        <p>{session.message}</p>
        <Button onClick={() => void reload()}>Try again</Button>
      </div>
    );
  }

  if (session.status !== "authenticated") {
    return (
      <p role="status" className="m-auto text-muted-foreground">
        {session.status === "loading" ? "Checking your session…" : "You are not signed in. Redirecting…"}
      </p>
    );
  }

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
      <aside className="sticky top-0 hidden h-screen w-60 shrink-0 overflow-y-auto border-r md:block print:hidden">
        <p className="border-b px-6 py-4 font-semibold">Business Manager</p>
        <SidebarNav />
      </aside>
      <div className="flex min-w-0 flex-1 flex-col">
        <header className="flex items-center gap-3 border-b px-4 py-3 md:px-6 print:hidden">
          <MobileNav />
          <Link href="/dashboard/account" className="ml-auto min-w-0 rounded-md px-2 text-right text-sm hover:bg-muted">
            <span className="block truncate font-medium">{session.user.name}</span>
            <span className="block truncate text-xs text-muted-foreground">{session.user.roles.join(", ")}</span>
          </Link>
          <Button onClick={() => void handleLogout()}>
            <LogOut className="size-4" aria-hidden />
            <span className="sr-only sm:not-sr-only">Log out</span>
          </Button>
        </header>
        {logoutError && (
          <p role="alert" className="px-6 py-2 text-sm text-destructive">
            {logoutError}
          </p>
        )}
        <main className="p-4 md:p-6">{children}</main>
      </div>
    </div>
  );
}
