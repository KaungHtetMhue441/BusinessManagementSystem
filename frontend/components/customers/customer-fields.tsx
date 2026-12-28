import { Field } from "@/components/ui/field";
import type { Customer } from "@/types/customer";

export function CustomerFields({ customer }: { customer?: Customer }) {
  return (
    <>
      <Field label="Name" name="name" defaultValue={customer?.name} required />
      <Field label="Phone" name="phone" type="tel" defaultValue={customer?.phone} placeholder="012-345 6789" required />
      <Field label="Address" name="address" defaultValue={customer?.address ?? ""} />
    </>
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
