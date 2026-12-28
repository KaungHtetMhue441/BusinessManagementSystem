import type { Metadata } from "next";
import { Suspense } from "react";
import { OrderScreen } from "@/components/orders/order-screen";

export const metadata: Metadata = { title: "Order" };

export default function OrderPage({ params }: PageProps<"/dashboard/orders/[id]">) {
  return (
    <Suspense fallback={<p role="status">Loading order…</p>}>
      {params.then(({ id }) => (
        <OrderScreen id={id} />
      ))}
    </Suspense>
  );
}
