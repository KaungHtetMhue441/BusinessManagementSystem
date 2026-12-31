"use client";

import Link from "next/link";
import { ArrowRight, ClipboardList, Clock3, ReceiptText, ShoppingBag } from "lucide-react";
import { useState } from "react";
import { useAuth } from "@/components/auth-provider";
import { useLanguage } from "@/components/language-provider";
import { Forbidden } from "@/components/forbidden";
import { CheckoutDialog } from "@/components/orders/checkout-dialog";
import { OrderEditor } from "@/components/orders/order-editor";
import { Receipt } from "@/components/orders/receipt";
import { Button } from "@/components/ui/button";
import { Pager } from "@/components/ui/pager";
import { api } from "@/lib/api";
import { dateTime, money } from "@/lib/format";
import { useResource } from "@/lib/use-resource";
import type { ApiResource, Paginated } from "@/types/auth";
import type { Order } from "@/types/order";

export function GroceryPos() {
  const { can } = useAuth();
  const { t } = useLanguage();
  const allowed = can("grocery.view");
  const open = useResource<Paginated<Order>>(allowed ? "/orders?status=open&order_type=retail" : null);
  const [ordersPage, setOrdersPage] = useState(1);
  const todayOrders = useResource<Paginated<Order>>(allowed ? `/orders?today=1&order_type=retail&page=${ordersPage}` : null);
  const [cycle, setCycle] = useState(0);
  const [paying, setPaying] = useState<Order | null>(null);
  const [done, setDone] = useState<Order | null>(null);

  if (!allowed || open.error?.status === 403) {
    return <Forbidden />;
  }

  async function finish() {
    if (!paying) {
      return;
    }
    try {
      const { data } = await api<ApiResource<Order>>(`/orders/${paying.id}`);
      setDone(data.status === "open" ? null : data);
      open.reload();
      todayOrders.reload();
    } catch {
      open.reload();
      todayOrders.reload();
    }
  }

  const openRetail = open.data?.data ?? [];

  return (
    <div className="mx-auto max-w-7xl space-y-5">
      <section className="relative overflow-hidden rounded-3xl border bg-gradient-to-br from-emerald-500/10 via-card to-card p-5 shadow-sm print:hidden sm:p-7">
        <div className="pointer-events-none absolute -right-12 -top-16 size-56 rounded-full bg-emerald-500/10 blur-3xl" />
        <div className="relative flex flex-col gap-5 lg:flex-row lg:items-end lg:justify-between">
          <div>
            <span className="mb-3 inline-flex items-center gap-2 rounded-full border bg-background/70 px-3 py-1 text-xs font-semibold uppercase tracking-wide text-emerald-700 dark:text-emerald-300"><ShoppingBag className="size-3.5" aria-hidden />{t("Point of sale")}</span>
            <h1 className="text-3xl font-semibold tracking-tight sm:text-4xl">{t("Grocery sale")}</h1>
            <p className="mt-2 max-w-xl text-sm text-muted-foreground sm:text-base">{t("Scan or search products, build the basket, then save and take payment.")}</p>
          </div>
          <div className="flex flex-wrap items-center gap-2">
            <div className="inline-flex h-10 items-center gap-2 rounded-xl border bg-background/70 px-3 text-sm"><ClipboardList className="size-4 text-muted-foreground" aria-hidden /><span className="font-semibold tabular-nums">{openRetail.length}</span><span className="text-muted-foreground">{t("Held orders")}</span></div>
            {openRetail.length > 0 && <Link href={`/dashboard/orders/${openRetail[0].id}`} className="inline-flex h-10 items-center gap-2 rounded-xl border bg-background/70 px-3 text-sm font-medium hover:bg-muted">{t("Open held order")}<ArrowRight className="size-4" aria-hidden /></Link>}
          </div>
        </div>
      </section>
      {openRetail.length > 0 && <section className="print:hidden"><div className="mb-2 flex items-center gap-2"><h2 className="text-sm font-semibold text-muted-foreground">{t("Held orders")}</h2><span className="rounded-full bg-amber-500/10 px-2 py-0.5 text-xs font-semibold text-amber-700 dark:text-amber-300">{openRetail.length}</span></div><ul className="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">{openRetail.map((order) => <li key={order.id}><Link href={`/dashboard/orders/${order.id}`} className="group flex items-center gap-3 rounded-xl border bg-card p-3 shadow-sm transition hover:border-primary/30 hover:shadow-md"><span className="grid size-9 shrink-0 place-items-center rounded-lg bg-amber-500/10 text-amber-700 dark:text-amber-300"><ReceiptText className="size-4" aria-hidden /></span><span className="min-w-0 flex-1"><span className="block truncate text-sm font-semibold">{order.number}</span><span className="mt-0.5 block text-xs text-muted-foreground">{t("Held sale")}</span></span><span className="shrink-0 text-sm font-semibold tabular-nums">{money(order.total)}</span><ArrowRight className="size-4 shrink-0 text-muted-foreground transition group-hover:translate-x-0.5" aria-hidden /></Link></li>)}</ul></section>}
      {done ? (
        <div className="flex flex-col gap-4">
          <Receipt order={done} />
          <div className="flex gap-2 print:hidden">
            <Button onClick={() => window.print()}>{t("Print receipt")}</Button>
            <Button
              variant="outline"
              onClick={() => {
                setDone(null);
                setCycle((c) => c + 1);
              }}
            >
              {t("New sale")}
            </Button>
          </div>
        </div>
      ) : (
        <OrderEditor
          key={cycle}
          presetType="retail"
          onSaved={(order, thenPay) => {
            if (thenPay) {
              setPaying(order);
            } else {
              open.reload();
              todayOrders.reload();
              setCycle((c) => c + 1);
            }
          }}
        />
      )}
      <section className="overflow-hidden rounded-2xl border bg-card shadow-sm print:hidden">
        <div className="flex flex-wrap items-center gap-3 border-b p-4 sm:p-5">
          <span className="grid size-10 place-items-center rounded-xl bg-sky-500/10 text-sky-700 dark:text-sky-300"><ClipboardList className="size-5" aria-hidden /></span>
          <div className="mr-auto"><h2 className="font-semibold tracking-tight">{t("Today's orders")}</h2><p className="mt-0.5 text-sm text-muted-foreground">{t("Grocery orders created today")}</p></div>
          {todayOrders.data && <span className="rounded-full bg-muted px-3 py-1 text-xs font-semibold tabular-nums">{todayOrders.data.meta.total} {t("orders")}</span>}
        </div>
        {todayOrders.error ? <p role="alert" className="m-4">{todayOrders.error.message}</p> : !todayOrders.data ? <div role="status" className="space-y-2 p-4"><span className="sr-only">{t("Loading orders…")}</span><div className="h-14 animate-pulse rounded-xl bg-muted/60" /><div className="h-14 animate-pulse rounded-xl bg-muted/60" /></div> : todayOrders.data.data.length === 0 ? <div className="px-5 py-9 text-center"><p className="font-medium">{t("No grocery orders today.")}</p><p className="mt-1 text-sm text-muted-foreground">{t("Orders will appear here after you save a sale.")}</p></div> : (
          <>
          <ul className="divide-y">
            {todayOrders.data.data.map((order) => (
              <li key={order.id}>
                <Link href={`/dashboard/orders/${order.id}`} className="group flex flex-wrap items-center gap-3 px-4 py-3 transition hover:bg-muted/30 sm:gap-4 sm:px-5">
                  <span className={`grid size-10 shrink-0 place-items-center rounded-xl ${order.status === "completed" ? "bg-emerald-500/10 text-emerald-700 dark:text-emerald-300" : order.status === "open" ? "bg-amber-500/10 text-amber-700 dark:text-amber-300" : "bg-muted text-muted-foreground"}`}><ReceiptText className="size-5" aria-hidden /></span>
                  <span className="min-w-32 flex-1"><span className="flex flex-wrap items-center gap-2"><span className="font-semibold">{order.number}</span><span className={`rounded-full px-2 py-0.5 text-[11px] font-semibold ${order.status === "completed" ? "bg-emerald-500/10 text-emerald-700 dark:text-emerald-300" : order.status === "open" ? "bg-amber-500/10 text-amber-700 dark:text-amber-300" : "bg-muted text-muted-foreground"}`}>{t(order.status)}</span></span><span className="mt-1 flex items-center gap-1.5 text-xs text-muted-foreground"><Clock3 className="size-3.5" aria-hidden />{dateTime(order.created_at)}{order.customer ? ` · ${order.customer}` : ` · ${t("Walk-in customer")}`}</span></span>
                  <span className="text-xs text-muted-foreground">{t(order.payment_status)}</span>
                  <span className="min-w-24 text-right text-sm font-semibold tabular-nums">{money(order.total)}</span>
                  <ArrowRight className="size-4 text-muted-foreground transition group-hover:translate-x-0.5" aria-hidden />
                </Link>
              </li>
            ))}
          </ul>
          {todayOrders.data.meta.last_page > 1 && <div className="px-4 pb-4 sm:px-5"><Pager meta={todayOrders.data.meta} onPage={setOrdersPage} /></div>}
          </>
        )}
      </section>
      {paying && !done && (
        <CheckoutDialog
          order={paying}
          onChanged={() => void finish()}
          onClose={() => {
            setPaying(null);
            if (!done) {
              open.reload();
              todayOrders.reload();
            }
          }}
        />
      )}
    </div>
  );
}
