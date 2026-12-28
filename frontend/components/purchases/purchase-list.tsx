"use client";

import { useState } from "react";
import { useAuth } from "@/components/auth-provider";
import { Forbidden } from "@/components/forbidden";
import { PurchaseDialog } from "@/components/purchases/purchase-dialog";
import { ActionForm } from "@/components/ui/action-form";
import { Button } from "@/components/ui/button";
import { Field } from "@/components/ui/field";
import { Modal } from "@/components/ui/modal";
import { Pager } from "@/components/ui/pager";
import { api } from "@/lib/api";
import { dateTime, money } from "@/lib/format";
import { useResource } from "@/lib/use-resource";
import type { ApiResource, Paginated } from "@/types/auth";
import type { Purchase, Supplier } from "@/types/inventory";

export function PurchaseList() {
  const { can } = useAuth();
  const allowed = can("purchases.view");
  const [page, setPage] = useState(1);
  const [open, setOpen] = useState<{ id: number | null } | null>(null);
  const [addingSupplier, setAddingSupplier] = useState(false);
  const purchases = useResource<Paginated<Purchase>>(allowed ? `/purchases?page=${page}` : null);
  const suppliers = useResource<ApiResource<Supplier[]>>(allowed ? "/suppliers" : null);

  if (!allowed || purchases.error?.status === 403) {
    return <Forbidden />;
  }

  return (
    <>
      <div className="mb-4 flex flex-wrap items-center gap-3">
        <h1 className="mr-auto text-xl font-semibold">Purchases</h1>
        {can("purchases.create") && (
          <>
            <Button variant="outline" onClick={() => setAddingSupplier(true)}>
              New supplier
            </Button>
            <Button onClick={() => setOpen({ id: null })}>New purchase</Button>
          </>
        )}
      </div>
      {purchases.error && <p role="alert">{purchases.error.message}</p>}
      {!purchases.data ? (
        !purchases.error && <p role="status">Loading purchases…</p>
      ) : (
        <>
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm whitespace-nowrap">
              <thead>
                <tr className="border-b">
                  <th className="py-2 pr-4">Number</th>
                  <th className="pr-4">Date</th>
                  <th className="pr-4">Supplier</th>
                  <th className="pr-4 text-right">Total</th>
                  <th className="pr-4">Status</th>
                  <th>
                    <span className="sr-only">Actions</span>
                  </th>
                </tr>
              </thead>
              <tbody>
                {purchases.data.data.map((purchase) => (
                  <tr key={purchase.id} className="border-b">
                    <td className="py-2 pr-4">{purchase.number}</td>
                    <td className="pr-4">{dateTime(purchase.created_at)}</td>
                    <td className="pr-4">{purchase.supplier ?? "—"}</td>
                    <td className="pr-4 text-right">{money(purchase.total)}</td>
                    <td className="pr-4 capitalize">{purchase.status}</td>
                    <td className="text-right">
                      <Button variant="outline" onClick={() => setOpen({ id: purchase.id })}>
                        Open
                      </Button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {purchases.data.data.length === 0 && <p className="py-4 text-muted-foreground">No purchases yet.</p>}
          <Pager meta={purchases.data.meta} onPage={setPage} />
        </>
      )}
      {open && <PurchaseDialog id={open.id} suppliers={suppliers.data?.data ?? []} onSaved={purchases.reload} onClose={() => setOpen(null)} />}
      {addingSupplier && (
        <Modal title="New supplier" onClose={() => setAddingSupplier(false)}>
          <ActionForm
            submitLabel="Add supplier"
            onSubmit={async (form) => {
              await api("/suppliers", { method: "POST", body: { name: form.get("name"), phone: form.get("phone") || null, address: form.get("address") || null } });
              suppliers.reload();
              setAddingSupplier(false);
            }}
          >
            <Field label="Name" name="name" required />
            <Field label="Phone" name="phone" type="tel" />
            <Field label="Address" name="address" />
          </ActionForm>
        </Modal>
      )}
    </>
  );
}
