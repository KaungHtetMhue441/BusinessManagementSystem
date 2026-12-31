"use client";

import { useState } from "react";
import { useAuth } from "@/components/auth-provider";
import { useLanguage } from "@/components/language-provider";
import { Forbidden } from "@/components/forbidden";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { dateTime, money } from "@/lib/format";
import { useResource } from "@/lib/use-resource";

interface PaymentDay {
  date: string;
  totals: Record<string, string>;
  data: { id: number; number: string; direction: "in" | "out"; purpose: string; for: string | null; method: string; amount: string; by: string; at: string }[];
}

export function PaymentList() {
  const { can } = useAuth();
  const { t } = useLanguage();
  const allowed = can("payments.view");
  const [date, setDate] = useState("");
  const { data, error, reload } = useResource<PaymentDay>(allowed ? `/payments?date=${date}` : null);

  if (!allowed || error?.status === 403) {
    return <Forbidden />;
  }

  return (
    <>
      <div className="mb-4 flex flex-wrap items-center gap-3">
        <h1 className="mr-auto text-2xl font-semibold tracking-tight">{t("Payments")}</h1>
        <Input type="date" aria-label={t("Date")} value={date || (data?.date ?? "")} onChange={(event) => setDate(event.target.value)} className="w-44" />
        <Button variant="outline" onClick={reload}>
          {t("Refresh")}
        </Button>
      </div>
      {error && <p role="alert">{error.message}</p>}
      {!data ? (
        !error && <p role="status">{t("Loading payments…")}</p>
      ) : (
        <>
          <dl className="mb-4 flex flex-wrap gap-3">
            {Object.entries(data.totals).map(([method, total]) => (
              <div key={method} className="min-w-40 rounded-xl border bg-card p-4 shadow-sm">
                <dt className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">{t(method)} ({t("net")})</dt>
                <dd className="mt-1 text-xl font-semibold tabular-nums">{money(total)}</dd>
              </div>
            ))}
          </dl>
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm whitespace-nowrap">
              <thead>
                <tr className="border-b">
                  <th>{t("Number")}</th>
                  <th>{t("Time")}</th>
                  <th>{t("Purpose")}</th>
                  <th>{t("For")}</th>
                  <th>{t("Method")}</th>
                  <th className="text-right">{t("Amount")}</th>
                  <th>{t("By")}</th>
                </tr>
              </thead>
              <tbody>
                {data.data.map((payment) => (
                  <tr key={payment.id} className="border-b">
                    <td className="py-2 pr-4">{payment.number}</td>
                    <td className="pr-4">{dateTime(payment.at)}</td>
                    <td className="pr-4 capitalize">{t(payment.purpose.replace("_", " "))}</td>
                    <td className="pr-4">{payment.for ?? "—"}</td>
                    <td className="pr-4">{payment.method}</td>
                    <td className="pr-4 text-right">{money(payment.direction === "out" ? `-${payment.amount}` : payment.amount)}</td>
                    <td>{payment.by}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {data.data.length === 0 && <p className="py-4 text-muted-foreground">{t("No payments on this day.")}</p>}
        </>
      )}
    </>
  );
}
