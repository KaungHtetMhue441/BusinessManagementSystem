"use client";

import { useDeferredValue, useState } from "react";
import { useAuth } from "@/components/auth-provider";
import { useLanguage } from "@/components/language-provider";
import { Forbidden } from "@/components/forbidden";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { dateTime } from "@/lib/format";
import { useResource } from "@/lib/use-resource";
import type { AuditPage } from "@/types/report";

export function AuditLogList() {
  const { can } = useAuth();
  const { t } = useLanguage();
  const allowed = can("reports.view_audit_logs");
  const [date, setDate] = useState("");
  const [action, setAction] = useState("");
  const [page, setPage] = useState(1);
  const deferredAction = useDeferredValue(action);
  const { data, error } = useResource<AuditPage>(
    allowed ? `/audit-logs?date=${date}&action=${encodeURIComponent(deferredAction)}&page=${page}` : null,
  );
  const logs = data?.data;

  if (!allowed || error?.status === 403) {
    return <Forbidden />;
  }

  return (
    <>
      <div className="mb-4 flex flex-wrap items-center gap-3">
        <h1 className="mr-auto text-2xl font-semibold tracking-tight">{t("Audit logs")}</h1>
        <Input type="date" aria-label={t("Date")} value={date} onChange={(event) => { setDate(event.target.value); setPage(1); }} className="w-44" />
        <Input placeholder={t("Filter by action")} aria-label={t("Action")} value={action} onChange={(event) => { setAction(event.target.value); setPage(1); }} className="w-48" />
      </div>
      {error && <p role="alert">{error.message}</p>}
      {!logs ? (
        !error && <p role="status">{t("Loading audit logs…")}</p>
      ) : (
        <>
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm whitespace-nowrap">
              <thead>
                <tr className="border-b">
                  <th>{t("Time")}</th>
                  <th>{t("User")}</th>
                  <th>{t("Action")}</th>
                  <th>{t("Subject")}</th>
                  <th>{t("Changes")}</th>
                  <th>{t("IP")}</th>
                </tr>
              </thead>
              <tbody>
                {logs.data.map((log) => (
                  <tr key={log.id} className="border-b align-top">
                    <td className="py-2 pr-4">{dateTime(log.created_at)}</td>
                    <td className="pr-4">{log.user ?? "—"}</td>
                    <td className="pr-4">{log.action}</td>
                    <td className="pr-4">{log.auditable_type ? `${log.auditable_type.split("\\").pop()} #${log.auditable_id}` : "—"}</td>
                    <td className="max-w-md truncate pr-4 text-muted-foreground">
                      {log.old_values || log.new_values ? JSON.stringify({ old: log.old_values, new: log.new_values }) : "—"}
                    </td>
                    <td>{log.ip_address ?? "—"}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {logs.data.length === 0 && <p className="py-4 text-muted-foreground">{t("No audit logs match.")}</p>}
          <div className="mt-3 flex items-center gap-3 text-sm text-muted-foreground">
            <Button variant="outline" disabled={logs.current_page <= 1} onClick={() => setPage(logs.current_page - 1)}>
              {t("Previous")}
            </Button>
            <span>
              {t(`Page ${logs.current_page} of ${logs.last_page}`)} · {logs.total} {t("entries")}
            </span>
            <Button variant="outline" disabled={logs.current_page >= logs.last_page} onClick={() => setPage(logs.current_page + 1)}>
              {t("Next")}
            </Button>
          </div>
        </>
      )}
    </>
  );
}
