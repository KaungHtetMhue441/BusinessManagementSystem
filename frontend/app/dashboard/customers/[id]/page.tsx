import type { Metadata } from "next";
import { Suspense } from "react";
import { CustomerDetail } from "@/components/customers/customer-detail";

export const metadata: Metadata = { title: "Customer" };

export default function CustomerPage({ params }: PageProps<"/dashboard/customers/[id]">) {
  return (
    <Suspense fallback={<p role="status">Loading customer…</p>}>
      {params.then(({ id }) => (
        <CustomerDetail id={id} />
      ))}
    </Suspense>
  );
}
