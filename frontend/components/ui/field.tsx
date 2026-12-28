import type { ComponentProps } from "react";
import { Input } from "@/components/ui/input";

export function Field({ label, ...props }: ComponentProps<"input"> & { label: string }) {
  return (
    <label className="flex flex-col gap-1 text-sm font-medium">
      {label}
      <Input {...props} />
    </label>
  );
}

export function NewPasswordFields() {
  return (
    <>
      <Field label="New password (at least 12 characters)" name="password" type="password" autoComplete="new-password" minLength={12} required />
      <Field label="Confirm new password" name="password_confirmation" type="password" autoComplete="new-password" minLength={12} required />
    </>
  );
}
