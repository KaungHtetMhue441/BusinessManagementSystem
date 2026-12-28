"use client";

import { useAuth } from "@/components/auth-provider";
import { ActionForm } from "@/components/ui/action-form";
import { Field, NewPasswordFields } from "@/components/ui/field";
import { Modal } from "@/components/ui/modal";
import { RoleCheckboxes } from "@/components/users/role-checkboxes";
import { api } from "@/lib/api";
import type { Role } from "@/types/auth";

export function CreateUserDialog({ roles, onCreated, onClose }: { roles: Role[]; onCreated: () => void; onClose: () => void }) {
  const { can } = useAuth();

  return (
    <Modal title="New user" onClose={onClose}>
      <ActionForm
        submitLabel="Create user"
        onSubmit={async (data) => {
          await api("/users", {
            method: "POST",
            body: {
              name: data.get("name"),
              email: data.get("email"),
              password: data.get("password"),
              password_confirmation: data.get("password_confirmation"),
              roles: data.getAll("roles"),
            },
          });
          onCreated();
          onClose();
        }}
      >
        <Field label="Name" name="name" required />
        <Field label="Email" name="email" type="email" autoComplete="off" required />
        <NewPasswordFields />
        {can("users.assign_roles") && <RoleCheckboxes roles={roles} />}
      </ActionForm>
    </Modal>
  );
}
