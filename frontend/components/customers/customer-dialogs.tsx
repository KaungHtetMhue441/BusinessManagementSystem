"use client";

import { useState } from "react";
import { AmountField, CustomerFields } from "@/components/customers/customer-fields";
import { useLanguage } from "@/components/language-provider";
import { ActionForm } from "@/components/ui/action-form";
import { Field } from "@/components/ui/field";
import { Modal } from "@/components/ui/modal";
import { api } from "@/lib/api";
import { money } from "@/lib/format";
import { useResource } from "@/lib/use-resource";
import type { ApiResource } from "@/types/auth";
import type { Customer } from "@/types/customer";

export type CustomerDialog = "edit" | "limit" | "opening" | "payment";

interface Props {
  dialog: CustomerDialog;
  customer: Customer;
  onSaved: () => void;
  onClose: () => void;
}

export function CustomerDialogs({ dialog, ...props }: Props) {
  const Dialog = { edit: EditDialog, limit: LimitDialog, opening: OpeningDialog, payment: PaymentDialog }[dialog];

  return <Dialog {...props} />;
}

type DialogProps = Omit<Props, "dialog">;

function useSave({ customer, onSaved, onClose }: DialogProps) {
  return async (path: string, method: "POST" | "PUT", body: unknown) => {
    await api(`/customers/${customer.id}${path}`, { method, body });
    onSaved();
    onClose();
  };
}

function EditDialog(props: DialogProps) {
  const { t } = useLanguage();
  const save = useSave(props);

  return (
    <Modal title="Edit customer" onClose={props.onClose}>
      <ActionForm
        submitLabel="Save"
        onSubmit={(form) =>
          save("", "PUT", { name: form.get("name"), phone: form.get("phone"), address: form.get("address"), status: form.get("status") })
        }
      >
        <CustomerFields customer={props.customer} />
        <label className="flex flex-col gap-1 text-sm font-medium">
          {t("Status")}
          <select name="status" defaultValue={props.customer.status} className="h-9 rounded-md border bg-background px-2">
            <option value="active">{t("Active")}</option>
            <option value="blocked">{t("Blocked")}</option>
          </select>
        </label>
      </ActionForm>
    </Modal>
  );
}

function LimitDialog(props: DialogProps) {
  const { t } = useLanguage();
  const save = useSave(props);

  return (
    <Modal title="Credit limit" onClose={props.onClose}>
      <ActionForm submitLabel="Save limit" onSubmit={(form) => save("/credit-limit", "PUT", { credit_limit: form.get("credit_limit") })}>
        <AmountField label={t("Credit limit")} name="credit_limit" defaultValue={props.customer.credit_limit} />
      </ActionForm>
    </Modal>
  );
}

function OpeningDialog(props: DialogProps) {
  const { t } = useLanguage();
  const save = useSave(props);

  return (
    <Modal title="Add old debt" onClose={props.onClose}>
      <p className="mb-3 text-sm text-muted-foreground">{t("For money this customer owed before you started using the system.")}</p>
      <ActionForm
        submitLabel={t("Add debt")}
        onSubmit={(form) => save("/opening-balances", "POST", { amount: form.get("amount"), note: form.get("note") })}
      >
        <AmountField label={t("Amount")} name="amount" />
        <Field label={t("Note")} name="note" placeholder="From the old account book" maxLength={255} required />
      </ActionForm>
    </Modal>
  );
}

function PaymentDialog(props: DialogProps) {
  const { t } = useLanguage();
  const save = useSave(props);
  const [idempotencyKey] = useState(() => crypto.randomUUID());
  const { data: methods, error } = useResource<ApiResource<{ id: number; name: string }[]>>("/payment-methods");

  return (
    <Modal title="Receive payment" onClose={props.onClose}>
      <p className="mb-3 text-sm">
        {t("Outstanding")}: <strong>{money(props.customer.debt_balance)}</strong>
      </p>
      {!methods ? (
        <p role="status">{error ? error.message : t("Loading…")}</p>
      ) : (
        <ActionForm
          submitLabel={t("Receive payment")}
          onSubmit={(form) =>
            save("/repayments", "POST", {
              amount: form.get("amount"),
              payment_method_id: Number(form.get("payment_method_id")),
              reference: form.get("reference") || null,
              idempotency_key: idempotencyKey,
            })
          }
        >
          <AmountField label={t("Amount")} name="amount" />
          <label className="flex flex-col gap-1 text-sm font-medium">
            {t("Payment method")}
            <select name="payment_method_id" className="h-9 rounded-md border bg-background px-2">
              {methods.data.map((method) => (
                <option key={method.id} value={method.id}>
                  {method.name}
                </option>
              ))}
            </select>
          </label>
          <Field label={t("Reference (optional)")} name="reference" maxLength={100} />
        </ActionForm>
      )}
    </Modal>
  );
}
