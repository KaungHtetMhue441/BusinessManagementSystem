"use client";

import { useRef } from "react";
import { useAuth } from "@/components/auth-provider";
import { useLanguage } from "@/components/language-provider";
import { ActionForm } from "@/components/ui/action-form";
import { Field } from "@/components/ui/field";
import { Input } from "@/components/ui/input";
import { api } from "@/lib/api";
import { dateTime, money, quantity, subtractQuantity } from "@/lib/format";
import type { Purchase } from "@/types/inventory";

export function PurchaseReturns({ purchase, onChanged }: { purchase: Purchase; onChanged: () => void }) {
  const { can } = useAuth();
  const { t } = useLanguage();
  const idempotencyKey = useRef<string | null>(null);
  const returnable = (purchase.items ?? []).filter((item) => subtractQuantity(item.quantity, item.returned_quantity ?? "0") !== "0");

  return (
    <section className="mt-5 flex flex-col gap-3 border-t pt-3 text-sm">
      {purchase.returns?.map((entry) => (
        <p key={entry.id} className="border-b pb-1">
          Return · {entry.number} · {money(entry.total)} · {entry.reason} · {dateTime(entry.at)} · {entry.by}
        </p>
      ))}
      {can("purchases.return") && returnable.length > 0 && (
        <ActionForm
          submitLabel="Return to supplier"
          successMessage="Goods returned."
          resetOnSuccess
          onSubmit={async (form) => {
            const items = returnable
              .map((item) => ({ purchase_item_id: item.id, quantity: String(form.get(`return-${item.id}`)).trim() }))
              .filter((item) => item.quantity !== "" && item.quantity !== "0");

            if (!window.confirm("Return these goods to the supplier? This cannot be undone.")) {
              return false;
            }

            idempotencyKey.current ??= crypto.randomUUID();
            await api(`/purchases/${purchase.id}/returns`, {
              method: "POST",
              body: { reason: form.get("reason"), idempotency_key: idempotencyKey.current, items },
            });
            idempotencyKey.current = null;
            onChanged();
          }}
        >
          <p className="font-medium">{t("Return goods (leave empty to keep)")}</p>
          {returnable.map((item) => (
            <label key={item.id} className="flex items-center justify-between gap-2">
              <span>
                {item.product} · {t("up to")} {quantity(subtractQuantity(item.quantity, item.returned_quantity ?? "0"))} {item.unit}
              </span>
              <Input name={`return-${item.id}`} inputMode="decimal" placeholder="Qty" className="w-24" />
            </label>
          ))}
          <Field label="Reason" name="reason" placeholder="Damaged, wrong item…" maxLength={255} required />
        </ActionForm>
      )}
    </section>
  );
}
