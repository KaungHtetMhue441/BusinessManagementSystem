"use client";

import { useRef } from "react";
import { useAuth } from "@/components/auth-provider";
import { AmountField } from "@/components/customers/customer-fields";
import { ActionForm } from "@/components/ui/action-form";
import { SelectField } from "@/components/ui/select-field";
import { api } from "@/lib/api";
import { fromCents, money, toCents } from "@/lib/format";
import { useResource } from "@/lib/use-resource";
import type { ApiResource } from "@/types/auth";
import type { Purchase } from "@/types/inventory";
import type { PaymentMethod } from "@/types/order";

export function SupplierPayments({ purchase, onChanged }: { purchase: Purchase; onChanged: () => void }) {
  const { can } = useAuth();
  const owed = toCents(purchase.total) - toCents(purchase.returned_total) - toCents(purchase.paid_amount);
  const canPay = can("payments.create") && owed > 0n;
  const methods = useResource<ApiResource<PaymentMethod[]>>(canPay ? "/payment-methods" : null);
  const idempotencyKey = useRef<string | null>(null);

  return (
    <section className="mt-5 flex flex-col gap-3 border-t pt-3 text-sm">
      <p>
        {toCents(purchase.returned_total) > 0n && `Returned ${money(purchase.returned_total)} · `}Paid {money(purchase.paid_amount)} · Still owed <strong>{money(fromCents(owed))}</strong>
      </p>
      {purchase.payments?.map((payment) => (
        <div key={payment.id} className="flex items-center justify-between gap-2 border-b pb-1">
          <span>
            {payment.direction === "in" ? "Reversal" : "Payment"} · {payment.number} · {payment.method} · {money(payment.amount)}
          </span>
          {payment.reversible && can("payments.reverse") && (
            <ActionForm
              submitLabel="Reverse"
              onSubmit={async () => {
                if (!window.confirm(`Reverse ${payment.number}?`)) {
                  return false;
                }

                await api(`/payments/${payment.id}/reverse`, { method: "POST" });
                onChanged();
              }}
            >
              {null}
            </ActionForm>
          )}
        </div>
      ))}
      {canPay && methods.data && (
        <ActionForm
          submitLabel="Pay supplier"
          resetOnSuccess
          onSubmit={async (form) => {
            idempotencyKey.current ??= crypto.randomUUID();
            await api(`/purchases/${purchase.id}/payments`, {
              method: "POST",
              body: {
                amount: form.get("amount"),
                payment_method_id: Number(form.get("payment_method_id")),
                reference: form.get("reference") || null,
                idempotency_key: idempotencyKey.current,
              },
            });
            idempotencyKey.current = null;
            onChanged();
          }}
        >
          <AmountField label="Amount" name="amount" />
          <SelectField label="Payment method" name="payment_method_id">
            {methods.data.data.map((method) => (
              <option key={method.id} value={method.id}>
                {method.name}
              </option>
            ))}
          </SelectField>
        </ActionForm>
      )}
    </section>
  );
}
