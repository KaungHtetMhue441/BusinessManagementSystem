"use client";

import Link from "next/link";
import { useState } from "react";
import { useAuth } from "@/components/auth-provider";
import { Forbidden } from "@/components/forbidden";
import { ActionForm } from "@/components/ui/action-form";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Modal } from "@/components/ui/modal";
import { SelectField } from "@/components/ui/select-field";
import { api, ApiError } from "@/lib/api";
import { dateTime, money } from "@/lib/format";
import { useResource } from "@/lib/use-resource";
import type { ApiResource } from "@/types/auth";
import type { Companion, KtvRoom, KtvSession } from "@/types/ktv";

export function RoomBoard() {
  const { can } = useAuth();
  const allowed = can("ktv.view");
  const rooms = useResource<ApiResource<KtvRoom[]>>(allowed ? "/ktv/rooms" : null);
  const companions = useResource<ApiResource<Companion[]>>(allowed ? "/ktv/companions" : null);
  const [editing, setEditing] = useState<{ kind: "room" | "companion"; item: KtvRoom | Companion | null } | null>(null);
  const [session, setSession] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);

  if (!allowed || rooms.error?.status === 403) {
    return <Forbidden />;
  }

  async function act(path: string, body?: unknown) {
    try {
      setError(null);
      await api(path, { method: "POST", body });
      rooms.reload();
    } catch (caught) {
      setError(caught instanceof ApiError ? (Object.values(caught.errors)[0]?.[0] ?? caught.message) : "Something went wrong.");
    }
  }

  const operate = can("ktv.operate");

  return (
    <>
      <div className="mb-4 flex flex-wrap items-center gap-3">
        <h1 className="mr-auto text-xl font-semibold">KTV rooms</h1>
        <Button variant="outline" onClick={() => [rooms, companions].forEach((r) => r.reload())}>
          Refresh
        </Button>
        {can("ktv.manage_rooms") && <Button onClick={() => setEditing({ kind: "room", item: null })}>New room</Button>}
        {can("ktv.manage_companions") && <Button onClick={() => setEditing({ kind: "companion", item: null })}>New companion</Button>}
      </div>
      {error && (
        <p role="alert" className="mb-3 text-sm text-destructive">
          {error}
        </p>
      )}
      {rooms.error && <p role="alert">{rooms.error.message}</p>}
      {!rooms.data ? (
        !rooms.error && <p role="status">Loading rooms…</p>
      ) : (
        <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
          {rooms.data.data.map((room) => (
            <li key={room.id} className={`rounded-xl border p-3 ${room.open_session ? "border-destructive/50" : ""} ${room.status === "available" || room.open_session ? "" : "opacity-60"}`}>
              <div className="flex items-center justify-between">
                <span className="font-semibold">{room.name}</span>
                <span className="text-sm text-muted-foreground">{money(room.hourly_rate)}/h</span>
              </div>
              {room.open_session ? (
                <p className="mt-2 text-sm">
                  <Link href={`/dashboard/orders/${room.open_session.order_id}`} className="font-medium underline">
                    {room.open_session.order_number}
                  </Link>{" "}
                  · since {dateTime(room.open_session.started_at)}
                </p>
              ) : (
                <p className="mt-2 text-sm capitalize text-muted-foreground">{room.status}</p>
              )}
              <div className="mt-3 flex flex-wrap gap-2">
                {room.status === "available" && !room.open_session && operate && (
                  <Button
                    className="h-8 px-3 text-xs"
                    onClick={() => void act("/ktv/sessions", { ktv_room_id: room.id })}
                  >
                    Open session
                  </Button>
                )}
                {room.open_session && operate && (
                  <Button variant="outline" className="h-8 px-3 text-xs" onClick={() => setSession(room.open_session!.ktv_session_id)}>
                    Session
                  </Button>
                )}
                {can("ktv.manage_rooms") && (
                  <Button variant="outline" className="h-8 px-3 text-xs" onClick={() => setEditing({ kind: "room", item: room })}>
                    Edit
                  </Button>
                )}
              </div>
            </li>
          ))}
          {rooms.data.data.length === 0 && <li className="col-span-full py-6 text-muted-foreground">No rooms yet. Add them with “New room”.</li>}
        </ul>
      )}
      {companions.data && can("ktv.manage_companions") && (
        <section className="mt-6">
          <h2 className="mb-2 font-semibold">Companions</h2>
          <ul className="flex flex-wrap gap-2">
            {companions.data.data.map((companion) => (
              <li key={companion.id} className={`flex items-center gap-2 rounded-md border px-3 py-1.5 text-sm ${companion.status === "active" ? "" : "opacity-50"}`}>
                {companion.name} · {money(companion.hourly_rate)}/h
                <button type="button" className="underline" onClick={() => setEditing({ kind: "companion", item: companion })}>
                  Edit
                </button>
              </li>
            ))}
            {companions.data.data.length === 0 && <li className="text-sm text-muted-foreground">No companions yet.</li>}
          </ul>
        </section>
      )}
      {editing && <SetupDialog kind={editing.kind} item={editing.item} onSaved={() => (editing.kind === "room" ? rooms : companions).reload()} onClose={() => setEditing(null)} />}
      {session && <SessionDialog id={session} rooms={rooms.data?.data ?? []} companions={companions.data?.data ?? []} onChanged={rooms.reload} onClose={() => setSession(null)} />}
    </>
  );
}

function SessionDialog({ id, rooms, companions, onChanged, onClose }: { id: number; rooms: KtvRoom[]; companions: Companion[]; onChanged: () => void; onClose: () => void }) {
  const { can } = useAuth();
  const { data, error, reload } = useResource<ApiResource<KtvSession>>(`/ktv/sessions/${id}`);
  const session = data?.data;

  async function act(path: string, body?: unknown, then?: () => void) {
    await api(path, { method: "POST", body });
    reload();
    onChanged();
    then?.();
  }

  return (
    <Modal title={session ? `Session · ${session.order_number}` : "Session"} onClose={onClose}>
      {error && <p role="alert">{error.message}</p>}
      {!session ? (
        !error && <p role="status">Loading…</p>
      ) : (
        <>
          <ul className="text-sm">
            {session.rooms.map((room) => (
              <li key={room.id} className="border-b py-1.5">
                {room.room} · {money(room.hourly_rate)}/h · {dateTime(room.started_at)}
                {room.billed_minutes ? ` → billed ${room.billed_minutes} min` : " · running"}
              </li>
            ))}
            {session.companions.map((entry) => (
              <li key={entry.id} className="flex items-center justify-between border-b py-1.5">
                <span className={entry.voided_at ? "line-through" : ""}>
                  {entry.companion} · {entry.hours}h · {money(entry.amount)}
                </span>
                {!entry.voided_at && (
                  <button type="button" className="text-xs underline" onClick={() => void act(`/ktv/companion-entries/${entry.id}/void`)}>
                    Void
                  </button>
                )}
              </li>
            ))}
          </ul>
          {session.status === "open" && (
            <div className="mt-4 flex flex-col gap-3">
              {companions.some((c) => c.status === "active") && (
                <ActionForm submitLabel="Add companion" resetOnSuccess onSubmit={(form) => act(`/ktv/sessions/${id}/companions`, { companion_id: Number(form.get("companion_id")), hours: form.get("hours") })}>
                  <div className="flex gap-2">
                    <SelectField label="Companion" name="companion_id">
                      {companions.filter((c) => c.status === "active").map((companion) => (
                        <option key={companion.id} value={companion.id}>
                          {companion.name} · {money(companion.hourly_rate)}/h
                        </option>
                      ))}
                    </SelectField>
                    <label className="flex w-24 flex-col gap-1 text-sm font-medium">
                      Hours
                      <Input name="hours" inputMode="decimal" required defaultValue="1" />
                    </label>
                  </div>
                </ActionForm>
              )}
              <div className="flex flex-wrap gap-2">
                {rooms.filter((room) => room.status === "available").length > 0 && (
                  <ActionForm submitLabel="Switch room" onSubmit={(form) => act(`/ktv/sessions/${id}/switch-room`, { ktv_room_id: Number(form.get("ktv_room_id")) })}>
                    <SelectField label="Move to" name="ktv_room_id">
                      {rooms
                        .filter((room) => room.status === "available")
                        .map((room) => (
                          <option key={room.id} value={room.id}>
                            {room.name} · {money(room.hourly_rate)}/h
                          </option>
                        ))}
                    </SelectField>
                  </ActionForm>
                )}
                <Link href={`/dashboard/orders/${session.order_id}`} className="inline-flex h-9 items-center rounded-md border px-4 text-sm font-medium">
                  Order / add items
                </Link>
                {can("ktv.operate") && (
                  <Button
                    onClick={() => {
                      if (window.confirm("Close the session? The room time is added to the bill.")) {
                        void act(`/ktv/sessions/${id}/close`, {}, () => onClose());
                      }
                    }}
                  >
                    Close & bill
                  </Button>
                )}
              </div>
            </div>
          )}
          {session.status !== "open" && (
            <p className="mt-3 text-sm">
              {session.status} · <Link href={`/dashboard/orders/${session.order_id}`} className="underline">View order</Link>
            </p>
          )}
        </>
      )}
    </Modal>
  );
}

function SetupDialog({ kind, item, onSaved, onClose }: { kind: "room" | "companion"; item: KtvRoom | Companion | null; onSaved: () => void; onClose: () => void }) {
  const isRoom = kind === "room";
  const room = item as KtvRoom | null;
  const companion = item as Companion | null;

  return (
    <Modal title={item ? `Edit ${item.name}` : isRoom ? "New room" : "New companion"} onClose={onClose}>
      <ActionForm
        submitLabel="Save"
        onSubmit={async (form) => {
          const body = isRoom
            ? { name: form.get("name"), hourly_rate: form.get("hourly_rate"), ...(form.has("status") ? { status: form.get("status") } : {}) }
            : { name: form.get("name"), phone: form.get("phone") || null, hourly_rate: form.get("hourly_rate"), status: form.get("status") };
          await api(item ? `/ktv/${isRoom ? "rooms" : "companions"}/${item.id}` : `/ktv/${isRoom ? "rooms" : "companions"}`, { method: item ? "PUT" : "POST", body });
          onSaved();
          onClose();
        }}
      >
        <label className="flex flex-col gap-1 text-sm font-medium">
          Name
          <Input name="name" required maxLength={isRoom ? 50 : 255} defaultValue={item?.name ?? ""} />
        </label>
        {!isRoom && (
          <label className="flex flex-col gap-1 text-sm font-medium">
            Phone
            <Input name="phone" maxLength={30} defaultValue={companion?.phone ?? ""} />
          </label>
        )}
        <label className="flex flex-col gap-1 text-sm font-medium">
          Hourly rate (RM)
          <Input name="hourly_rate" inputMode="decimal" required defaultValue={item?.hourly_rate ?? ""} />
        </label>
        {isRoom && room && !room.open_session && (
          <SelectField label="Status" name="status" defaultValue={room?.status}>
            <option value="available">Available</option>
            <option value="cleaning">Cleaning</option>
            <option value="maintenance">Maintenance</option>
          </SelectField>
        )}
        {!isRoom && item && (
          <SelectField label="Status" name="status" defaultValue={companion?.status}>
            <option value="active">Active</option>
            <option value="inactive">Inactive</option>
          </SelectField>
        )}
      </ActionForm>
    </Modal>
  );
}
