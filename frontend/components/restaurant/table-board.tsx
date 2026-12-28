"use client";

import Link from "next/link";
import { useState } from "react";
import { useAuth } from "@/components/auth-provider";
import { Forbidden } from "@/components/forbidden";
import { ActionForm } from "@/components/ui/action-form";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Modal } from "@/components/ui/modal";
import { api } from "@/lib/api";
import { dateTime, money } from "@/lib/format";
import { useResource } from "@/lib/use-resource";
import type { ApiResource } from "@/types/auth";

export interface RestaurantTable {
  id: number;
  label: string;
  seats: number | null;
  is_active: boolean;
  open_order: { id: number; number: string; total: string; created_at: string } | null;
}

export function TableBoard() {
  const { can } = useAuth();
  const allowed = can("restaurant.view");
  const tables = useResource<ApiResource<RestaurantTable[]>>(allowed ? "/restaurant/tables" : null);
  const [editing, setEditing] = useState<RestaurantTable | "new" | null>(null);

  if (!allowed || tables.error?.status === 403) {
    return <Forbidden />;
  }

  return (
    <>
      <div className="mb-4 flex flex-wrap items-center gap-3">
        <h1 className="mr-auto text-xl font-semibold">Restaurant</h1>
        <Button variant="outline" onClick={tables.reload}>
          Refresh
        </Button>
        {can("restaurant.manage_tables") && <Button onClick={() => setEditing("new")}>New table</Button>}
      </div>
      {tables.error && <p role="alert">{tables.error.message}</p>}
      {!tables.data ? (
        !tables.error && <p role="status">Loading tables…</p>
      ) : (
        <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
          {tables.data.data.map((table) => (
            <li key={table.id} className={`rounded-xl border p-3 ${table.open_order ? "border-destructive/50" : ""} ${table.is_active ? "" : "opacity-50"}`}>
              <div className="flex items-center justify-between">
                <span className="font-semibold">{table.label}</span>
                {table.seats && <span className="text-sm text-muted-foreground">{table.seats} seats</span>}
              </div>
              {table.open_order ? (
                <div className="mt-2 text-sm">
                  <Link href={`/dashboard/orders/${table.open_order.id}`} className="font-medium underline">
                    {table.open_order.number}
                  </Link>
                  <p>
                    {money(table.open_order.total)} · {dateTime(table.open_order.created_at)}
                  </p>
                </div>
              ) : (
                <p className="mt-2 text-sm text-muted-foreground">{table.is_active ? "Free" : "Not in use"}</p>
              )}
              <div className="mt-3 flex gap-2">
                {table.is_active && !table.open_order && can("orders.create") && (
                  <Link
                    href={`/dashboard/orders/new?type=dine_in&table=${table.id}`}
                    className="inline-flex h-8 items-center rounded-md bg-primary px-3 text-xs font-medium text-primary-foreground"
                  >
                    Open order
                  </Link>
                )}
                {can("restaurant.manage_tables") && (
                  <Button variant="outline" className="h-8 px-3 text-xs" onClick={() => setEditing(table)}>
                    Edit
                  </Button>
                )}
              </div>
            </li>
          ))}
          {tables.data.data.length === 0 && (
            <li className="col-span-full py-6 text-muted-foreground">No tables yet. Add your tables with “New table”.</li>
          )}
        </ul>
      )}
      {editing && <TableDialog table={editing === "new" ? null : editing} onSaved={tables.reload} onClose={() => setEditing(null)} />}
    </>
  );
}

function TableDialog({ table, onSaved, onClose }: { table: RestaurantTable | null; onSaved: () => void; onClose: () => void }) {
  const [busy, setBusy] = useState(false);

  return (
    <Modal title={table ? `Edit ${table.label}` : "New table"} onClose={onClose}>
      <ActionForm
        submitLabel="Save"
        onSubmit={async (form) => {
          await api(table ? `/restaurant/tables/${table.id}` : "/restaurant/tables", {
            method: table ? "PUT" : "POST",
            body: {
              label: form.get("label"),
              seats: form.get("seats") || null,
              ...(table ? { is_active: form.get("is_active") === "1" } : {}),
            },
          });
          onSaved();
          onClose();
        }}
      >
        <label className="flex flex-col gap-1 text-sm font-medium">
          Label
          <Input name="label" required maxLength={30} defaultValue={table?.label ?? ""} placeholder="T-1" />
        </label>
        <label className="flex flex-col gap-1 text-sm font-medium">
          Seats
          <Input name="seats" type="number" min={1} max={100} defaultValue={table?.seats ?? ""} />
        </label>
        {table && (
          <label className="flex items-center gap-2 text-sm font-medium">
            <input
              type="checkbox"
              checked={table.is_active}
              disabled={busy}
              onChange={async (event) => {
                setBusy(true);
                try {
                  await api(`/restaurant/tables/${table.id}`, {
                    method: "PUT",
                    body: { label: table.label, seats: table.seats, is_active: event.target.checked },
                  });
                  onSaved();
                  onClose();
                } finally {
                  setBusy(false);
                }
              }}
            />
            In use
          </label>
        )}
      </ActionForm>
    </Modal>
  );
}
