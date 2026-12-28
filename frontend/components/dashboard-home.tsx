"use client";

import Link from "next/link";
import { useAuth } from "@/components/auth-provider";
import { visibleNavigation } from "@/lib/navigation";

export function DashboardHome() {
  const { session, can } = useAuth();

  if (session.status !== "authenticated") {
    return null;
  }

  return (
    <>
      <h1 className="text-xl font-semibold">Welcome, {session.user.name}</h1>
      {visibleNavigation(can).map((group) => (
        <section key={group.title} className="mt-6">
          <h2 className="mb-2 text-sm font-semibold text-muted-foreground uppercase">{group.title}</h2>
          <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            {group.modules.map(({ href, label, icon: Icon, phase, ready }) => (
              <li key={href}>
                <Link href={href} className="flex items-center gap-3 rounded-xl border bg-card p-4 hover:bg-muted">
                  <Icon className="size-6" aria-hidden />
                  <span className="flex flex-col">
                    <span className="font-medium">{label}</span>
                    {!ready && <span className="text-xs text-muted-foreground">Coming in Phase {phase}</span>}
                  </span>
                </Link>
              </li>
            ))}
          </ul>
        </section>
      ))}
    </>
  );
}
