"use client";

import Link from "next/link";
import { useState, type FormEvent } from "react";
import { useAuth } from "@/components/auth-provider";
import { Forbidden } from "@/components/forbidden";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { CreateUserDialog } from "@/components/users/create-user-dialog";
import { ManageUserDialog } from "@/components/users/manage-user-dialog";
import { useResource } from "@/lib/use-resource";
import type { ApiResource, Paginated, Role, User } from "@/types/auth";

export function UserList() {
  const { session, can } = useAuth();
  const allowed = can("users.view");
  const [filter, setFilter] = useState({ search: "", page: 1 });
  const [creating, setCreating] = useState(false);
  const [selectedId, setSelectedId] = useState<number | null>(null);
  const query = new URLSearchParams({ page: String(filter.page), search: filter.search });
  const { data: users, error, reload } = useResource<Paginated<User>>(allowed ? `/users?${query}` : null);
  const { data: roles } = useResource<ApiResource<Role[]>>(allowed && can("roles.view") ? "/roles" : null);

  if (!allowed || error?.status === 403 || session.status !== "authenticated") {
    return <Forbidden />;
  }

  const me = session.user;
  const manageable = (user: User) =>
    (can("users.update") || can("users.assign_roles")) && (!user.roles.includes("SUPER_ADMIN") || me.roles.includes("SUPER_ADMIN"));
  const selected = users?.data.find((user) => user.id === selectedId);

  function handleSearch(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setFilter({ search: String(new FormData(event.currentTarget).get("search")), page: 1 });
  }

  return (
    <>
      <div className="mb-4 flex flex-wrap items-center gap-3">
        <h1 className="text-xl font-semibold">Users</h1>
        <form role="search" onSubmit={handleSearch} className="ml-auto flex gap-2">
          <Input name="search" type="search" placeholder="Name or email" aria-label="Search users" className="w-48" />
          <Button type="submit" variant="outline">
            Search
          </Button>
        </form>
        {can("users.create") && <Button onClick={() => setCreating(true)}>New user</Button>}
      </div>
      {error && (
        <div role="alert" className="mb-3 flex items-center gap-3">
          <p>{error.message}</p>
          <Button onClick={reload}>Try again</Button>
        </div>
      )}
      {!users ? (
        !error && <p role="status">Loading users…</p>
      ) : (
        <>
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm whitespace-nowrap">
              <thead>
                <tr className="border-b">
                  <th className="py-2 pr-4">Name</th>
                  <th className="pr-4">Email</th>
                  <th className="pr-4">Roles</th>
                  <th className="pr-4">Status</th>
                  <th>
                    <span className="sr-only">Actions</span>
                  </th>
                </tr>
              </thead>
              <tbody>
                {users.data.map((user) => (
                  <tr key={user.id} className="border-b">
                    <td className="py-2 pr-4">{user.name}</td>
                    <td className="pr-4">{user.email}</td>
                    <td className="pr-4">{user.roles.join(", ") || "—"}</td>
                    <td className="pr-4 capitalize">{user.status}</td>
                    <td className="text-right">
                      {user.id === me.id ? (
                        <Link href="/dashboard/account" className="underline">
                          My account
                        </Link>
                      ) : (
                        manageable(user) && (
                          <Button variant="outline" onClick={() => setSelectedId(user.id)}>
                            Manage
                          </Button>
                        )
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {users.data.length === 0 && <p className="py-4 text-muted-foreground">No users found.</p>}
          <div className="mt-4 flex items-center gap-3 text-sm">
            <Button variant="outline" disabled={filter.page <= 1} onClick={() => setFilter({ ...filter, page: filter.page - 1 })}>
              Previous
            </Button>
            <span>
              Page {users.meta.current_page} of {users.meta.last_page} · {users.meta.total} users
            </span>
            <Button
              variant="outline"
              disabled={filter.page >= users.meta.last_page}
              onClick={() => setFilter({ ...filter, page: filter.page + 1 })}
            >
              Next
            </Button>
          </div>
        </>
      )}
      {creating && <CreateUserDialog roles={roles?.data ?? []} onCreated={reload} onClose={() => setCreating(false)} />}
      {selected && <ManageUserDialog user={selected} roles={roles?.data ?? []} onChanged={reload} onClose={() => setSelectedId(null)} />}
    </>
  );
}
