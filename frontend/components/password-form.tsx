"use client";

import { ActionForm } from "@/components/ui/action-form";
import { Field, NewPasswordFields } from "@/components/ui/field";
import { api } from "@/lib/api";

export function PasswordForm() {
  return (
    <div className="max-w-sm">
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
  );
}
