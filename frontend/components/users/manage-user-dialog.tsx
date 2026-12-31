"use client";

import { useAuth } from "@/components/auth-provider";
import { useLanguage } from "@/components/language-provider";
import { ActionForm } from "@/components/ui/action-form";
import { Field, NewPasswordFields } from "@/components/ui/field";
import { Modal } from "@/components/ui/modal";
import { RoleCheckboxes } from "@/components/users/role-checkboxes";
import { api } from "@/lib/api";
import type { Role, User } from "@/types/auth";

interface Props {
  user: User;
  roles: Role[];
  onChanged: () => void;
  onClose: () => void;
}

export function ManageUserDialog({ user, roles, onChanged, onClose }: Props) {
  const { can } = useAuth();
  const { t } = useLanguage();

  async function save(path: string, method: "PUT" | "PATCH", body: unknown) {
    await api(`/users/${user.id}${path}`, { method, body });
    onChanged();
  }

  return (
    <Modal title={user.name} onClose={onClose}>
      <div className="flex flex-col gap-6">
        {can("users.update") && (
          <ActionForm
            submitLabel="Save details"
            successMessage="Details saved."
            onSubmit={(data) => save("", "PUT", { name: data.get("name"), email: data.get("email") })}
          >
            <Field label="Name" name="name" defaultValue={user.name} required />
            <Field label="Email" name="email" type="email" defaultValue={user.email} required />
          </ActionForm>
        )}
        {can("users.assign_roles") && roles.length > 0 && (
          <ActionForm
            submitLabel="Save roles"
            successMessage="Roles saved."
            onSubmit={(data) => save("/roles", "PUT", { roles: data.getAll("roles") })}
          >
            <RoleCheckboxes roles={roles} selected={user.roles} />
          </ActionForm>
        )}
        {can("users.update") && (
          <>
            <ActionForm
              submitLabel="Save status"
              successMessage="Status saved."
              onSubmit={(data) => save("/status", "PATCH", { status: data.get("status") })}
            >
              <label className="flex flex-col gap-1 text-sm font-medium">
                  {t("Status")}
                <select name="status" defaultValue={user.status} className="h-9 rounded-md border bg-background px-2">
                  <option value="active">{t("Active")}</option>
                  <option value="inactive">{t("Inactive")}</option>
                  <option value="suspended">{t("Suspended")}</option>
                </select>
              </label>
            </ActionForm>
            <ActionForm
              submitLabel="Reset password"
              successMessage="Password reset. The user has been signed out."
              resetOnSuccess
              onSubmit={(data) =>
                save("/password", "PUT", { password: data.get("password"), password_confirmation: data.get("password_confirmation") })
              }
            >
              <NewPasswordFields />
            </ActionForm>
          </>
        )}
      </div>
    </Modal>
  );
}
