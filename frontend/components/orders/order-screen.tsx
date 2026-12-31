"use client";

import Link from "next/link";
import { useRouter, useSearchParams } from "next/navigation";
import { useState } from "react";
import { useAuth } from "@/components/auth-provider";
import { useLanguage } from "@/components/language-provider";
import { Forbidden } from "@/components/forbidden";
import { CheckoutDialog } from "@/components/orders/checkout-dialog";
import { OrderEditor } from "@/components/orders/order-editor";
import { Receipt } from "@/components/orders/receipt";
import { Button } from "@/components/ui/button";
import { api, ApiError } from "@/lib/api";
import { useResource } from "@/lib/use-resource";
import type { ApiResource } from "@/types/auth";
import type { Order } from "@/types/order";

// A new order moves to its own page, which should then open the payment dialog.
let payOnOpen: string | null = null;

export function OrderScreen({ id }: { id: string }) {
  const { can } = useAuth();
  const { t } = useLanguage();
  const router = useRouter();
  const creating = id === "new";
  const params = useSearchParams();
  const allowed = can(creating ? "orders.create" : "orders.view");
  const { data, error, reload } = useResource<ApiResource<Order>>(allowed && !creating ? `/orders/${encodeURIComponent(id)}` : null);
  const [manualPaying, setManualPaying] = useState(false);
  const [version, setVersion] = useState(0);
  const [actionError, setActionError] = useState<string | null>(null);
  // Navigating here after "Save and take payment" opens the dialog for that order's page.
  const paying = manualPaying || payOnOpen === id;
  const order = data?.data;

  if (!allowed || error?.status === 403) {
    return <Forbidden />;
  }

  // Loaded data stays around while the next order loads; never show one order on another's page.
  if (!creating && (!order || order.id !== Number(id))) {
    return error ? <p role="alert">{error.status === 404 ? "Order not found." : error.message}</p> : <p role="status">Loading order…</p>;
  }

  async function act(path: string, body?: unknown) {
    try {
      setActionError(null);
      await api(path, { method: "POST", body });
      reload();
    } catch (caught) {
      setActionError(caught instanceof ApiError ? (Object.values(caught.errors)[0]?.[0] ?? caught.message) : "Something went wrong.");
    }
  }

  const open = !order || order.status === "open";

  return (
    <>
      <Link href="/dashboard/orders" className="text-sm underline print:hidden">
        ← {t("Orders")}
      </Link>
      <div className="mt-2 mb-4 flex flex-wrap items-center gap-3 print:hidden">
        <h1 className="mr-auto text-2xl font-semibold tracking-tight">{order ? `${order.number} · ${t(order.status)}` : t("New order")}</h1>
        {order?.status === "open" && !order.ktv_session_open && can("payments.create") && can("orders.update") && <Button onClick={() => setManualPaying(true)}>{t("Take payment")}</Button>}
        {order?.status === "open" && can("orders.cancel") && (
          <Button variant="outline" onClick={() => window.confirm("Cancel this order?") && void act(`/orders/${order.id}/cancel`)}>
            {t("Cancel order")}
          </Button>
        )}
        {order?.status === "completed" && <Button onClick={() => window.print()}>{t("Print receipt")}</Button>}
        {order?.status === "completed" && can("orders.void") && (
          <Button
            variant="destructive"
            onClick={() => {
              const reason = window.prompt("Voiding returns the stock, money and credit. Reason:");
              if (reason) {
                void act(`/orders/${order.id}/void`, { reason });
              }
            }}
          >
            {t("Void")}
          </Button>
        )}
      </div>
      {order?.status === "open" && order.ktv_session_open && (
        <p className="mb-3 text-sm text-muted-foreground print:hidden">{t("Close the KTV session (Close & bill) before taking payment.")}</p>
      )}
      {actionError && (
        <p role="alert" className="mb-3 text-sm text-destructive">
          {actionError}
        </p>
      )}
      {open && can(order ? "orders.update" : "orders.create") ? (
        <OrderEditor
          key={`${id}:${version}`}
          order={order}
          presetType={params.get("type") ?? undefined}
          presetTable={params.get("table") ? Number(params.get("table")) : undefined}
          onSaved={(saved, thenPay) => {
            if (creating) {
              payOnOpen = thenPay ? String(saved.id) : null;
              router.push(`/dashboard/orders/${saved.id}`);
              return;
            }
            reload();
            setVersion((current) => current + 1);
            setManualPaying(thenPay);
          }}
        />
      ) : (
        order && <Receipt order={order} />
      )}
      {paying && order && <CheckoutDialog order={order} onChanged={reload} onClose={() => {
            payOnOpen = null;
            setManualPaying(false);
          }} />}
    </>
  );
}
