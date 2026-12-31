"use client";

import Link from "next/link";
import { useState } from "react";
import { useAuth } from "@/components/auth-provider";
import { useLanguage } from "@/components/language-provider";
import { CustomerDialogs, type CustomerDialog } from "@/components/customers/customer-dialogs";
import { Forbidden } from "@/components/forbidden";
import { Button } from "@/components/ui/button";
import { Pager } from "@/components/ui/pager";
import { api, ApiError } from "@/lib/api";
import { dateTime, money, toCents } from "@/lib/format";
import { useResource } from "@/lib/use-resource";
import type { ApiResource, Paginated } from "@/types/auth";
import type { Customer, Debt, DebtTransaction } from "@/types/customer";

export function CustomerDetail({ id }: { id: string }) {
  const { can } = useAuth();
  const { t } = useLanguage();
  const allowed = can("customers.view");
  const base = `/customers/${encodeURIComponent(id)}`;
  const [page, setPage] = useState(1);
  const [dialog, setDialog] = useState<CustomerDialog | null>(null);
  const [actionError, setActionError] = useState<string | null>(null);
  const customer = useResource<ApiResource<Customer>>(allowed ? base : null);
  const debts = useResource<Paginated<Debt>>(allowed ? `${base}/debts` : null);
  const history = useResource<Paginated<DebtTransaction>>(allowed ? `${base}/transactions?page=${page}` : null);

  if (!allowed || customer.error?.status === 403) {
    return <Forbidden />;
  }

  const details = customer.data?.data;

  if (!details || details.id !== Number(id)) {
    return customer.error ? (
      <p role="alert">{customer.error.status === 404 ? t("Customer not found.") : customer.error.message}</p>
    ) : (
      <p role="status">Loading customer…</p>
    );
  }

  const outstanding = toCents(details.debt_balance);
  const creditLimit = toCents(details.credit_limit);
  const atCreditLimit = outstanding > 0n && creditLimit > 0n && outstanding >= creditLimit;

  function reload() {
    customer.reload();
    debts.reload();
    history.reload();
  }

  async function act(question: string, path: string) {
    if (!window.confirm(question)) {
      return;
    }

    try {
      setActionError(null);
      await api(path, { method: "POST" });
    } catch (error) {
      setActionError(error instanceof ApiError ? (Object.values(error.errors)[0]?.[0] ?? error.message) : "Something went wrong.");
    }

    reload();
  }

  return (
    <>
      <Link href="/dashboard/customers" className="text-sm underline">
        ← {t("Customers")}
      </Link>
      <div className="mt-2 mb-4 flex flex-wrap items-center gap-3">
        <div className="mr-auto">
          <h1 className="text-2xl font-semibold tracking-tight">{details.name}</h1>
          <p className="text-sm text-muted-foreground">
            {[details.code, details.phone, details.address, t(details.status)].filter(Boolean).join(" · ")}
          </p>
        </div>
            {can("payments.create") && details.debt_balance !== "0.00" && <Button onClick={() => setDialog("payment")}>{t("Receive payment")}</Button>}
        {can("customers.update") && (
          <Button variant="outline" onClick={() => setDialog("edit")}>
            {t("Edit")}
          </Button>
        )}
        {can("customers.manage_credit_limit") && (
          <>
            <Button variant="outline" onClick={() => setDialog("limit")}>
              {t("Credit limit")}
            </Button>
            <Button variant="outline" onClick={() => setDialog("opening")}>
              {t("Add old debt")}
            </Button>
          </>
        )}
      </div>
      <dl className="grid gap-3 sm:grid-cols-3">
        {[
          [t("Outstanding debt"), details.debt_balance],
          [t("Credit limit"), details.credit_limit],
          [t("Available credit"), details.available_credit],
        ].map(([label, value]) => (
          <div key={label} className={`rounded-xl border p-4 shadow-sm ${label === "Outstanding debt" ? (atCreditLimit ? "border-rose-500/30 bg-rose-500/5" : outstanding > 0n ? "border-amber-500/30 bg-amber-500/5" : "border-emerald-500/20 bg-emerald-500/5") : "bg-card"}`}>
            <dt className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">{label}</dt>
            <dd className="mt-1 text-xl font-semibold tabular-nums">{money(value)}</dd>
            {label === t("Outstanding debt") && <p className={`mt-1 text-xs font-medium ${atCreditLimit ? "text-rose-700 dark:text-rose-400" : "text-muted-foreground"}`}>{t(atCreditLimit ? "At credit limit" : outstanding > 0n ? "Balance remaining" : "Account is clear")}</p>}
          </div>
        ))}
      </dl>
      {actionError && (
        <p role="alert" className="mt-3 text-sm text-destructive">
          {actionError}
        </p>
      )}

      <div className="mt-8 mb-3 flex flex-wrap items-center justify-between gap-2">
        <h2 className="font-semibold tracking-tight">{t("Debt records")}</h2>
        <span className={`rounded-full px-3 py-1 text-xs font-semibold tabular-nums ${outstanding > 0n ? "bg-amber-500/10 text-amber-800 dark:text-amber-400" : "bg-emerald-500/10 text-emerald-700 dark:text-emerald-400"}`}>{t("Outstanding")} {money(details.debt_balance)}</span>
      </div>
      {debts.error && <p role="alert">{debts.error.message}</p>}
      <div className="overflow-x-auto">
        <table className="w-full text-left text-sm whitespace-nowrap">
          <thead>
            <tr className="border-b">
              <th>{t("Date")}</th>
              <th>{t("Description")}</th>
              <th className="text-right">{t("Amount")}</th>
              <th className="text-right">{t("Outstanding")}</th>
              <th>{t("Status")}</th>
              <th>
                <span className="sr-only">Actions</span>
              </th>
            </tr>
          </thead>
          <tbody>
            {debts.data?.data.map((debt) => (
              <tr key={debt.id} className="border-b">
                <td className="py-2 pr-4">{dateTime(debt.created_at)}</td>
                <td className="pr-4">{debt.order_id ? `Order #${debt.order_id}` : debt.note}</td>
                <td className="pr-4 text-right">{money(debt.original_amount)}</td>
                <td className="pr-4 text-right"><span className={`inline-flex rounded-full px-2.5 py-1 text-xs font-semibold tabular-nums ${toCents(debt.outstanding_amount) > 0n ? "bg-amber-500/10 text-amber-800 dark:text-amber-400" : "bg-muted text-muted-foreground"}`}>{money(debt.outstanding_amount)}</span></td>
                <td className="pr-4"><span className={`inline-flex rounded-full px-2.5 py-1 text-xs font-semibold capitalize ${debt.status === "open" || debt.status === "partial" ? "bg-amber-500/10 text-amber-800 dark:text-amber-400" : "bg-muted text-muted-foreground"}`}>{t(debt.status === "written_off" ? "cancelled" : debt.status)}</span></td>
                <td className="text-right">
                  {can("customers.manage_credit_limit") && debt.status === "open" && !debt.order_id && (
                    <Button variant="outline" onClick={() => void act("Cancel this old debt?", `/debts/${debt.id}/cancel`)}>
                      {t("Cancel")}
                    </Button>
                  )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      {debts.data?.data.length === 0 && <p className="py-3 text-muted-foreground">{t("No debts.")}</p>}

      <h2 className="mt-8 mb-2 font-semibold">{t("History")}</h2>
      {history.error && <p role="alert">{history.error.message}</p>}
      <div className="overflow-x-auto">
        <table className="w-full text-left text-sm whitespace-nowrap">
          <thead>
            <tr className="border-b">
              <th>{t("Date")}</th>
              <th>{t("Type")}</th>
              <th>{t("Payment")}</th>
              <th className="text-right">{t("Amount")}</th>
              <th className="text-right">{t("Balance")}</th>
              <th>{t("By")}</th>
              <th>
                <span className="sr-only">Actions</span>
              </th>
            </tr>
          </thead>
          <tbody>
            {history.data?.data.map(({ payment, ...entry }) => (
              <tr key={entry.id} className="border-b">
                <td className="py-2 pr-4">{dateTime(entry.created_at)}</td>
                <td className="pr-4 capitalize">{entry.type}</td>
                <td className="pr-4">{payment ? [payment.number, payment.method, payment.reference].filter(Boolean).join(" · ") : "—"}</td>
                <td className="pr-4 text-right">{money(entry.amount)}</td>
                <td className="pr-4 text-right">{money(entry.balance_after)}</td>
                <td className="pr-4">{entry.user}</td>
                <td className="text-right">
                  {can("payments.reverse") && payment?.reversible && (
                    <Button
                      variant="outline"
                      onClick={() => void act(`Reverse the whole payment ${payment.number}?`, `/payments/${payment.id}/reverse`)}
                    >
                      Reverse
                    </Button>
                  )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      {history.data?.data.length === 0 && <p className="py-3 text-muted-foreground">{t("No history yet.")}</p>}
      {history.data && <Pager meta={history.data.meta} onPage={setPage} />}
      {dialog && <CustomerDialogs dialog={dialog} customer={details} onSaved={reload} onClose={() => setDialog(null)} />}
    </>
  );
}
