"use client";

import { useState } from "react";
import { ActionForm } from "@/components/ui/action-form";
import { useLanguage } from "@/components/language-provider";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Modal } from "@/components/ui/modal";
import { api, ApiError } from "@/lib/api";
import { fromCents, money, toCents } from "@/lib/format";
import { useResource } from "@/lib/use-resource";
import type { ApiResource } from "@/types/auth";
import type { Order, PaymentMethod } from "@/types/order";

interface Props {
  order: Order;
  onChanged: () => void;
  onClose: () => void;
}

export function CheckoutDialog({ order, onChanged, onClose }: Props) {
  const { t } = useLanguage();
  const methods = useResource<ApiResource<PaymentMethod[]>>("/payment-methods");
  const [rows, setRows] = useState([{ key: 0, method: "", amount: order.total }]);
  const [received, setReceived] = useState("");
  const [needsApproval, setNeedsApproval] = useState(false);
  const paid = rows.reduce((sum, row) => sum + toCents(row.amount), 0n);
  const due = toCents(order.total) - paid;
  const cashPaid = rows.reduce((sum, row) => {
    const method = methods.data?.data.find((item) => String(item.id) === row.method);
    return method?.name.toLowerCase().includes("cash") ? sum + toCents(row.amount) : sum;
  }, 0n);
  const change = toCents(received) - cashPaid;

  function setRow(key: number, values: { method?: string; amount?: string }) {
    setRows(rows.map((row) => (row.key === key ? { ...row, ...values } : row)));
  }

  async function complete() {
    if (paid === 0n && !order.customer) {
      throw new ApiError(422, t("Add a payment amount, or pick a customer on the order first."));
    }

    const payments = rows.filter((row) => toCents(row.amount) > 0n);

    if (payments.some((row) => !row.method)) {
      throw new ApiError(422, t("Choose a payment method for every amount."));
    }

    try {
      await api(`/orders/${order.id}/complete`, {
        method: "POST",
        body: {
          credit_amount: fromCents(due),
          payments: payments.map((row) => ({ payment_method_id: Number(row.method), amount: row.amount })),
        },
      });
    } catch (error) {
      setNeedsApproval(error instanceof ApiError && "approval" in error.errors);
      throw error;
    }

    onChanged();
    onClose();
  }

  return (
    <Modal title={`Take payment · ${order.number}`} onClose={onClose}>
      <p className="mb-3 flex justify-between text-lg font-semibold">
        <span>{t("Total")}</span>
        <span>{money(order.total)}</span>
      </p>
      {order.approval && ["pending", "approved", "rejected"].includes(order.approval.status) && (
        <p role="status" className="mb-3 text-sm">
          {t("Credit approval for")} {money(order.approval.amount)}: <strong>{t(order.approval.status)}</strong>
        </p>
      )}
      {!methods.data ? (
        <p role="status">{methods.error ? methods.error.message : t("Loading…")}</p>
      ) : (
        <ActionForm submitLabel="Complete sale" disabled={due < 0n} onSubmit={complete}>
          {rows.map((row) => (
            <div key={row.key} className="flex gap-2">
              <select
                aria-label={t("Payment method")}
                value={row.method}
                onChange={(event) => setRow(row.key, { method: event.target.value })}
                className="h-9 rounded-md border bg-background px-2 text-sm"
              >
                <option value="">{t("Choose a method")}</option>
                {methods.data!.data.map((method) => (
                  <option key={method.id} value={method.id}>
                    {method.name}
                  </option>
                ))}
              </select>
              <Input aria-label={t("Amount paid")} inputMode="decimal" value={row.amount} onChange={(event) => setRow(row.key, { amount: event.target.value })} />
              {rows.length > 1 && (
                <Button type="button" variant="outline" onClick={() => setRows(rows.filter((other) => other.key !== row.key))}>
                  {t("Remove")}
                </Button>
              )}
            </div>
          ))}
          <Button type="button" variant="outline" className="self-start" onClick={() => setRows([...rows, { key: rows.at(-1)!.key + 1, method: "", amount: "" }])}>
            {t("Split payment")}
          </Button>
          <label className="flex flex-col gap-1 text-sm font-medium">
            {t("Cash received (to work out change)")}
            <Input inputMode="decimal" value={received} onChange={(event) => setReceived(event.target.value)} />
          </label>
          {received && change >= 0n && <p className="text-sm">{t("Change")}: <strong>{money(fromCents(change))}</strong></p>}
          {due > 0n && (
            <p className="text-sm">
              {t("On credit")}: <strong>{money(fromCents(due))}</strong>
              {order.customer ? ` ${t("to")} ${order.customer}` : ` (${t("choose a customer on the order first")})`}
            </p>
          )}
          {due < 0n && <p className="text-sm text-destructive">{t("The payments are more than the total.")}</p>}
        </ActionForm>
      )}
      {needsApproval && due > 0n && (
        <div className="mt-3 border-t pt-3">
          <ActionForm
            submitLabel={`Request approval for ${money(fromCents(due))}`}
            successMessage="Request sent. An Admin can approve it on the Orders page."
            onSubmit={async () => {
              await api(`/orders/${order.id}/credit-approvals`, { method: "POST", body: { amount: fromCents(due) } });
              onChanged();
            }}
          >
            {null}
          </ActionForm>
        </div>
      )}
    </Modal>
  );
}
