import { Field } from "@/components/ui/field";
import type { Customer } from "@/types/customer";

export function CustomerFields({ customer, t = (text) => text }: { customer?: Customer; t?: (text: string) => string }) {
  return (
    <div className="grid gap-4 sm:grid-cols-2">
      <Field label={t("Name")} name="name" defaultValue={customer?.name} required />
      <Field label={t("Phone")} name="phone" type="tel" defaultValue={customer?.phone} placeholder="012-345 6789" required />
      <Field label={t("Address")} name="address" defaultValue={customer?.address ?? ""} />
    </div>
  );
}

export function AmountField({ label, name, defaultValue }: { label: string; name: string; defaultValue?: string }) {
  return (
    <Field
      label={`${label} (RM)`}
      name={name}
      inputMode="decimal"
      pattern="[0-9]+(\.[0-9]{1,2})?"
      title="A number with up to 2 decimals, without commas"
      defaultValue={defaultValue}
      placeholder="0.00"
      required
    />
  );
}
