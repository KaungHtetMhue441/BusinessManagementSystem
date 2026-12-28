"use client";

import { LayoutDashboard, type LucideIcon } from "lucide-react";
import Link from "next/link";
import { usePathname } from "next/navigation";
import { useAuth } from "@/components/auth-provider";
import { visibleNavigation } from "@/lib/navigation";
import { cn } from "@/lib/utils";

export function SidebarNav({ onNavigate }: { onNavigate?: () => void }) {
  const { can } = useAuth();
  const pathname = usePathname();

  function item(href: string, label: string, Icon: LucideIcon) {
    const active = pathname === href || (href !== "/dashboard" && pathname.startsWith(`${href}/`));

    return (
      <li key={href}>
        <Link
          href={href}
          onClick={onNavigate}
          aria-current={active ? "page" : undefined}
          className={cn(
            "flex items-center gap-3 rounded-md px-3 py-2 text-sm hover:bg-muted",
            active && "bg-primary text-primary-foreground hover:bg-primary",
          )}
        >
          <Icon className="size-4" aria-hidden />
          {label}
        </Link>
      </li>
    );
  }

  return (
    <nav aria-label="Main" className="flex flex-col gap-4 p-3">
      <ul>{item("/dashboard", "Dashboard", LayoutDashboard)}</ul>
      {visibleNavigation(can).map((group) => (
        <div key={group.title}>
          <p className="px-3 pb-1 text-xs font-semibold text-muted-foreground uppercase">{group.title}</p>
          <ul className="flex flex-col gap-0.5">{group.modules.map(({ href, label, icon }) => item(href, label, icon))}</ul>
        </div>
      ))}
    </nav>
  );
}
