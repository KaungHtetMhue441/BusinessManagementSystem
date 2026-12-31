"use client";

import { LayoutDashboard, type LucideIcon } from "lucide-react";
import Link from "next/link";
import { usePathname } from "next/navigation";
import { Suspense } from "react";
import { useAuth } from "@/components/auth-provider";
import { useLanguage } from "@/components/language-provider";
import { visibleNavigation } from "@/lib/navigation";
import { cn } from "@/lib/utils";

export function SidebarNav({ onNavigate }: { onNavigate?: () => void }) {
  const { can } = useAuth();
  const { t } = useLanguage();

  function item(href: string, label: string, Icon: LucideIcon) {
    return <SidebarNavItem key={href} href={href} label={t(label)} Icon={Icon} onNavigate={onNavigate} />;
  }

  return (
    <nav aria-label="Main" className="flex flex-col gap-4 p-3">
      <ul>{item("/dashboard", "Dashboard", LayoutDashboard)}</ul>
      {visibleNavigation(can).map((group) => (
        <div key={group.title}>
          <p className="px-3 pb-1 text-xs font-semibold text-muted-foreground uppercase">{t(group.title)}</p>
          <ul className="flex flex-col gap-0.5">{group.modules.map(({ href, label, icon }) => item(href, label, icon))}</ul>
        </div>
      ))}
    </nav>
  );
}

function SidebarNavItem({ href, label, Icon, onNavigate }: { href: string; label: string; Icon: LucideIcon; onNavigate?: () => void }) {
  return (
    <li>
      <Suspense fallback={<NavLink href={href} label={label} Icon={Icon} onNavigate={onNavigate} />}>
        <ActiveNavLink href={href} label={label} Icon={Icon} onNavigate={onNavigate} />
      </Suspense>
    </li>
  );
}

function ActiveNavLink({ href, label, Icon, onNavigate }: { href: string; label: string; Icon: LucideIcon; onNavigate?: () => void }) {
  const pathname = usePathname();
  const active = pathname === href || (href !== "/dashboard" && pathname.startsWith(`${href}/`));

  return <NavLink href={href} label={label} Icon={Icon} onNavigate={onNavigate} active={active} />;
}

function NavLink({ href, label, Icon, onNavigate, active = false }: { href: string; label: string; Icon: LucideIcon; onNavigate?: () => void; active?: boolean }) {
  return (
    <Link
      href={href}
      onClick={onNavigate}
      aria-current={active ? "page" : undefined}
      className={cn(
        "flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-muted-foreground transition-colors hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background",
        active && "bg-primary text-primary-foreground shadow-sm hover:bg-primary hover:text-primary-foreground",
      )}
    >
      <Icon className="size-4" aria-hidden />
      {label}
    </Link>
  );
}
