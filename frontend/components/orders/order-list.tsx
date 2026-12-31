"use client";

import Link from "next/link";
import { useState } from "react";
import { useAuth } from "@/components/auth-provider";
import { useLanguage } from "@/components/language-provider";
import { Forbidden } from "@/components/forbidden";
import { Button } from "@/components/ui/button";
import { Pager } from "@/components/ui/pager";
import { api } from "@/lib/api";
import { dateTime, money } from "@/lib/format";
import { useResource } from "@/lib/use-resource";
import type { ApiResource, Paginated } from "@/types/auth";
import type { Order } from "@/types/order";

interface Approval {
  id: number;
  order_id: number;
  order_number: string;
  customer: string;
  amount: string;
  credit_limit: string;
  debt_balance: string;
  requested_by: string;
}

export function OrderList() {
  const { can } = useAuth();
  const { t } = useLanguage();
  const allowed = can("orders.view");
  const [filter, setFilter] = useState({ status: "", page: 1 });
  const orders = useResource<Paginated<Order>>(allowed ? `/orders?page=${filter.page}&status=${filter.status}` : null);
  const approvals = useResource<ApiResource<Approval[]>>(allowed && can("customers.approve_credit") ? "/credit-approvals" : null);
  const [decideError, setDecideError] = useState<string | null>(null);

  if (!allowed || orders.error?.status === 403) {
    return <Forbidden />;
  }

  async function decide(id: number, approve: boolean) {
    // A request already decided elsewhere simply disappears on reload.
    try {
      setDecideError(null);
      await api(`/credit-approvals/${id}/decide`, { method: "POST", body: { approve } });
    } catch (caught) {
      setDecideError(caught instanceof Error ? caught.message : "Could not decide that request.");
    }
    approvals.reload();
  }

  return (
    <>
      <div className="mb-4 flex flex-wrap items-center gap-3">
        <h1 className="mr-auto text-2xl font-semibold tracking-tight">{t("Orders")}</h1>
        <select
          aria-label="Filter by status"
          value={filter.status}
          onChange={(event) => setFilter({ status: event.target.value, page: 1 })}
          className="h-9 rounded-md border bg-background px-2 text-sm"
        >
          <option value="">{t("All orders")}</option>
          <option value="open">{t("Open")}</option>
          <option value="completed">{t("Completed")}</option>
          <option value="voided">{t("Voided")}</option>
          <option value="cancelled">{t("Cancelled")}</option>
        </select>
        <Button variant="outline" onClick={() => [orders, approvals].forEach((resource) => resource.reload())}>
          {t("Refresh")}
        </Button>
        {can("orders.create") && (
          <Link href="/dashboard/orders/new" className="inline-flex h-9 items-center rounded-md bg-primary px-4 text-sm font-medium text-primary-foreground">
            {t("New order")}
          </Link>
        )}
      </div>
      {decideError && (
        <p role="alert" className="mb-3 text-sm text-destructive">
          {decideError}
        </p>
      )}
      {approvals.data && approvals.data.data.length > 0 && (
        <section className="mb-4 rounded-2xl border border-amber-500/30 bg-amber-500/5 p-4 shadow-sm sm:p-5">
          <h2 className="mb-2 font-semibold tracking-tight">{t("Credit waiting for approval")}</h2>
          <ul className="text-sm">
            {approvals.data.data.map((approval) => (
              <li key={approval.id} className="flex flex-wrap items-center gap-2 border-t py-2">
                <span className="mr-auto">
                  <Link href={`/dashboard/orders/${approval.order_id}`} className="underline">
                    {approval.order_number}
                  </Link>{" "}
                  · {approval.customer} wants {money(approval.amount)} · owes {money(approval.debt_balance)} of {money(approval.credit_limit)} limit ·{" "}
                  {approval.requested_by}
                </span>
                <Button onClick={() => void decide(approval.id, true)}>{t("Approve")}</Button>
                <Button variant="outline" onClick={() => void decide(approval.id, false)}>
                  {t("Reject")}
                </Button>
              </li>
            ))}
          </ul>
        </section>
      )}
      {orders.error && <p role="alert">{orders.error.message}</p>}
      {!orders.data ? (
        !orders.error && <p role="status">{t("Loading orders…")}</p>
      ) : (
        <>
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm whitespace-nowrap">
              <thead className="bg-muted/80 text-xs uppercase tracking-wide text-muted-foreground">
                <tr className="border-b">
                  <th>{t("Number")}</th>
                  <th>{t("Date")}</th>
                  <th>{t("Type")}</th>
                  <th>{t("Customer")}</th>
                  <th className="text-right">{t("Total")}</th>
                  <th>{t("Status")}</th>
                  <th>{t("Payment")}</th>
                </tr>
              </thead>
              <tbody>
                {orders.data.data.map((order) => (
                  <tr key={order.id} className="border-b">
                    <td className="py-2 pr-4">
                      <Link href={`/dashboard/orders/${order.id}`} className="font-medium underline">
                        {order.number}
                      </Link>
                    </td>
                    <td className="pr-4">{dateTime(order.created_at)}</td>
                    <td className="pr-4 capitalize">
                      {t(order.order_type.replace("_", " "))}
                      {order.table_label && ` · ${order.table_label}`}
                    </td>
                    <td className="pr-4">{order.customer ?? "—"}</td>
                    <td className="pr-4 text-right">{money(order.total)}</td>
                    <td className="pr-4 capitalize">{t(order.status)}</td>
                    <td className="capitalize">{t(order.payment_status)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {orders.data.data.length === 0 && <p className="py-4 text-muted-foreground">{t("No orders yet.")}</p>}
          <Pager meta={orders.data.meta} onPage={(page) => setFilter({ ...filter, page })} />
        </>
      )}
    </>
  );
}
