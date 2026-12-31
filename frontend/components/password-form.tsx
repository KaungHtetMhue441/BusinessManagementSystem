"use client";

import { ActionForm } from "@/components/ui/action-form";
import { Field, NewPasswordFields } from "@/components/ui/field";
import { useLanguage } from "@/components/language-provider";
import { api } from "@/lib/api";

export function PasswordForm() {
  const { t } = useLanguage();

  return (
    <div className="max-w-sm">
      <h1 className="mb-4 text-2xl font-semibold tracking-tight">{t("My account")}</h1>
      <div className="rounded-2xl border bg-card p-4 shadow-sm sm:p-5">
      <ActionForm
        submitLabel="Change password"
        successMessage="Password changed. Other devices have been signed out."
        resetOnSuccess
        onSubmit={(data) =>
          api("/auth/password", {
            method: "PUT",
            body: {
              current_password: data.get("current_password"),
              password: data.get("password"),
              password_confirmation: data.get("password_confirmation"),
            },
          })
        }
      >
        <Field label="Current password" name="current_password" type="password" autoComplete="current-password" required />
        <NewPasswordFields />
      </ActionForm>
      </div>
    </div>
  );
}
