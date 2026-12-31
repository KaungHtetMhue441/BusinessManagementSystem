"use client";

import Link from "next/link";
import { ArrowRight, Armchair, Clock3, RefreshCw, Utensils, UsersRound } from "lucide-react";
import { useState } from "react";
import { useAuth } from "@/components/auth-provider";
import { useLanguage } from "@/components/language-provider";
import { Forbidden } from "@/components/forbidden";
import { ActionForm } from "@/components/ui/action-form";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Modal } from "@/components/ui/modal";
import { Pager } from "@/components/ui/pager";
import { api } from "@/lib/api";
import { dateTime, money } from "@/lib/format";
import { useResource } from "@/lib/use-resource";
import type { ApiResource, Paginated } from "@/types/auth";
import type { Order } from "@/types/order";

export interface RestaurantTable {
  id: number;
  label: string;
  seats: number | null;
  is_active: boolean;
  open_orders: { id: number; number: string; total: string; created_at: string }[];
}

export function TableBoard() {
  const { can } = useAuth();
  const { t } = useLanguage();
  const allowed = can("restaurant.view");
  const tables = useResource<ApiResource<RestaurantTable[]>>(allowed ? "/restaurant/tables" : null);
  const [ordersPage, setOrdersPage] = useState(1);
  const showOrders = can("orders.view");
  const todayOrders = useResource<Paginated<Order>>(allowed && showOrders ? `/orders?today=1&business_area=restaurant&page=${ordersPage}` : null);
  const [editing, setEditing] = useState<RestaurantTable | "new" | null>(null);

  if (!allowed || tables.error?.status === 403) {
    return <Forbidden />;
  }

  const tableRows = tables.data?.data ?? [];
  const occupied = tableRows.filter((table) => table.open_orders.length > 0).length;
  const free = tableRows.filter((table) => table.is_active && table.open_orders.length === 0).length;
  const inactive = tableRows.filter((table) => !table.is_active).length;
  const reload = () => { tables.reload(); todayOrders.reload(); };

  return (
    <div className="mx-auto max-w-7xl space-y-6">
      <section className="relative overflow-hidden rounded-3xl border bg-gradient-to-br from-orange-500/10 via-card to-card p-5 shadow-sm sm:p-7">
        <div className="pointer-events-none absolute -right-12 -top-16 size-56 rounded-full bg-orange-500/10 blur-3xl" />
        <div className="relative flex flex-col gap-5 lg:flex-row lg:items-end lg:justify-between">
          <div><span className="mb-3 inline-flex items-center gap-2 rounded-full border bg-background/70 px-3 py-1 text-xs font-semibold uppercase tracking-wide text-orange-700 dark:text-orange-300"><Utensils className="size-3.5" aria-hidden />{t("Dining room")}</span><h1 className="text-3xl font-semibold tracking-tight sm:text-4xl">{t("Restaurant")}</h1><p className="mt-2 max-w-xl text-sm text-muted-foreground sm:text-base">{t("Manage table availability and follow dine-in orders from one view.")}</p></div>
          <div className="flex flex-wrap items-center justify-end gap-2"><Button variant="outline" className="size-9 rounded-lg bg-background/70 p-0" aria-label={t("Refresh")} title={t("Refresh")} onClick={reload}><RefreshCw className="size-4" aria-hidden /></Button>{can("restaurant.manage_tables") && <Button className="h-9 rounded-lg px-3 text-sm" onClick={() => setEditing("new")}>+ {t("New table")}</Button>}</div>
        </div>
      </section>
      {tables.error && <p role="alert">{tables.error.message}</p>}
      {tables.data && <section className="grid gap-3 sm:grid-cols-3"><Overview label="Free tables" value={free} icon={Armchair} tone="emerald" t={t} /><Overview label="Occupied tables" value={occupied} icon={UsersRound} tone="orange" t={t} /><Overview label="Out of service" value={inactive} icon={Utensils} tone="slate" t={t} /></section>}
      {!tables.data ? (
        !tables.error && <div role="status" className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3"><span className="sr-only">{t("Loading tables…")}</span>{Array.from({ length: 6 }, (_, index) => <div key={index} className="h-52 animate-pulse rounded-2xl border bg-muted/50" />)}</div>
      ) : (
        <section><div className="mb-3 flex items-end justify-between gap-3"><div><h2 className="font-semibold tracking-tight">{t("Table plan")}</h2><p className="mt-1 text-sm text-muted-foreground">{t("Select an available table to start a dine-in order.")}</p></div><span className="text-sm font-medium tabular-nums text-muted-foreground">{tableRows.length} {t("tables")}</span></div>
          <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            {tableRows.map((table) => (
              <li key={table.id} className={`flex min-h-56 flex-col rounded-2xl border bg-card p-5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-lg ${table.open_orders.length ? "border-orange-500/30 bg-gradient-to-br from-orange-500/5 to-card" : table.is_active ? "border-emerald-500/20" : "border-muted opacity-70"}`}>
                <div className="flex items-start justify-between gap-3"><div className="flex min-w-0 items-center gap-3"><span className={`grid size-12 shrink-0 place-items-center rounded-2xl ${table.open_orders.length ? "bg-orange-500/10 text-orange-700 dark:text-orange-300" : "bg-emerald-500/10 text-emerald-700 dark:text-emerald-300"}`}><Armchair className="size-6" aria-hidden /></span><div className="min-w-0"><h3 className="truncate text-xl font-semibold tracking-tight">{table.label}</h3>{table.seats && <p className="mt-0.5 text-sm text-muted-foreground">{table.seats} {t("seats")}</p>}</div></div><span className={`rounded-full px-2.5 py-1 text-xs font-semibold ${table.open_orders.length ? "bg-orange-500/10 text-orange-700 dark:text-orange-300" : table.is_active ? "bg-emerald-500/10 text-emerald-700 dark:text-emerald-300" : "bg-muted text-muted-foreground"}`}>{t(table.open_orders.length ? "Occupied" : table.is_active ? "Free" : "Not in use")}</span></div>
                {table.open_orders.length ? <div className="mt-4 flex-1 rounded-xl border bg-background/80 p-3.5"><div className="mb-2 flex items-center justify-between gap-2"><p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">{t("Open orders at table")}</p><span className="rounded-full bg-orange-500/10 px-2 py-0.5 text-xs font-bold text-orange-700 dark:text-orange-300">{table.open_orders.length}</span></div><ul className="max-h-40 divide-y overflow-y-auto">{table.open_orders.map((order) => <li key={order.id} className="flex items-center gap-2 py-2 first:pt-0 last:pb-0"><Link href={`/dashboard/orders/${order.id}`} className="min-w-0 flex-1"><span className="block truncate text-sm font-semibold underline-offset-4 hover:underline">{order.number}</span><span className="mt-0.5 flex items-center gap-1 text-xs text-muted-foreground"><Clock3 className="size-3" aria-hidden />{dateTime(order.created_at)}</span></Link><span className="shrink-0 text-sm font-semibold tabular-nums">{money(order.total)}</span></li>)}</ul></div> : <p className="mt-4 flex-1 rounded-xl bg-muted/50 px-3.5 py-3 text-sm text-muted-foreground">{table.is_active ? t("Ready for guests") : t("This table is currently out of service")}</p>}
                <div className="mt-4 flex gap-2">{table.is_active && can("orders.create") && <Link href={`/dashboard/orders/new?type=dine_in&table=${table.id}`} className="inline-flex h-10 flex-1 items-center justify-center rounded-xl bg-primary px-3 text-sm font-medium text-primary-foreground hover:opacity-90">{t(table.open_orders.length ? "Add another order" : "Open order")}</Link>}{can("restaurant.manage_tables") && <Button variant="outline" className="h-10 rounded-xl px-3" onClick={() => setEditing(table)}>{t("Edit")}</Button>}</div>
              </li>
            ))}
            {tableRows.length === 0 && <li className="col-span-full rounded-2xl border border-dashed p-8 text-center text-sm text-muted-foreground">{t("No tables yet. Add your tables with “New table”.")}</li>}
          </ul>
        </section>
      )}
      {showOrders && <section className="overflow-hidden rounded-2xl border bg-card shadow-sm"><div className="flex flex-wrap items-center gap-3 border-b p-4 sm:p-5"><span className="grid size-10 place-items-center rounded-xl bg-sky-500/10 text-sky-700 dark:text-sky-300"><Utensils className="size-5" aria-hidden /></span><div className="mr-auto"><h2 className="font-semibold tracking-tight">{t("Today's restaurant orders")}</h2><p className="mt-0.5 text-sm text-muted-foreground">{t("Dine-in and takeaway orders created today")}</p></div>{todayOrders.data && <span className="rounded-full bg-muted px-3 py-1 text-xs font-semibold tabular-nums">{todayOrders.data.meta.total} {t("orders")}</span>}</div>
        {todayOrders.error ? <p role="alert" className="m-4">{todayOrders.error.message}</p> : !todayOrders.data ? <div role="status" className="space-y-2 p-4"><span className="sr-only">{t("Loading orders…")}</span><div className="h-14 animate-pulse rounded-xl bg-muted/60" /><div className="h-14 animate-pulse rounded-xl bg-muted/60" /></div> : todayOrders.data.data.length ? <><ul className="divide-y">{todayOrders.data.data.map((order) => <li key={order.id}><Link href={`/dashboard/orders/${order.id}`} className="group flex flex-wrap items-center gap-3 px-4 py-3 transition hover:bg-muted/30 sm:gap-4 sm:px-5"><span className={`grid size-10 shrink-0 place-items-center rounded-xl ${order.status === "completed" ? "bg-emerald-500/10 text-emerald-700 dark:text-emerald-300" : order.status === "open" ? "bg-orange-500/10 text-orange-700 dark:text-orange-300" : "bg-muted text-muted-foreground"}`}><Utensils className="size-5" aria-hidden /></span><span className="min-w-32 flex-1"><span className="flex flex-wrap items-center gap-2"><span className="font-semibold">{order.number}</span><span className="rounded-full bg-muted px-2 py-0.5 text-[11px] font-semibold">{t(order.status)}</span></span><span className="mt-1 block text-xs text-muted-foreground">{dateTime(order.created_at)} · {order.table_label ?? order.customer ?? t(order.order_type)}</span></span><span className="text-xs text-muted-foreground">{t(order.payment_status)}</span><span className="min-w-24 text-right text-sm font-semibold tabular-nums">{money(order.total)}</span><ArrowRight className="size-4 text-muted-foreground transition group-hover:translate-x-0.5" aria-hidden /></Link></li>)}</ul>{todayOrders.data.meta.last_page > 1 && <div className="px-4 pb-4 sm:px-5"><Pager meta={todayOrders.data.meta} onPage={setOrdersPage} /></div>}</> : <div className="px-5 py-9 text-center"><p className="font-medium">{t("No restaurant orders today.")}</p><p className="mt-1 text-sm text-muted-foreground">{t("Orders will appear here after a table order is opened.")}</p></div>}</section>}
      {editing && <TableDialog table={editing === "new" ? null : editing} onSaved={reload} onClose={() => setEditing(null)} />}
    </div>
  );
}

function Overview({ label, value, icon: Icon, tone, t }: { label: string; value: number; icon: typeof Armchair; tone: "emerald" | "orange" | "slate"; t: (text: string) => string }) {
  const styles = { emerald: "bg-emerald-500/10 text-emerald-700 dark:text-emerald-300", orange: "bg-orange-500/10 text-orange-700 dark:text-orange-300", slate: "bg-muted text-muted-foreground" };
  return <div className="flex items-center gap-4 rounded-2xl border bg-card p-4 shadow-sm sm:p-5"><span className={`grid size-11 shrink-0 place-items-center rounded-xl ${styles[tone]}`}><Icon className="size-5" aria-hidden /></span><div><p className="text-sm font-medium text-muted-foreground">{t(label)}</p><p className="mt-0.5 text-2xl font-semibold tracking-tight tabular-nums">{value}</p></div></div>;
}

function TableDialog({ table, onSaved, onClose }: { table: RestaurantTable | null; onSaved: () => void; onClose: () => void }) {
  const { t } = useLanguage();
  const [busy, setBusy] = useState(false);

  return (
    <Modal title={table ? `Edit ${table.label}` : "New table"} onClose={onClose}>
      <ActionForm
        submitLabel="Save"
        onSubmit={async (form) => {
          await api(table ? `/restaurant/tables/${table.id}` : "/restaurant/tables", {
            method: table ? "PUT" : "POST",
            body: {
              label: form.get("label"),
              seats: form.get("seats") || null,
              ...(table ? { is_active: form.get("is_active") === "1" } : {}),
            },
          });
          onSaved();
          onClose();
        }}
      >
        <label className="flex flex-col gap-1 text-sm font-medium">
          {t("Label")}
          <Input name="label" required maxLength={30} defaultValue={table?.label ?? ""} placeholder="T-1" />
        </label>
        <label className="flex flex-col gap-1 text-sm font-medium">
          {t("Seats")}
          <Input name="seats" type="number" min={1} max={100} defaultValue={table?.seats ?? ""} />
        </label>
        {table && (
          <label className="flex items-center gap-2 text-sm font-medium">
            <input
              type="checkbox"
              name="is_active"
              value="1"
              checked={table.is_active}
              disabled={busy}
              onChange={async (event) => {
                setBusy(true);
                try {
                  await api(`/restaurant/tables/${table.id}`, {
                    method: "PUT",
                    body: { label: table.label, seats: table.seats, is_active: event.target.checked },
                  });
                  onSaved();
                  onClose();
                } finally {
                  setBusy(false);
                }
              }}
            />
            {t("In use")}
          </label>
        )}
      </ActionForm>
    </Modal>
  );
}
