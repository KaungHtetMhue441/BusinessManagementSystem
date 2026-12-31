"use client";

import { useState } from "react";
import { useAuth } from "@/components/auth-provider";
import { useLanguage } from "@/components/language-provider";
import { Forbidden } from "@/components/forbidden";
import { SupplierManager } from "@/components/catalog/supplier-manager";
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
  const { t } = useLanguage();
  const allowed = can("purchases.view");
  const [page, setPage] = useState(1);
  const [open, setOpen] = useState<{ id: number | null } | null>(null);
  const [addingSupplier, setAddingSupplier] = useState(false);
  const [editingSuppliers, setEditingSuppliers] = useState(false);
  const purchases = useResource<Paginated<Purchase>>(allowed ? `/purchases?page=${page}` : null);
  const suppliers = useResource<ApiResource<Supplier[]>>(allowed ? "/suppliers" : null);

  if (!allowed || purchases.error?.status === 403) {
    return <Forbidden />;
  }

  return (
    <>
      <div className="mb-5 flex flex-wrap items-end gap-3 rounded-2xl border bg-gradient-to-br from-card to-muted/50 p-5 shadow-sm sm:p-6">
        <div className="mr-auto"><p className="text-sm font-medium text-muted-foreground">{t("Purchases report")}</p><h1 className="mt-1 text-2xl font-semibold tracking-tight">{t("Purchases")}</h1></div>
        {can("purchases.update") && (
          <Button variant="outline" onClick={() => setEditingSuppliers(true)}>
            {t("Edit suppliers")}
          </Button>
        )}
        {can("purchases.create") && (
          <>
            <Button variant="outline" onClick={() => setAddingSupplier(true)}>
              {t("New supplier")}
            </Button>
            <Button onClick={() => setOpen({ id: null })}>{t("New purchase")}</Button>
          </>
        )}
      </div>
      {purchases.error && <p role="alert">{purchases.error.message}</p>}
      {!purchases.data ? (
        !purchases.error && <p role="status">{t("Loading purchases…")}</p>
      ) : (
        <>
          <div className="overflow-x-auto rounded-2xl border bg-card shadow-sm">
            <table className="w-full text-left text-sm whitespace-nowrap">
              <thead className="bg-muted/80 text-xs uppercase tracking-wide text-muted-foreground">
                <tr className="border-b">
                  <th className="px-4 py-3 font-semibold">{t("Number")}</th>
                  <th className="px-4 py-3 font-semibold">{t("Date")}</th>
                  <th className="px-4 py-3 font-semibold">{t("Supplier")}</th>
                  <th className="px-4 py-3 text-right font-semibold">{t("Total")}</th>
                  <th className="px-4 py-3 font-semibold">{t("Status")}</th>
                  <th>
                    <span className="sr-only">Actions</span>
                  </th>
                </tr>
              </thead>
              <tbody>
                {purchases.data.data.map((purchase) => (
                  <tr key={purchase.id} className="border-b last:border-0 transition-colors hover:bg-muted/40">
                    <td className="px-4 py-3 font-semibold text-primary">{purchase.number}</td>
                    <td className="px-4 py-3 text-muted-foreground">{dateTime(purchase.created_at)}</td>
                    <td className="pr-4">{purchase.supplier ?? "—"}</td>
                    <td className="px-4 py-3 text-right font-semibold tabular-nums">{money(purchase.total)}</td>
                    <td className="px-4 py-3"><span className={`rounded-full px-2.5 py-1 text-xs font-semibold capitalize ${purchase.status === "received" ? "bg-emerald-500/10 text-emerald-700 dark:text-emerald-300" : purchase.status === "cancelled" ? "bg-rose-500/10 text-rose-700 dark:text-rose-300" : "bg-amber-500/10 text-amber-800 dark:text-amber-300"}`}>{t(purchase.status)}</span></td>
                    <td className="px-4 py-3 text-right">
                      <Button variant="outline" onClick={() => setOpen({ id: purchase.id })}>
                        {t("Open")}
                      </Button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {purchases.data.data.length === 0 && <p className="py-4 text-muted-foreground">{t("No purchases yet.")}</p>}
          <Pager meta={purchases.data.meta} onPage={setPage} />
        </>
      )}
      {open && <PurchaseDialog id={open.id} suppliers={suppliers.data?.data ?? []} onSaved={purchases.reload} onClose={() => setOpen(null)} />}
      {editingSuppliers && <SupplierManager suppliers={suppliers.data?.data ?? []} onSaved={suppliers.reload} onClose={() => setEditingSuppliers(false)} />}
      {addingSupplier && (
        <Modal title={t("New supplier")} onClose={() => setAddingSupplier(false)}>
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
