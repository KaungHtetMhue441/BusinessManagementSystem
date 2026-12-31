"use client";

import { useState } from "react";
import { useLanguage } from "@/components/language-provider";
import { ActionForm } from "@/components/ui/action-form";
import { Button } from "@/components/ui/button";
import { Field } from "@/components/ui/field";
import { Input } from "@/components/ui/input";
import { Modal } from "@/components/ui/modal";
import { SelectField } from "@/components/ui/select-field";
import { api } from "@/lib/api";
import { useResource } from "@/lib/use-resource";
import type { ApiResource } from "@/types/auth";
import type { ProductOption } from "@/types/inventory";

interface Props {
  kind: "usage" | "adjustment";
  onSaved: () => void;
  onClose: () => void;
}

export function StockDocumentDialog({ kind, onSaved, onClose }: Props) {
  const { t } = useLanguage();
  const usage = kind === "usage";
  const [idempotencyKey] = useState(() => crypto.randomUUID());
  const [lines, setLines] = useState([{ key: 0, product_id: "", quantity: "", unit_cost: "" }]);
  const options = useResource<ApiResource<ProductOption[]>>("/product-options");

  function setLine(key: number, field: "product_id" | "quantity" | "unit_cost", value: string) {
    setLines(lines.map((line) => (line.key === key ? { ...line, [field]: value } : line)));
  }

  return (
    <Modal title={usage ? "Record stock usage" : "Adjust stock"} onClose={onClose}>
      <ActionForm
        submitLabel={usage ? "Record usage" : "Save adjustment"}
        onSubmit={async (form) => {
          const items = lines.map((line) =>
            usage
              ? { product_id: Number(line.product_id), quantity: line.quantity }
              : { product_id: Number(line.product_id), quantity_change: line.quantity, unit_cost: line.unit_cost || null },
          );
          await api(usage ? "/stock-usages" : "/stock-adjustments", {
            method: "POST",
            body: {
              idempotency_key: idempotencyKey,
              items,
              ...(usage ? { business_area: form.get("business_area"), note: form.get("note") || null } : { reason: form.get("reason") }),
            },
          });
          onSaved();
          onClose();
        }}
      >
        {usage ? (
          <>
            <SelectField label="Used by" name="business_area">
              <option value="restaurant">Restaurant</option>
              <option value="ktv">KTV</option>
              <option value="grocery">Grocery</option>
            </SelectField>
            <Field label="Note (optional)" name="note" />
          </>
        ) : (
          <>
              <p className="text-sm text-muted-foreground">{t("Use a positive number to add stock (including opening stock) and a negative number to remove it.")}</p>
            <Field label="Reason" name="reason" placeholder="Opening stock, count correction, damaged…" required />
          </>
        )}
        {lines.map((line) => (
          <div key={line.key} className="flex flex-col gap-2 rounded-lg border p-2">
            <SelectField label="Product" value={line.product_id} required onChange={(event) => setLine(line.key, "product_id", event.target.value)}>
              <option value="">Choose…</option>
              {options.data?.data.map((product) => (
                <option key={product.id} value={product.id}>
                  {product.name} ({product.units[0].symbol})
                </option>
              ))}
            </SelectField>
            <div className="flex gap-2">
              <Input aria-label="Quantity" placeholder={usage ? "Quantity used" : "Change (+/-)"} inputMode="decimal" value={line.quantity} required onChange={(event) => setLine(line.key, "quantity", event.target.value)} />
              {!usage && (
                <Input aria-label="Unit cost" placeholder="Unit cost RM" inputMode="decimal" value={line.unit_cost} onChange={(event) => setLine(line.key, "unit_cost", event.target.value)} />
              )}
              {lines.length > 1 && (
                <Button type="button" variant="outline" onClick={() => setLines(lines.filter((other) => other.key !== line.key))}>
                  Remove
                </Button>
              )}
            </div>
          </div>
        ))}
        <Button type="button" variant="outline" className="self-start" onClick={() => setLines([...lines, { key: lines.at(-1)!.key + 1, product_id: "", quantity: "", unit_cost: "" }])}>
          Add line
        </Button>
      </ActionForm>
    </Modal>
  );
}
