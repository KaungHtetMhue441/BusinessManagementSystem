import type { ComponentProps } from "react";
import { useLanguage } from "@/components/language-provider";
import { Input } from "@/components/ui/input";

export function Field({ label, ...props }: ComponentProps<"input"> & { label: string }) {
  const { t } = useLanguage();

  return (
    <label className="flex flex-col gap-1 text-sm font-medium">
      {t(label)}
      <Input {...props} placeholder={props.placeholder ? t(props.placeholder) : undefined} title={props.title ? t(props.title) : undefined} />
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
