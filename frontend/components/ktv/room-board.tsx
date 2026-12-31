"use client";

import Link from "next/link";
import { ArrowRight, CalendarDays, Clock3, DoorOpen, Headphones, Plus, RefreshCw, UsersRound, Wrench } from "lucide-react";
import { useState } from "react";
import { useAuth } from "@/components/auth-provider";
import { useLanguage } from "@/components/language-provider";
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

interface KtvSessionHistoryEntry {
  id: number;
  order_id: number;
  order_number: string;
  status: "open" | "closed" | "cancelled";
  started_at: string;
  ended_at: string | null;
  order_total: string;
  rooms: string[];
  companion_count: number;
}

export function RoomBoard() {
  const { can } = useAuth();
  const { t } = useLanguage();
  const allowed = can("ktv.view");
  const rooms = useResource<ApiResource<KtvRoom[]>>(allowed ? "/ktv/rooms" : null);
  const companions = useResource<ApiResource<Companion[]>>(allowed ? "/ktv/companions" : null);
  const [historyDate, setHistoryDate] = useState("");
  const history = useResource<ApiResource<KtvSessionHistoryEntry[]>>(allowed ? (historyDate ? `/ktv/sessions?date=${historyDate}` : "/ktv/sessions") : null);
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
      history.reload();
    } catch (caught) {
      setError(caught instanceof ApiError ? (Object.values(caught.errors)[0]?.[0] ?? caught.message) : "Something went wrong.");
    }
  }

  const operate = can("ktv.operate");
  const roomRows = rooms.data?.data ?? [];
  const availableCount = roomRows.filter((room) => room.status === "available" && !room.open_session).length;
  const activeCount = roomRows.filter((room) => Boolean(room.open_session)).length;
  const serviceCount = roomRows.filter((room) => room.status === "cleaning" || room.status === "maintenance").length;
  const activeCompanions = companions.data?.data.filter((companion) => companion.status === "active").length ?? 0;

  function reloadBoard() {
    rooms.reload();
    companions.reload();
    history.reload();
  }

  return (
    <div className="mx-auto max-w-7xl space-y-6">
      <section className="relative overflow-hidden rounded-3xl border bg-gradient-to-br from-violet-500/10 via-card to-card p-5 shadow-sm sm:p-7">
        <div className="pointer-events-none absolute -right-10 -top-14 size-56 rounded-full bg-violet-500/10 blur-3xl" />
        <div className="relative flex flex-col gap-5 lg:flex-row lg:items-end lg:justify-between">
          <div className="max-w-2xl">
            <div className="mb-3 inline-flex items-center gap-2 rounded-full border bg-background/70 px-3 py-1 text-xs font-semibold uppercase tracking-wide text-violet-700 dark:text-violet-300"><Headphones className="size-3.5" aria-hidden /> {t("Entertainment operations")}</div>
            <h1 className="text-3xl font-semibold tracking-tight sm:text-4xl">{t("KTV rooms")}</h1>
            <p className="mt-2 text-sm text-muted-foreground sm:text-base">{t("See room availability, follow each session, and send the final bill from one place.")}</p>
          </div>
          <div className="flex w-full flex-wrap items-center justify-end gap-2 lg:w-auto">
            {can("ktv.manage_rooms") && <Button className="h-9 shrink-0 whitespace-nowrap rounded-lg px-3 text-sm" onClick={() => setEditing({ kind: "room", item: null })}><Plus className="mr-1.5 size-4" aria-hidden />{t("New room")}</Button>}
            {can("ktv.manage_companions") && <Button variant="outline" className="h-9 shrink-0 whitespace-nowrap rounded-lg bg-background/70 px-3 text-sm" onClick={() => setEditing({ kind: "companion", item: null })}><UsersRound className="mr-1.5 size-4" aria-hidden />{t("New companion")}</Button>}
            <Button variant="outline" className="size-9 shrink-0 rounded-lg bg-background/70 p-0" aria-label={t("Refresh")} title={t("Refresh")} onClick={reloadBoard}>
              <RefreshCw className="size-4" aria-hidden />
            </Button>
          </div>
        </div>
      </section>
      {error && (
        <p role="alert" className="rounded-xl border border-destructive/30 bg-destructive/5 px-4 py-3 text-sm text-destructive">
          {error}
        </p>
      )}
      {rooms.error && <p role="alert" className="rounded-xl border border-destructive/30 bg-destructive/5 px-4 py-3 text-sm text-destructive">{rooms.error.message}</p>}
      {rooms.data && (
        <section aria-label={t("KTV overview")} className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
          <OverviewCard label="Available rooms" value={availableCount} note="Ready for a new session" icon={DoorOpen} tone="emerald" t={t} />
          <OverviewCard label="Active sessions" value={activeCount} note="Currently in use" icon={Clock3} tone="violet" t={t} />
          <OverviewCard label="Needs attention" value={serviceCount} note="Cleaning or maintenance" icon={Wrench} tone="amber" t={t} />
          <OverviewCard label="Active companions" value={activeCompanions} note="Available to add to a session" icon={UsersRound} tone="sky" t={t} />
        </section>
      )}
      <section className="rounded-2xl border bg-card p-4 shadow-sm sm:p-5">
        <div className="mb-3 flex items-center gap-2"><span className="grid size-8 place-items-center rounded-lg bg-primary/10 text-primary"><ArrowRight className="size-4" aria-hidden /></span><h2 className="font-semibold tracking-tight">{t("Session flow")}</h2></div>
        <ol className="grid gap-2 sm:grid-cols-2 xl:grid-cols-4">
          {["Choose an available room", "Add companions if needed", "Add items to the order", "Close session and bill"].map((step, index) => (
            <li key={step} className="flex min-h-14 items-center gap-3 rounded-xl bg-muted/50 px-3 py-2.5 text-sm font-medium">
              <span className="grid size-8 shrink-0 place-items-center rounded-full bg-background text-xs font-bold tabular-nums shadow-sm">{index + 1}</span>
              <span>{t(step)}</span>
              {index < 3 && <ArrowRight className="ml-auto hidden size-4 shrink-0 text-muted-foreground xl:block" aria-hidden />}
            </li>
          ))}
        </ol>
      </section>
      {!rooms.data ? (
        !rooms.error && <div role="status" className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3"><span className="sr-only">{t("Loading rooms…")}</span>{Array.from({ length: 6 }, (_, index) => <div key={index} className="h-56 animate-pulse rounded-2xl border bg-muted/50" />)}</div>
      ) : (
        <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
          {rooms.data.data.map((room) => (
            <li key={room.id} className={`group flex min-h-64 flex-col rounded-2xl border bg-card p-5 shadow-sm transition duration-200 hover:-translate-y-0.5 hover:shadow-lg sm:p-6 ${room.open_session ? "border-violet-500/30 bg-gradient-to-br from-violet-500/5 to-card" : room.status === "available" ? "border-emerald-500/20" : "border-amber-500/20"}`}>
              <div className="flex items-start justify-between gap-3">
                <div className="flex min-w-0 items-center gap-3"><span className={`grid size-12 shrink-0 place-items-center rounded-2xl ${room.open_session ? "bg-violet-500/10 text-violet-700 dark:text-violet-300" : room.status === "available" ? "bg-emerald-500/10 text-emerald-700 dark:text-emerald-300" : "bg-amber-500/10 text-amber-700 dark:text-amber-300"}`}><Headphones className="size-6" aria-hidden /></span><div className="min-w-0"><h3 className="truncate text-xl font-semibold tracking-tight">{room.name}</h3><p className="mt-0.5 text-sm text-muted-foreground">{t("Hourly rate")}</p></div></div>
                <span className="shrink-0 text-right text-sm font-semibold tabular-nums">{money(room.hourly_rate)}<span className="font-normal text-muted-foreground">/h</span></span>
              </div>
              <div className="mt-5 flex items-center justify-between gap-3">
                <span className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold ${room.open_session ? "bg-violet-500/10 text-violet-700 dark:text-violet-300" : room.status === "available" ? "bg-emerald-500/10 text-emerald-700 dark:text-emerald-300" : "bg-amber-500/10 text-amber-700 dark:text-amber-300"}`}><span className="size-1.5 rounded-full bg-current" />{t(room.open_session ? "occupied" : room.status)}</span>
                {!room.open_session && room.status === "available" && <span className="text-xs font-medium text-emerald-700 dark:text-emerald-300">{t("Ready now")}</span>}
              </div>
              {room.open_session ? (
                <div className="mt-3 rounded-xl border bg-background/80 p-3.5">
                  <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">{t("Current order")}</p>
                  <Link href={`/dashboard/orders/${room.open_session.order_id}`} className="mt-1 inline-flex items-center gap-1.5 text-base font-semibold underline underline-offset-4">{room.open_session.order_number}<ArrowRight className="size-4" aria-hidden /></Link>
                  <p className="mt-2 flex items-center gap-1.5 text-xs text-muted-foreground"><Clock3 className="size-3.5" aria-hidden />{t("Started")} · {dateTime(room.open_session.started_at)}</p>
                </div>
              ) : (
                  <p className="mt-3 flex-1 rounded-xl bg-muted/50 px-3.5 py-3 text-sm text-muted-foreground">{room.status === "available" ? t("This room is ready for the next guest.") : t("Set this room back to available when it is ready.")}</p>
              )}
              <div className="mt-4 flex flex-wrap gap-2">
                {room.status === "available" && !room.open_session && operate && (
                  <Button
                    className="h-11 flex-1 rounded-xl px-4 text-sm"
                    onClick={() => void act("/ktv/sessions", { ktv_room_id: room.id })}
                  >
                    <DoorOpen className="mr-1.5 size-4" aria-hidden />{t("Start session")}
                  </Button>
                )}
                {room.open_session && operate && (
                  <Button className="h-11 flex-1 rounded-xl px-4 text-sm" onClick={() => setSession(room.open_session!.ktv_session_id)}>
                    <Clock3 className="mr-1.5 size-4" aria-hidden />{t("Manage session")}
                  </Button>
                )}
                {can("ktv.manage_rooms") && (
                  <Button variant="outline" className="h-11 rounded-xl px-4" onClick={() => setEditing({ kind: "room", item: room })}>
                    {t("Edit")}
                  </Button>
                )}
              </div>
            </li>
          ))}
          {rooms.data.data.length === 0 && <li className="col-span-full py-6 text-muted-foreground">{t("No rooms yet. Add them with “New room”.")}</li>}
        </ul>
      )}
      <section className="overflow-hidden rounded-2xl border bg-card shadow-sm">
        <div className="flex flex-wrap items-center gap-3 border-b p-4 sm:p-5">
          <span className="grid size-10 place-items-center rounded-xl bg-violet-500/10 text-violet-700 dark:text-violet-300"><CalendarDays className="size-5" aria-hidden /></span>
          <div className="mr-auto"><h2 className="font-semibold tracking-tight">{t("Daily session history")}</h2><p className="mt-0.5 text-sm text-muted-foreground">{t("Review sessions opened on the selected date.")}</p></div>
          {!historyDate && <span className="rounded-full bg-violet-500/10 px-3 py-1 text-xs font-semibold text-violet-700 dark:text-violet-300">{t("Today")}</span>}
          <label className="flex items-center gap-2 text-sm font-medium text-muted-foreground">{t("Date")}<Input type="date" aria-label={t("Filter by date")} value={historyDate} onChange={(event) => setHistoryDate(event.target.value)} className="h-10 w-auto min-w-36 text-foreground" /></label>
        </div>
        {!history.data && !history.error ? (
          <div role="status" className="space-y-3 p-4 sm:p-5"><span className="sr-only">{t("Loading session history…")}</span><div className="h-16 animate-pulse rounded-xl bg-muted/60" /><div className="h-16 animate-pulse rounded-xl bg-muted/60" /></div>
        ) : history.error ? (
          <div role="alert" className="p-5 text-sm text-destructive">{history.error.message}</div>
        ) : history.data?.data.length ? (
          <ul className="divide-y">
            {history.data.data.map((entry) => (
              <li key={entry.id} className="flex flex-wrap items-center gap-3 px-4 py-4 transition hover:bg-muted/30 sm:gap-4 sm:px-5">
                <span className={`grid size-10 shrink-0 place-items-center rounded-xl ${entry.status === "open" ? "bg-violet-500/10 text-violet-700 dark:text-violet-300" : entry.status === "closed" ? "bg-emerald-500/10 text-emerald-700 dark:text-emerald-300" : "bg-muted text-muted-foreground"}`}><Headphones className="size-5" aria-hidden /></span>
                <div className="min-w-0 flex-1 basis-40"><div className="flex flex-wrap items-center gap-2"><Link href={`/dashboard/orders/${entry.order_id}`} className="font-semibold underline-offset-4 hover:underline">{entry.order_number}</Link><span className={`rounded-full px-2.5 py-1 text-[11px] font-semibold ${entry.status === "open" ? "bg-violet-500/10 text-violet-700 dark:text-violet-300" : entry.status === "closed" ? "bg-emerald-500/10 text-emerald-700 dark:text-emerald-300" : "bg-muted text-muted-foreground"}`}>{t(entry.status)}</span></div><p className="mt-1 text-xs text-muted-foreground">{t("Started")} {dateTime(entry.started_at)}{entry.ended_at ? ` · ${t("Ended")} ${dateTime(entry.ended_at)}` : ""}</p></div>
                <div className="min-w-36 flex-1 text-sm"><p className="truncate font-medium">{entry.rooms.length ? entry.rooms.join(", ") : t("No room recorded")}</p><p className="mt-1 text-xs text-muted-foreground">{entry.companion_count} {t("companions")}</p></div>
                <div className="ml-auto flex items-center gap-3"><span className="text-right text-sm font-semibold tabular-nums">{money(entry.order_total)}</span>{entry.status === "open" && <Button variant="outline" className="h-9 rounded-lg" onClick={() => setSession(entry.id)}>{t("Manage session")}</Button>}</div>
              </li>
            ))}
          </ul>
        ) : (
          <div className="px-5 py-10 text-center"><span className="mx-auto grid size-11 place-items-center rounded-xl bg-muted text-muted-foreground"><CalendarDays className="size-5" aria-hidden /></span><p className="mt-3 font-medium">{t("No sessions on this date.")}</p><p className="mt-1 text-sm text-muted-foreground">{t("Sessions will appear here after a room is opened.")}</p></div>
        )}
      </section>
      {companions.data && can("ktv.manage_companions") && (
        <section className="rounded-2xl border bg-card p-4 shadow-sm sm:p-5">
          <div className="mb-4 flex flex-wrap items-center justify-between gap-3"><div><h2 className="font-semibold tracking-tight">{t("Companions")}</h2><p className="mt-1 text-sm text-muted-foreground">{t("Hourly companions available to add to an open session.")}</p></div><span className="rounded-full bg-muted px-3 py-1 text-xs font-semibold">{activeCompanions} {t("active")}</span></div>
          <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            {companions.data.data.map((companion) => (
              <li key={companion.id} className={`flex items-center gap-3 rounded-xl border p-4 ${companion.status === "active" ? "bg-background" : "bg-muted/40 opacity-70"}`}>
                <span className="grid size-10 shrink-0 place-items-center rounded-xl bg-sky-500/10 text-sky-700 dark:text-sky-300"><UsersRound className="size-5" aria-hidden /></span>
                <div className="min-w-0 flex-1"><p className="truncate font-semibold">{companion.name}</p><p className="mt-0.5 text-sm text-muted-foreground">{money(companion.hourly_rate)}/h · {t(companion.status)}</p></div>
                <Button variant="outline" className="rounded-lg" onClick={() => setEditing({ kind: "companion", item: companion })}>{t("Edit")}</Button>
              </li>
            ))}
            {companions.data.data.length === 0 && <li className="text-sm text-muted-foreground">No companions yet.</li>}
          </ul>
        </section>
      )}
      {editing && <SetupDialog kind={editing.kind} item={editing.item} onSaved={() => (editing.kind === "room" ? rooms : companions).reload()} onClose={() => setEditing(null)} />}
      {session && <SessionDialog id={session} rooms={rooms.data?.data ?? []} companions={companions.data?.data ?? []} onChanged={reloadBoard} onClose={() => setSession(null)} />}
    </div>
  );
}

function OverviewCard({ label, value, note, icon: Icon, tone, t }: { label: string; value: number; note: string; icon: typeof DoorOpen; tone: "emerald" | "violet" | "amber" | "sky"; t: (text: string) => string }) {
  const styles = {
    emerald: "bg-emerald-500/10 text-emerald-700 dark:text-emerald-300",
    violet: "bg-violet-500/10 text-violet-700 dark:text-violet-300",
    amber: "bg-amber-500/10 text-amber-700 dark:text-amber-300",
    sky: "bg-sky-500/10 text-sky-700 dark:text-sky-300",
  };
  return <div className="flex items-center gap-4 rounded-2xl border bg-card p-4 shadow-sm sm:p-5"><span className={`grid size-12 shrink-0 place-items-center rounded-2xl ${styles[tone]}`}><Icon className="size-5" aria-hidden /></span><div className="min-w-0"><p className="text-sm font-medium text-muted-foreground">{t(label)}</p><p className="mt-0.5 text-2xl font-semibold tracking-tight tabular-nums">{value}</p><p className="mt-0.5 truncate text-xs text-muted-foreground">{t(note)}</p></div></div>;
}

function SessionDialog({ id, rooms, companions, onChanged, onClose }: { id: number; rooms: KtvRoom[]; companions: Companion[]; onChanged: () => void; onClose: () => void }) {
  const { can } = useAuth();
  const { t } = useLanguage();
  const { data, error, reload } = useResource<ApiResource<KtvSession>>(`/ktv/sessions/${id}`);
  const session = data?.data;
  const [actionError, setActionError] = useState<string | null>(null);
  const operate = can("ktv.operate");

  async function act(path: string, body?: unknown, then?: () => void) {
    try {
      setActionError(null);
      await api(path, { method: "POST", body });
      reload();
      onChanged();
      then?.();
    } catch (caught) {
      setActionError(caught instanceof ApiError ? (Object.values(caught.errors)[0]?.[0] ?? caught.message) : "Something went wrong.");
      throw caught;
    }
  }

  return (
    <Modal title={session ? `${t("Session")} · ${session.order_number}` : "Session"} onClose={onClose} className="sm:max-w-xl">
      {error && <p role="alert">{error.message}</p>}
      {actionError && <p role="alert">{actionError}</p>}
      {!session ? (
        !error && <p role="status">Loading…</p>
      ) : (
        <>
          <section className="mb-4 rounded-2xl border border-violet-500/20 bg-gradient-to-br from-violet-500/10 to-background p-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
              <div><p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">{t("Order")}</p><Link href={`/dashboard/orders/${session.order_id}`} className="mt-1 inline-flex items-center gap-1.5 text-lg font-semibold underline underline-offset-4">{session.order_number}<ArrowRight className="size-4" aria-hidden /></Link></div>
              <span className="inline-flex items-center gap-1.5 rounded-full bg-emerald-500/10 px-3 py-1.5 text-xs font-semibold text-emerald-700 dark:text-emerald-300"><span className="size-2 animate-pulse rounded-full bg-current" />{t(session.status)}</span>
            </div>
            <p className="mt-3 flex items-center gap-2 text-sm text-muted-foreground"><Clock3 className="size-4" aria-hidden />{t("Session started")} · {dateTime(session.started_at)}</p>
          </section>
          <div className="mb-4 grid gap-2 sm:grid-cols-3">
            <SessionStep number="1" label="Room time running" active t={t} />
            <SessionStep number="2" label="Add companions or items" active={session.status === "open"} t={t} />
            <SessionStep number="3" label="Close session and bill" active={session.status !== "open"} t={t} />
          </div>
          <h3 className="mb-2 text-sm font-semibold">{t("Session activity")}</h3>
          <ul className="divide-y rounded-xl border bg-background px-3">
            {session.rooms.map((room) => (
              <li key={room.id} className="flex items-center gap-3 py-3">
                <span className="grid size-9 shrink-0 place-items-center rounded-lg bg-violet-500/10 text-violet-700 dark:text-violet-300"><Headphones className="size-4" aria-hidden /></span>
                <div className="min-w-0 flex-1"><p className="font-medium">{room.room}</p><p className="mt-0.5 text-xs text-muted-foreground">{money(room.hourly_rate)}/h · {dateTime(room.started_at)}</p></div>
                <span className="shrink-0 rounded-full bg-muted px-2.5 py-1 text-xs font-semibold">{room.billed_minutes ? `${room.billed_minutes} ${t("min billed")}` : t("Running")}</span>
              </li>
            ))}
            {session.companions.map((entry) => (
              <li key={entry.id} className="flex items-center gap-3 py-3">
                <span className="grid size-9 shrink-0 place-items-center rounded-lg bg-sky-500/10 text-sky-700 dark:text-sky-300"><UsersRound className="size-4" aria-hidden /></span>
                <span className={`min-w-0 flex-1 ${entry.voided_at ? "line-through opacity-60" : ""}`}><span className="block font-medium">{entry.companion}</span><span className="mt-0.5 block text-xs text-muted-foreground">{entry.hours}h · {money(entry.amount)}</span></span>
                {!entry.voided_at && operate && session.status === "open" && (
                  <button type="button" className="rounded-lg px-2 py-1 text-xs font-medium text-muted-foreground underline underline-offset-4 hover:bg-muted hover:text-foreground" onClick={() => void act(`/ktv/companion-entries/${entry.id}/void`).catch(() => undefined)}>
                    {t("Void")}
                  </button>
                )}
              </li>
            ))}
            {session.rooms.length === 0 && session.companions.length === 0 && <li className="py-6 text-center text-sm text-muted-foreground">{t("No session activity yet.")}</li>}
          </ul>
          {session.status === "open" && (
            <div className="mt-4 flex flex-col gap-3">
              {operate && companions.some((c) => c.status === "active") && (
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
                      {t("Hours")}
                      <Input name="hours" inputMode="decimal" required defaultValue="1" />
                    </label>
                  </div>
                </ActionForm>
              )}
              <div className="grid gap-2 sm:grid-cols-2">
                {operate && rooms.some((room) => room.status === "available" && !room.open_session) && (
                  <ActionForm submitLabel="Switch room" onSubmit={(form) => act(`/ktv/sessions/${id}/switch-room`, { ktv_room_id: Number(form.get("ktv_room_id")) })}>
                    <SelectField label="Move to" name="ktv_room_id">
                      {rooms
                        .filter((room) => room.status === "available" && !room.open_session)
                        .map((room) => (
                          <option key={room.id} value={room.id}>
                            {room.name} · {money(room.hourly_rate)}/h
                          </option>
                        ))}
                    </SelectField>
                  </ActionForm>
                )}
                <Link href={`/dashboard/orders/${session.order_id}`} className="inline-flex h-11 items-center justify-center rounded-xl border bg-background px-4 text-sm font-medium transition hover:bg-muted">
                  {t("Order / add items")}
                </Link>
                {operate && (
                  <Button className="h-11 rounded-xl"
                    onClick={() => {
                      if (window.confirm(t("Close the session? The room time is added to the bill."))) {
                        void act(`/ktv/sessions/${id}/close`, {}, () => onClose()).catch(() => undefined);
                      }
                    }}
                  >
                    {t("Close & bill")}
                  </Button>
                )}
              </div>
            </div>
          )}
          {session.status !== "open" && (
            <p className="mt-3 text-sm">
              {t(session.status)} · <Link href={`/dashboard/orders/${session.order_id}`} className="underline">{t("View order")}</Link>
            </p>
          )}
        </>
      )}
    </Modal>
  );
}

function SessionStep({ number, label, active, t }: { number: string; label: string; active: boolean; t: (text: string) => string }) {
  return <div className={`flex items-center gap-2 rounded-xl border px-3 py-2 text-xs font-medium ${active ? "border-primary/20 bg-primary/5" : "bg-muted/40 text-muted-foreground"}`}><span className={`grid size-6 shrink-0 place-items-center rounded-full text-[11px] font-bold ${active ? "bg-primary text-primary-foreground" : "bg-muted text-muted-foreground"}`}>{number}</span><span>{t(label)}</span></div>;
}

function SetupDialog({ kind, item, onSaved, onClose }: { kind: "room" | "companion"; item: KtvRoom | Companion | null; onSaved: () => void; onClose: () => void }) {
  const { t } = useLanguage();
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
          {t("Name")}
          <Input name="name" required maxLength={isRoom ? 50 : 255} defaultValue={item?.name ?? ""} />
        </label>
        {!isRoom && (
          <label className="flex flex-col gap-1 text-sm font-medium">
            {t("Phone")}
            <Input name="phone" maxLength={30} defaultValue={companion?.phone ?? ""} />
          </label>
        )}
        <label className="flex flex-col gap-1 text-sm font-medium">
          {t("Hourly rate (RM)")}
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
