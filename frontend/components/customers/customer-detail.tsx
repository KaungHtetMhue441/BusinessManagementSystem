"use client";

import Link from "next/link";
import { useState } from "react";
import { useAuth } from "@/components/auth-provider";
import { CustomerDialogs, type CustomerDialog } from "@/components/customers/customer-dialogs";
import { Forbidden } from "@/components/forbidden";
import { Button } from "@/components/ui/button";
import { Pager } from "@/components/ui/pager";
import { api, ApiError } from "@/lib/api";
import { dateTime, money } from "@/lib/format";
import { useResource } from "@/lib/use-resource";
import type { ApiResource, Paginated } from "@/types/auth";
import type { Customer, Debt, DebtTransaction } from "@/types/customer";

export function CustomerDetail({ id }: { id: string }) {
  const { can } = useAuth();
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

  if (!customer.data) {
    return customer.error ? (
      <p role="alert">{customer.error.status === 404 ? "Customer not found." : customer.error.message}</p>
    ) : (
      <p role="status">Loading customer…</p>
    );
  }

  const details = customer.data.data;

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
        ← Customers
      </Link>
      <div className="mt-2 mb-4 flex flex-wrap items-center gap-3">
        <div className="mr-auto">
          <h1 className="text-xl font-semibold">{details.name}</h1>
          <p className="text-sm text-muted-foreground">
            {[details.code, details.phone, details.address, details.status].filter(Boolean).join(" · ")}
          </p>
        </div>
        {can("payments.create") && details.debt_balance !== "0.00" && <Button onClick={() => setDialog("payment")}>Receive payment</Button>}
        {can("customers.update") && (
          <Button variant="outline" onClick={() => setDialog("edit")}>
            Edit
          </Button>
        )}
        {can("customers.manage_credit_limit") && (
          <>
            <Button variant="outline" onClick={() => setDialog("limit")}>
              Credit limit
            </Button>
            <Button variant="outline" onClick={() => setDialog("opening")}>
              Add old debt
            </Button>
          </>
        )}
      </div>
      <dl className="grid gap-3 sm:grid-cols-3">
        {[
          ["Outstanding debt", details.debt_balance],
          ["Credit limit", details.credit_limit],
          ["Available credit", details.available_credit],
        ].map(([label, value]) => (
          <div key={label} className="rounded-xl border p-4">
            <dt className="text-sm text-muted-foreground">{label}</dt>
            <dd className="text-xl font-semibold">{money(value)}</dd>
          </div>
        ))}
      </dl>
      {actionError && (
        <p role="alert" className="mt-3 text-sm text-destructive">
          {actionError}
        </p>
      )}

      <h2 className="mt-8 mb-2 font-semibold">Debts</h2>
      {debts.error && <p role="alert">{debts.error.message}</p>}
      <div className="overflow-x-auto">
        <table className="w-full text-left text-sm whitespace-nowrap">
          <thead>
            <tr className="border-b">
              <th className="py-2 pr-4">Date</th>
              <th className="pr-4">Description</th>
              <th className="pr-4 text-right">Amount</th>
              <th className="pr-4 text-right">Outstanding</th>
              <th className="pr-4">Status</th>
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
                <td className="pr-4 text-right">{money(debt.outstanding_amount)}</td>
                <td className="pr-4 capitalize">{debt.status === "written_off" ? "cancelled" : debt.status}</td>
                <td className="text-right">
                  {can("customers.manage_credit_limit") && debt.status === "open" && !debt.order_id && (
                    <Button variant="outline" onClick={() => void act("Cancel this old debt?", `/debts/${debt.id}/cancel`)}>
                      Cancel
                    </Button>
                  )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      {debts.data?.data.length === 0 && <p className="py-3 text-muted-foreground">No debts.</p>}

      <h2 className="mt-8 mb-2 font-semibold">History</h2>
      {history.error && <p role="alert">{history.error.message}</p>}
      <div className="overflow-x-auto">
        <table className="w-full text-left text-sm whitespace-nowrap">
          <thead>
            <tr className="border-b">
              <th className="py-2 pr-4">Date</th>
              <th className="pr-4">Type</th>
              <th className="pr-4">Payment</th>
              <th className="pr-4 text-right">Amount</th>
              <th className="pr-4 text-right">Balance</th>
              <th className="pr-4">By</th>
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
      {history.data?.data.length === 0 && <p className="py-3 text-muted-foreground">No history yet.</p>}
      {history.data && <Pager meta={history.data.meta} onPage={setPage} />}
      {dialog && <CustomerDialogs dialog={dialog} customer={details} onSaved={reload} onClose={() => setDialog(null)} />}
    </>
  );
}
