"use client";

import Link from "next/link";
import { useState } from "react";
import { useAuth } from "@/components/auth-provider";
import { Forbidden } from "@/components/forbidden";
import { CheckoutDialog } from "@/components/orders/checkout-dialog";
import { OrderEditor } from "@/components/orders/order-editor";
import { Receipt } from "@/components/orders/receipt";
import { Button } from "@/components/ui/button";
import { api } from "@/lib/api";
import { money } from "@/lib/format";
import { useResource } from "@/lib/use-resource";
import type { ApiResource, Paginated } from "@/types/auth";
import type { Order } from "@/types/order";

export function GroceryPos() {
  const { can } = useAuth();
  const allowed = can("grocery.view");
  const open = useResource<Paginated<Order>>(allowed ? "/orders?status=open" : null);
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
    const { data } = await api<ApiResource<Order>>(`/orders/${paying.id}`);
    setDone(data.status === "open" ? null : data);
    open.reload();
  }

  const openRetail = open.data?.data.filter((order) => order.order_type === "retail") ?? [];

  return (
    <>
      <div className="mb-4 flex flex-wrap items-center gap-3 print:hidden">
        <h1 className="mr-auto text-xl font-semibold">Grocery sale</h1>
        {openRetail.length > 0 && (
          <span className="flex items-center gap-2 text-sm">
            Held:
            {openRetail.map((order) => (
              <Link key={order.id} href={`/dashboard/orders/${order.id}`} className="rounded-md border px-2 py-1 underline">
                {order.number} · {money(order.total)}
              </Link>
            ))}
          </span>
        )}
      </div>
      {done ? (
        <div className="flex flex-col gap-4">
          <Receipt order={done} />
          <div className="flex gap-2 print:hidden">
            <Button onClick={() => window.print()}>Print receipt</Button>
            <Button
              variant="outline"
              onClick={() => {
                setDone(null);
                setCycle((c) => c + 1);
              }}
            >
              New sale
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
              setCycle((c) => c + 1);
            }
          }}
        />
      )}
      {paying && !done && (
        <CheckoutDialog
          order={paying}
          onChanged={() => void finish()}
          onClose={() => {
            setPaying(null);
            if (!done) {
              open.reload();
            }
          }}
        />
      )}
    </>
  );
}
