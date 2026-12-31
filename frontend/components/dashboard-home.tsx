"use client";

import Link from "next/link";
import { ArrowDownRight, ArrowUpRight, Boxes, ClipboardList, Coins, Package, ShoppingBag, Store, Users } from "lucide-react";
import { useAuth } from "@/components/auth-provider";
import { useLanguage } from "@/components/language-provider";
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

const iconStyles = {
  green: "bg-emerald-500/10 text-emerald-700 dark:text-emerald-400",
  blue: "bg-sky-500/10 text-sky-700 dark:text-sky-400",
  amber: "bg-amber-500/10 text-amber-700 dark:text-amber-400",
  violet: "bg-violet-500/10 text-violet-700 dark:text-violet-400",
};

function Stat({ label, value, href, icon: Icon, tone = "blue", t }: {
  label: string;
  value: string | number;
  href?: string;
  icon: typeof Coins;
  tone?: keyof typeof iconStyles;
  t: (text: string) => string;
}) {
  const card = (
    <div className="group flex h-full items-start justify-between gap-3 rounded-2xl border bg-card p-4 shadow-sm transition hover:-translate-y-0.5 hover:border-primary/30 hover:shadow-md sm:p-5">
      <div className="min-w-0">
        <p className="text-sm font-medium text-muted-foreground">{t(label)}</p>
        <p className="mt-2 truncate text-2xl font-semibold tracking-tight tabular-nums sm:text-3xl">{value}</p>
        {href && <span className="mt-3 inline-flex items-center gap-1 text-xs font-medium text-muted-foreground group-hover:text-foreground">{t("View details")} <ArrowUpRight className="size-3" aria-hidden /></span>}
      </div>
      <span className={`grid size-10 shrink-0 place-items-center rounded-xl ${iconStyles[tone]}`}><Icon className="size-5" aria-hidden /></span>
    </div>
  );

  return href ? <Link className="rounded-2xl focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" href={href}>{card}</Link> : card;
}

function PanelTitle({ title, note, href, linkLabel, t }: { title: string; note?: string; href?: string; linkLabel?: string; t: (text: string) => string }) {
  return (
    <div className="mb-5 flex items-start justify-between gap-3">
      <div>
        <h2 className="font-semibold tracking-tight">{t(title)}</h2>
        {note && <p className="mt-1 text-sm text-muted-foreground">{t(note)}</p>}
      </div>
      {href && <Link className="shrink-0 rounded-md text-sm font-medium text-muted-foreground hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" href={href}>{t(linkLabel ?? "View all")} <span aria-hidden>→</span></Link>}
    </div>
  );
}

function WeekChart({ week, t }: { week: NonNullable<Summary["week"]>; t: (text: string) => string }) {
  const max = Math.max(1, ...week.map((day) => Math.max(0, Number(day.net))));

  return (
    <section className="rounded-2xl border bg-card p-4 shadow-sm sm:p-5">
      <PanelTitle title="Sales overview" note="Daily sales over the last 7 days" href="/dashboard/reports" linkLabel="Reports" t={t} />
      <div className="mb-4 flex items-end justify-between gap-2 border-b pb-4">
        <div><p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">{t("7-day total")}</p><p className="mt-1 text-2xl font-semibold tracking-tight tabular-nums">{money(week.reduce((total, day) => total + Number(day.net), 0))}</p></div>
        <span className="inline-flex items-center gap-1 rounded-full bg-emerald-500/10 px-2.5 py-1 text-xs font-medium text-emerald-700 dark:text-emerald-400"><ArrowUpRight className="size-3" aria-hidden /> {t("Daily trend")}</span>
      </div>
      <div className="grid grid-cols-7 items-end gap-2 sm:gap-3" role="img" aria-label={`Sales for the last ${week.length} days: ${week.map((day) => `${day.date}, ${money(day.net)}`).join("; ")}`}>
        {week.map((day) => {
          const amount = Math.max(0, Number(day.net));
          return <div key={day.date} className="group flex min-w-0 flex-col items-center gap-2" title={`${day.date}: ${money(day.net)}`}>
            <span className="hidden text-[10px] font-medium tabular-nums text-muted-foreground group-hover:block sm:block">{money(day.net)}</span>
            <div className="flex h-32 w-full items-end overflow-hidden rounded-lg bg-muted/60 px-1 sm:h-40">
              <div className="w-full rounded-t-md bg-primary/80 transition-all group-hover:bg-primary" style={{ height: `${amount > 0 ? Math.max(5, (amount / max) * 100) : 0}%` }} />
            </div>
            <span className="text-xs font-medium text-muted-foreground">{day.label}</span>
          </div>;
        })}
      </div>
    </section>
  );
}

function DataRows({ rows, empty, render }: { rows: number; empty: string; render: () => React.ReactNode }) {
  return rows ? <div className="divide-y">{render()}</div> : <div className="rounded-xl bg-muted/50 px-4 py-8 text-center text-sm text-muted-foreground">{empty}</div>;
}

export function DashboardHome() {
  const { session } = useAuth();
  const { t } = useLanguage();
  const { data, error, reload } = useResource<{ data: Summary }>(session.status === "authenticated" ? "/dashboard/summary" : null);
  const summary = data?.data;

  if (session.status !== "authenticated") return null;

  return (
    <div className="mx-auto max-w-7xl space-y-6">
      <section className="relative overflow-hidden rounded-2xl border bg-gradient-to-br from-card via-card to-muted/70 p-5 shadow-sm sm:p-7">
        <div className="pointer-events-none absolute -right-12 -top-20 size-56 rounded-full bg-primary/5 blur-2xl" />
        <div className="relative flex flex-col justify-between gap-5 sm:flex-row sm:items-end">
          <div>
            <p className="text-sm font-medium text-muted-foreground">{t("Business overview")}</p>
            <h1 className="mt-1 text-2xl font-semibold tracking-tight sm:text-3xl">{t("Welcome back, ")}{session.user.name}</h1>
            <p className="mt-2 max-w-xl text-sm text-muted-foreground">{t("Here’s how your business is doing today.")}</p>
          </div>
          <div className="flex flex-wrap gap-2">
            <Link href="/dashboard/orders" className="inline-flex h-10 items-center gap-2 rounded-xl bg-primary px-4 text-sm font-medium text-primary-foreground shadow-sm transition hover:opacity-90"><ClipboardList className="size-4" aria-hidden /> {t("Orders")}</Link>
            <Link href="/dashboard/inventory" className="inline-flex h-10 items-center gap-2 rounded-xl border bg-background/80 px-4 text-sm font-medium transition hover:bg-muted"><Package className="size-4" aria-hidden /> {t("Inventory")}</Link>
          </div>
        </div>
      </section>

      {error && <div role="alert" className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-destructive/30 bg-destructive/5 px-4 py-3 text-sm"><span>{t("Dashboard data could not be loaded.")} {error.message}</span><button onClick={() => void reload()} className="font-medium underline underline-offset-4">{t("Try again")}</button></div>}

      {!summary && !error && <div role="status" className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4"><span className="sr-only">{t("Loading dashboard")}</span>{Array.from({ length: 4 }, (_, index) => <div key={index} className="h-32 animate-pulse rounded-2xl border bg-muted/50" />)}</div>}

      {summary && <>
        <section>
          <div className="mb-3 flex items-center gap-2"><Store className="size-4 text-muted-foreground" aria-hidden /><h2 className="text-sm font-semibold uppercase tracking-wide text-muted-foreground">{t("Today at a glance")}</h2></div>
          <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            {summary.today && <Stat t={t} label="Today's sales" value={money(summary.today.net)} href="/dashboard/reports" icon={Coins} tone="green" />}
            {summary.today && <Stat t={t} label="Orders today" value={summary.today.orders} href="/dashboard/orders" icon={ShoppingBag} tone="blue" />}
            {summary.open_orders !== undefined && <Stat t={t} label="Open orders" value={summary.open_orders} href="/dashboard/orders" icon={ClipboardList} tone="amber" />}
            {summary.pending_approvals !== undefined && <Stat t={t} label="Credit approvals" value={summary.pending_approvals} href="/dashboard/orders" icon={Users} tone="violet" />}
            {summary.debt_outstanding !== undefined && <Stat t={t} label="Outstanding debt" value={money(summary.debt_outstanding)} href="/dashboard/customers" icon={ArrowDownRight} tone="amber" />}
            {summary.stock_value !== undefined && <Stat t={t} label="Stock value" value={money(summary.stock_value)} href="/dashboard/inventory" icon={Boxes} tone="blue" />}
            {summary.tables && <Stat t={t} label="Tables in use" value={`${summary.tables.occupied} / ${summary.tables.total}`} href="/dashboard/restaurant" icon={Store} tone="green" />}
            {summary.rooms && <Stat t={t} label="KTV rooms in use" value={`${summary.rooms.occupied} / ${summary.rooms.total}`} href="/dashboard/ktv" icon={Users} tone="violet" />}
          </div>
        </section>

        {summary.week && <div className="grid gap-4 xl:grid-cols-[1.7fr_1fr]">
          <WeekChart week={summary.week} t={t} />
          <section className="rounded-2xl border bg-card p-4 shadow-sm sm:p-5">
            <PanelTitle title="Sales by area" note="Today's revenue breakdown" t={t} />
            <DataRows rows={Object.keys(summary.today?.by_area ?? {}).length} empty={t("No sales recorded today yet.")} render={() => Object.entries(summary.today?.by_area ?? {}).map(([area, net]) => <div key={area} className="flex items-center justify-between gap-3 py-3 first:pt-0 last:pb-0"><span className="capitalize text-sm font-medium">{t(area.replaceAll("_", " "))}</span><span className="text-sm font-semibold tabular-nums">{money(net)}</span></div>)} />
          </section>
        </div>}

        {(summary.top_products || summary.low_stock) && <div className="grid gap-4 lg:grid-cols-2">
          {summary.top_products && <section className="rounded-2xl border bg-card p-4 shadow-sm sm:p-5"><PanelTitle title="Top sellers" note="Best-performing products this week" href="/dashboard/reports" t={t} />
            <DataRows rows={summary.top_products.length} empty={t("No product sales this week.")} render={() => summary.top_products!.map((row, index) => <div key={`${row.product}-${index}`} className="flex items-center justify-between gap-3 py-3 first:pt-0 last:pb-0"><div className="flex min-w-0 items-center gap-3"><span className="grid size-8 shrink-0 place-items-center rounded-lg bg-muted text-xs font-semibold text-muted-foreground">{String(index + 1).padStart(2, "0")}</span><div className="min-w-0"><p className="truncate text-sm font-medium">{row.product}</p><p className="mt-0.5 text-xs text-muted-foreground">{quantity(row.qty)} {t("sold")}</p></div></div><span className="shrink-0 text-sm font-semibold tabular-nums">{money(row.revenue)}</span></div>) } />
          </section>}
          {summary.low_stock && <section className="rounded-2xl border bg-card p-4 shadow-sm sm:p-5"><PanelTitle title="Low stock" note="Items that may need replenishment" href="/dashboard/inventory" t={t} />
            <DataRows rows={summary.low_stock.length} empty={t("Everything is sufficiently stocked.")} render={() => summary.low_stock!.map((row, index) => <div key={`${row.product}-${index}`} className="flex items-center justify-between gap-3 py-3 first:pt-0 last:pb-0"><div className="flex min-w-0 items-center gap-3"><span className="grid size-8 shrink-0 place-items-center rounded-lg bg-amber-500/10 text-amber-700 dark:text-amber-400"><Package className="size-4" aria-hidden /></span><span className="truncate text-sm font-medium">{row.product ?? t("Unnamed product")}</span></div><span className="shrink-0 rounded-full bg-amber-500/10 px-2.5 py-1 text-xs font-semibold tabular-nums text-amber-700 dark:text-amber-400">{quantity(row.quantity)} {t("left")}</span></div>) } />
          </section>}
        </div>}
      </>}
    </div>
  );
}
