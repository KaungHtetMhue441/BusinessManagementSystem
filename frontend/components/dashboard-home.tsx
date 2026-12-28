"use client";

import Link from "next/link";
import { useAuth } from "@/components/auth-provider";
import { visibleNavigation } from "@/lib/navigation";
import { money, quantity } from "@/lib/format";
import { useResource } from "@/lib/use-resource";

interface Summary {
  today?: { orders: number; net: string | number; by_area: Record<string, string | number> };
  open_orders?: number;
  week?: { date: string; label: string; net: string | number }[];
  pending_approvals?: number;
  debt_outstanding?: string | number;
  stock_value?: string | number;
  top_products?: { product: string; qty: string | number; revenue: string | number }[];
  low_stock?: { product: string | null; quantity: string }[];
  tables?: { occupied: number; total: number };
  rooms?: { occupied: number; total: number };
}

function Stat({ label, value, href }: { label: string; value: string | number; href?: string }) {
  const card = (
    <div className="rounded-xl border bg-card p-4 hover:bg-muted">
      <p className="text-sm text-muted-foreground">{label}</p>
      <p className="mt-1 text-2xl font-semibold tabular-nums">{value}</p>
    </div>
  );

  return href ? <Link href={href}>{card}</Link> : card;
}

function WeekChart({ week }: { week: { date: string; label: string; net: string | number }[] }) {
  const max = Math.max(1, ...week.map((day) => Number(day.net)));

  return (
    <div className="rounded-xl border bg-card p-4">
      <h2 className="mb-3 text-sm font-semibold text-muted-foreground uppercase">Sales — last 7 days</h2>
      <div className="flex h-36 items-end gap-2">
        {week.map((day) => (
          <div key={day.date} className="group flex flex-1 flex-col items-center gap-1" title={`${day.date}: ${money(day.net)}`}>
            <span className="text-[11px] tabular-nums text-muted-foreground opacity-0 transition-opacity group-hover:opacity-100">
              {money(day.net)}
            </span>
            <div
              className="w-full rounded-t bg-primary/80 transition-all group-hover:bg-primary"
              style={{ height: `${Math.max(2, (Number(day.net) / max) * 100)}%` }}
            />
            <span className="text-xs text-muted-foreground">{day.label}</span>
          </div>
        ))}
      </div>
    </div>
  );
}

export function DashboardHome() {
  const { session, can } = useAuth();
  const { data } = useResource<{ data: Summary }>(session.status === "authenticated" ? "/dashboard/summary" : null);
  const summary = data?.data;

  if (session.status !== "authenticated") {
    return null;
  }

  return (
    <>
      <h1 className="text-xl font-semibold">Welcome, {session.user.name}</h1>

      {summary && (
        <>
          <div className="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            {summary.today && <Stat label="Today's sales" value={money(summary.today.net)} href="/dashboard/reports" />}
            {summary.today && <Stat label="Orders today" value={summary.today.orders} href="/dashboard/orders" />}
            {summary.open_orders !== undefined && <Stat label="Open orders" value={summary.open_orders} href="/dashboard/orders" />}
            {summary.pending_approvals !== undefined && summary.pending_approvals > 0 && (
              <Stat label="Credit approvals pending" value={summary.pending_approvals} href="/dashboard/orders" />
            )}
            {summary.debt_outstanding !== undefined && <Stat label="Outstanding debt" value={money(summary.debt_outstanding)} href="/dashboard/customers" />}
            {summary.stock_value !== undefined && <Stat label="Stock value" value={money(summary.stock_value)} href="/dashboard/inventory" />}
            {summary.tables && <Stat label="Tables in use" value={`${summary.tables.occupied} / ${summary.tables.total}`} href="/dashboard/restaurant" />}
            {summary.rooms && <Stat label="KTV rooms in use" value={`${summary.rooms.occupied} / ${summary.rooms.total}`} href="/dashboard/ktv" />}
          </div>

          {summary.week && (
            <div className="mt-4 grid gap-3 lg:grid-cols-3">
              <div className="lg:col-span-2">
                <WeekChart week={summary.week} />
              </div>
              <div className="rounded-xl border bg-card p-4">
                <h2 className="mb-3 text-sm font-semibold text-muted-foreground uppercase">Today by area</h2>
                {Object.entries(summary.today?.by_area ?? {}).map(([area, net]) => (
                  <p key={area} className="flex justify-between border-b py-2 text-sm last:border-0">
                    <span className="capitalize">{area.replace("_", " ")}</span>
                    <span className="tabular-nums">{money(net)}</span>
                  </p>
                ))}
                {Object.keys(summary.today?.by_area ?? {}).length === 0 && (
                  <p className="text-sm text-muted-foreground">No sales yet today.</p>
                )}
              </div>
            </div>
          )}

          {(summary.top_products || summary.low_stock) && (
            <div className="mt-4 grid gap-3 lg:grid-cols-2">
              {summary.top_products && (
                <div className="rounded-xl border bg-card p-4">
                  <h2 className="mb-3 text-sm font-semibold text-muted-foreground uppercase">Top sellers — 7 days</h2>
                  {summary.top_products.map((row, index) => (
                    <p key={row.product} className="flex justify-between border-b py-2 text-sm last:border-0">
                      <span>
                        <span className="mr-2 text-muted-foreground">{index + 1}.</span>
                        {row.product}
                        <span className="ml-2 text-muted-foreground">× {quantity(row.qty)}</span>
                      </span>
                      <span className="tabular-nums">{money(row.revenue)}</span>
                    </p>
                  ))}
                  {summary.top_products.length === 0 && <p className="text-sm text-muted-foreground">No sales this week.</p>}
                </div>
              )}
              {summary.low_stock && (
                <div className="rounded-xl border bg-card p-4">
                  <h2 className="mb-3 text-sm font-semibold text-muted-foreground uppercase">Low stock</h2>
                  {summary.low_stock.map((row) => (
                    <p key={row.product} className="flex justify-between border-b py-2 text-sm last:border-0">
                      <span>{row.product}</span>
                      <span className="tabular-nums text-amber-600">{quantity(row.quantity)} left</span>
                    </p>
                  ))}
                  {summary.low_stock.length === 0 && <p className="text-sm text-muted-foreground">Nothing running low.</p>}
                </div>
              )}
            </div>
          )}
        </>
      )}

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
