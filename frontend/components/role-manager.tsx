"use client";

import { useState } from "react";
import { useAuth } from "@/components/auth-provider";
import { Forbidden } from "@/components/forbidden";
import { ActionForm } from "@/components/ui/action-form";
import { Button } from "@/components/ui/button";
import { Field } from "@/components/ui/field";
import { api, ApiError } from "@/lib/api";
import { useResource } from "@/lib/use-resource";
import { cn } from "@/lib/utils";
import type { ApiResource, Role } from "@/types/auth";

type RoleIndex = ApiResource<Role[]> & { permissions: string[] };

export function RoleManager() {
  const { session, can } = useAuth();
  const allowed = can("roles.view");
  const { data, error, reload } = useResource<RoleIndex>(allowed ? "/roles" : null);
  const [selectedId, setSelectedId] = useState<number | null>(null);
  const [deleteError, setDeleteError] = useState<string | null>(null);

  if (!allowed || error?.status === 403 || session.status !== "authenticated") {
    return <Forbidden />;
  }

  if (!data) {
    return error ? (
      <div role="alert" className="flex items-center gap-3">
        <p>{error.message}</p>
        <Button onClick={reload}>Try again</Button>
      </div>
    ) : (
      <p role="status">Loading roles…</p>
    );
  }

  const role = data.data.find((item) => item.id === selectedId) ?? data.data[0];
  const locked = role && (role.name === "SUPER_ADMIN" || session.user.roles.includes(role.name));
  const editable = !locked && can("roles.update");
  const groups = Map.groupBy(data.permissions, (permission) => permission.split(".")[0]);

  async function remove(target: Role) {
    if (!window.confirm(`Delete the role ${target.name}?`)) {
      return;
    }

    try {
      setDeleteError(null);
      await api(`/roles/${target.id}`, { method: "DELETE" });
      setSelectedId(null);
      reload();
    } catch (caught) {
      setDeleteError(caught instanceof ApiError ? (caught.errors.role?.[0] ?? caught.message) : "Could not delete the role.");
    }
  }

  return (
    <>
      <h1 className="mb-4 text-xl font-semibold">Roles</h1>
      <div className="flex flex-col gap-6 lg:flex-row">
        <div className="flex flex-col gap-4 lg:w-64">
          <ul className="flex flex-col gap-1">
            {data.data.map((item) => (
              <li key={item.id}>
                <button
                  type="button"
                  aria-pressed={item.id === role?.id}
                  onClick={() => {
                    setSelectedId(item.id);
                    setDeleteError(null);
                  }}
                  className={cn(
                    "flex w-full justify-between gap-2 rounded-md border px-3 py-2 text-left text-sm hover:bg-muted",
                    item.id === role?.id && "border-primary bg-muted font-medium",
                  )}
                >
                  <span>{item.name}</span>
                  <span className="text-muted-foreground">{item.users_count} users</span>
                </button>
              </li>
            ))}
          </ul>
          {can("roles.create") && (
            <ActionForm
              submitLabel="Add role"
              resetOnSuccess
              onSubmit={async (form) => {
                const created = await api<ApiResource<Role>>("/roles", {
                  method: "POST",
                  body: { name: String(form.get("name")).toUpperCase(), permissions: [] },
                });
                setSelectedId(created.data.id);
                reload();
              }}
            >
              <Field label="New role name" name="name" placeholder="WAITER" required />
            </ActionForm>
          )}
        </div>
        {role && (
          <section className="min-w-0 flex-1">
            <h2 className="mb-1 font-semibold">{role.name}</h2>
            {locked && (
              <p className="mb-3 text-sm text-muted-foreground">
                {role.name === "SUPER_ADMIN" ? "Super Admin always has every permission." : "You cannot change a role that you have."}
              </p>
            )}
            <ActionForm
              key={`${role.id}:${role.permissions.join()}`}
              submitLabel="Save permissions"
              onSubmit={async (form) => {
                await api(`/roles/${role.id}`, { method: "PUT", body: { permissions: form.getAll("permissions") } });
                reload();
              }}
            >
              <fieldset disabled={!editable} className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                {[...groups].map(([group, permissions]) => (
                  <div key={group} className="rounded-lg border p-3">
                    <p className="mb-2 text-sm font-semibold capitalize">{group}</p>
                    {permissions.map((permission) => (
                      <label key={permission} className="flex items-center gap-2 py-0.5 text-sm">
                        <input type="checkbox" name="permissions" value={permission} defaultChecked={role.permissions.includes(permission)} />
                        {permission.split(".")[1].replaceAll("_", " ")}
                      </label>
                    ))}
                  </div>
                ))}
              </fieldset>
            </ActionForm>
            {!role.is_system && !locked && can("roles.delete") && (
              <Button variant="destructive" className="mt-4" onClick={() => void remove(role)}>
                Delete role
              </Button>
            )}
            {deleteError && (
              <p role="alert" className="mt-2 text-sm text-destructive">
                {deleteError}
              </p>
            )}
          </section>
        )}
      </div>
    </>
  );
}
