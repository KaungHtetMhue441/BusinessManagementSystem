"use client";

import { useState } from "react";
import { useAuth } from "@/components/auth-provider";
import { useLanguage } from "@/components/language-provider";
import { PurchaseReturns } from "@/components/purchases/purchase-returns";
import { SupplierPayments } from "@/components/purchases/supplier-payments";
import { ActionForm } from "@/components/ui/action-form";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Modal } from "@/components/ui/modal";
import { SelectField } from "@/components/ui/select-field";
import { api } from "@/lib/api";
import { money, quantity } from "@/lib/format";
import { useResource } from "@/lib/use-resource";
import type { ApiResource } from "@/types/auth";
import type { ProductOption, Purchase, Supplier } from "@/types/inventory";

interface Props {
  id: number | null;
  suppliers: Supplier[];
  onSaved: () => void;
  onClose: () => void;
}

export function PurchaseDialog({ id, suppliers, ...props }: Props) {
  const { t } = useLanguage();
  const existing = useResource<ApiResource<Purchase>>(id ? `/purchases/${id}` : null);

  if (id && !existing.data) {
    return (
      <Modal title="Purchase" onClose={props.onClose}>
        <p role="status">{existing.error ? existing.error.message : t("Loading…")}</p>
      </Modal>
    );
  }

  return <PurchaseForm onPaid={existing.reload} purchase={existing.data?.data} suppliers={suppliers} {...props} />;
}

function PurchaseForm({ purchase, suppliers, onSaved, onClose, onPaid }: Omit<Props, "id"> & { purchase?: Purchase; onPaid: () => void }) {
  const { can } = useAuth();
  const { t } = useLanguage();
  const options = useResource<ApiResource<ProductOption[]>>("/product-options");
  const [lines, setLines] = useState(
    () =>
      purchase?.items?.map((item, key) => ({ key, product_id: String(item.product_id), unit_id: String(item.unit_id), quantity: quantity(item.quantity), unit_cost: item.unit_cost })) ?? [
        { key: 0, product_id: "", unit_id: "", quantity: "", unit_cost: "" },
      ],
  );
  const editable = purchase ? purchase.status === "draft" && can("purchases.update") : can("purchases.create");

  function setLine(key: number, values: Partial<(typeof lines)[number]>) {
    setLines(lines.map((line) => (line.key === key ? { ...line, ...values } : line)));
  }

  async function act(action: "receive" | "cancel", question: string) {
    if (window.confirm(t(question))) {
      await api(`/purchases/${purchase!.id}/${action}`, { method: "POST" });
      onSaved();
      onClose();
    }
  }

  return (
    <Modal title={purchase ? `${purchase.number} (${purchase.status})` : "New purchase"} onClose={onClose}>
      {!editable ? (
        <>
          <p className="mb-2 text-sm">{t("Supplier")}: {purchase?.supplier ?? "—"}</p>
          <ul className="text-sm">
            {purchase?.items?.map((item, index) => (
              <li key={index} className="flex justify-between gap-2 border-b py-1">
                <span>
                  {item.product} · {quantity(item.quantity)} {item.unit} × {money(item.unit_cost)}
                </span>
                <span>{money(item.line_total)}</span>
              </li>
            ))}
          </ul>
          <p className="mt-2 text-right font-semibold">{t("Total")} {money(purchase?.total ?? "0")}</p>
        </>
      ) : (
        <ActionForm
          submitLabel="Save draft"
          onSubmit={async (form) => {
            await api(purchase ? `/purchases/${purchase.id}` : "/purchases", {
              method: purchase ? "PUT" : "POST",
              body: {
                supplier_id: Number(form.get("supplier_id")) || null,
                items: lines.map((line) => ({ product_id: Number(line.product_id), unit_id: Number(line.unit_id), quantity: line.quantity, unit_cost: line.unit_cost })),
              },
            });
            onSaved();
            onClose();
          }}
        >
          <SelectField key={suppliers.length} label="Supplier (optional)" name="supplier_id" defaultValue={purchase?.supplier_id ?? ""}>
            <option value="">No supplier</option>
            {suppliers.map((supplier) => (
              <option key={supplier.id} value={supplier.id}>
                {supplier.name}
              </option>
            ))}
          </SelectField>
          {lines.map((line) => {
            const product = options.data?.data.find((option) => String(option.id) === line.product_id);

            return (
              <div key={line.key} className="flex flex-col gap-2 rounded-lg border p-2">
                <SelectField
                  label="Product"
                  value={line.product_id}
                  required
                  onChange={(event) => {
                    const chosen = options.data?.data.find((option) => String(option.id) === event.target.value);
                    setLine(line.key, { product_id: event.target.value, unit_id: String(chosen?.units[0].unit_id ?? "") });
                  }}
                >
                  <option value="">Choose…</option>
                  {options.data?.data.map((option) => (
                    <option key={option.id} value={option.id}>
                      {option.name}
                    </option>
                  ))}
                </SelectField>
                <div className="flex gap-2">
          <Input aria-label={t("Quantity")} placeholder={t("Qty")} inputMode="decimal" value={line.quantity} required onChange={(event) => setLine(line.key, { quantity: event.target.value })} />
                  <select aria-label={t("Unit")} value={line.unit_id} required onChange={(event) => setLine(line.key, { unit_id: event.target.value })} className="h-9 rounded-md border bg-background px-1 text-sm">
                    {product?.units.map((unit) => (
                      <option key={unit.unit_id} value={unit.unit_id}>
                        {unit.symbol}
                      </option>
                    ))}
                  </select>
                  <Input aria-label={t("Cost per unit")} placeholder={t("Cost each RM")} inputMode="decimal" value={line.unit_cost} required onChange={(event) => setLine(line.key, { unit_cost: event.target.value })} />
                </div>
                {lines.length > 1 && (
                  <Button type="button" variant="outline" className="self-start" onClick={() => setLines(lines.filter((other) => other.key !== line.key))}>
                    {t("Remove line")}
                  </Button>
                )}
              </div>
            );
          })}
          <Button type="button" variant="outline" className="self-start" onClick={() => setLines([...lines, { key: lines.at(-1)!.key + 1, product_id: "", unit_id: "", quantity: "", unit_cost: "" }])}>
            {t("Add line")}
          </Button>
        </ActionForm>
      )}
      {purchase?.status === "received" && (
        <>
          <SupplierPayments purchase={purchase} onChanged={onPaid} />
          <PurchaseReturns purchase={purchase} onChanged={onPaid} />
        </>
      )}
      {purchase?.status === "draft" && (
        <div className="mt-5 flex flex-col gap-3 border-t pt-3">
          {can("purchases.receive") && (
            <ActionForm submitLabel="Receive into stock" onSubmit={() => act("receive", "Receive these goods into stock? This cannot be undone.")}>
              <p className="text-sm text-muted-foreground">{t("Receiving uses the last saved draft")} ({money(purchase.total)}). {t("Save your changes first.")}</p>
            </ActionForm>
          )}
          {can("purchases.cancel") && (
            <ActionForm submitLabel="Cancel purchase" onSubmit={() => act("cancel", "Cancel this draft?")}>
              {null}
            </ActionForm>
          )}
        </div>
      )}
    </Modal>
  );
}
