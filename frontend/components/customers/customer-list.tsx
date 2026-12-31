"use client";

import Link from "next/link";
import { useState, type FormEvent } from "react";
import { BadgeDollarSign, Search, UserRound, UsersRound, WalletCards } from "lucide-react";
import { useAuth } from "@/components/auth-provider";
import { useLanguage } from "@/components/language-provider";
import { AmountField, CustomerFields } from "@/components/customers/customer-fields";
import { Forbidden } from "@/components/forbidden";
import { ActionForm } from "@/components/ui/action-form";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Modal } from "@/components/ui/modal";
import { Pager } from "@/components/ui/pager";
import { api } from "@/lib/api";
import { money, toCents } from "@/lib/format";
import { useResource } from "@/lib/use-resource";
import type { Customer, CustomerPage } from "@/types/customer";

type CustomerFilters = {
  search: string;
  debt: "all" | "owing" | "clear";
  status: "all" | Customer["status"];
  sort: "name" | "debt_desc" | "debt_asc";
  page: number;
};

function SummaryCard({ label, value, icon: Icon, tone }: { label: string; value: string | number; icon: typeof UsersRound; tone: string }) {
  return (
    <div className="flex items-center justify-between gap-3 rounded-xl border bg-background p-4">
      <div className="min-w-0">
        <dt className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">{label}</dt>
        <dd className="mt-1 truncate text-xl font-semibold tracking-tight tabular-nums">{value}</dd>
      </div>
      <span className={`grid size-10 shrink-0 place-items-center rounded-xl ${tone}`}><Icon className="size-5" aria-hidden /></span>
    </div>
  );
}

function CustomerStatus({ status, t }: { status: Customer["status"]; t: (text: string) => string }) {
  const active = status === "active";
  return <span className={`inline-flex rounded-full px-2.5 py-1 text-xs font-semibold capitalize ${active ? "bg-emerald-500/10 text-emerald-700 dark:text-emerald-400" : "bg-muted text-muted-foreground"}`}>{t(status)}</span>;
}

function DebtAmount({ customer, align = "left", t }: { customer: Customer; align?: "left" | "right"; t: (text: string) => string }) {
  const debt = toCents(customer.debt_balance);
  const limit = toCents(customer.credit_limit);
  const owes = debt > 0n;
  const atLimit = owes && limit > 0n && debt >= limit;

  return (
    <div className={`flex flex-col gap-1 ${align === "right" ? "items-end" : "items-start"}`}>
      <span className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold tabular-nums ${atLimit ? "bg-rose-500/10 text-rose-700 dark:text-rose-400" : owes ? "bg-amber-500/10 text-amber-800 dark:text-amber-400" : "bg-emerald-500/10 text-emerald-700 dark:text-emerald-400"}`}>
        {owes && <BadgeDollarSign className="size-3.5" aria-hidden />}
        {money(customer.debt_balance)}
      </span>
      {atLimit && <span className="text-[11px] font-medium text-rose-700 dark:text-rose-400">{t("At credit limit")}</span>}
    </div>
  );
}

export function CustomerList() {
  const { can } = useAuth();
  const { t } = useLanguage();
  const allowed = can("customers.view");
  const [filter, setFilter] = useState<CustomerFilters>({ search: "", debt: "all", status: "all", sort: "name", page: 1 });
  const [searchInput, setSearchInput] = useState("");
  const [creating, setCreating] = useState(false);
  const query = new URLSearchParams({
    page: String(filter.page),
    search: filter.search,
    debt: filter.debt,
    status: filter.status,
    sort: filter.sort,
  });
  const { data, error, reload } = useResource<CustomerPage>(allowed ? `/customers?${query}` : null);

  if (!allowed || error?.status === 403) {
    return <Forbidden />;
  }

  function handleSearch(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setFilter((current) => ({ ...current, search: searchInput.trim(), page: 1 }));
  }

  function updateFilter<Key extends keyof CustomerFilters>(key: Key, value: CustomerFilters[Key]) {
    setFilter((current) => ({ ...current, [key]: value, page: 1 }));
  }

  function clearFilters() {
    setSearchInput("");
    setFilter({ search: "", debt: "all", status: "all", sort: "name", page: 1 });
  }

  const hasFilters = filter.search !== "" || filter.debt !== "all" || filter.status !== "all" || filter.sort !== "name";

  return (
    <div className="mx-auto max-w-7xl space-y-5">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="mt-1 text-2xl font-semibold tracking-tight sm:text-3xl">{t("Customers")}</h1>
        </div>
        {can("customers.create") && <Button onClick={() => setCreating(true)}><UserRound className="size-4" aria-hidden /> {t("New customer")}</Button>}
      </div>

      {data && <dl className="grid gap-3 sm:grid-cols-3">
        <SummaryCard label={t("All customers")} value={data.total_customers} icon={UsersRound} tone="bg-sky-500/10 text-sky-700 dark:text-sky-400" />
        <SummaryCard label={t("Customers with debt")} value={data.owing_customers} icon={BadgeDollarSign} tone="bg-amber-500/10 text-amber-800 dark:text-amber-400" />
        <SummaryCard label={t("Total outstanding")} value={money(data.total_debt)} icon={WalletCards} tone="bg-rose-500/10 text-rose-700 dark:text-rose-400" />
      </dl>}

      <section aria-label="Customer filters" className="rounded-2xl border bg-card p-4 shadow-sm sm:p-5">
        <div className="mb-3 flex items-center gap-2 text-sm font-semibold"><Search className="size-4 text-muted-foreground" aria-hidden /> {t("Find customers")}</div>
        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-[minmax(14rem,1.5fr)_1fr_1fr_1fr_auto]">
          <form role="search" onSubmit={handleSearch} className="flex items-end gap-2 sm:col-span-2 xl:col-span-1">
            <label className="min-w-0 flex-1 text-xs font-medium text-muted-foreground">{t("Name, phone or code")}
              <Input name="search" type="search" value={searchInput} onChange={(event) => setSearchInput(event.target.value)} placeholder={t("Search customers")} className="mt-1" />
            </label>
            <Button type="submit" variant="outline" aria-label={t("Search customers")}><Search className="size-4" aria-hidden /><span className="sr-only sm:not-sr-only">{t("Search")}</span></Button>
          </form>
          <label className="flex flex-col gap-1 text-xs font-medium text-muted-foreground">{t("Debt status")}
            <select value={filter.debt} onChange={(event) => updateFilter("debt", event.target.value as CustomerFilters["debt"])} className="h-10 rounded-lg border border-input bg-background px-3 text-sm font-normal text-foreground shadow-sm outline-none focus-visible:ring-3 focus-visible:ring-ring/50">
              <option value="all">{t("All customers")}</option><option value="owing">{t("Has outstanding debt")}</option><option value="clear">{t("No outstanding debt")}</option>
            </select>
          </label>
          <label className="flex flex-col gap-1 text-xs font-medium text-muted-foreground">{t("Account status")}
            <select value={filter.status} onChange={(event) => updateFilter("status", event.target.value as CustomerFilters["status"])} className="h-10 rounded-lg border border-input bg-background px-3 text-sm font-normal text-foreground shadow-sm outline-none focus-visible:ring-3 focus-visible:ring-ring/50">
              <option value="all">{t("All statuses")}</option><option value="active">{t("Active")}</option><option value="blocked">{t("Blocked")}</option>
            </select>
          </label>
          <label className="flex flex-col gap-1 text-xs font-medium text-muted-foreground">{t("Sort by")}
            <select value={filter.sort} onChange={(event) => updateFilter("sort", event.target.value as CustomerFilters["sort"])} className="h-10 rounded-lg border border-input bg-background px-3 text-sm font-normal text-foreground shadow-sm outline-none focus-visible:ring-3 focus-visible:ring-ring/50">
              <option value="name">{t("Customer name")}</option><option value="debt_desc">{t("Highest debt")}</option><option value="debt_asc">{t("Lowest debt")}</option>
            </select>
          </label>
          <Button type="button" variant="outline" onClick={clearFilters} disabled={!hasFilters} className="self-end">{t("Clear filters")}</Button>
        </div>
      </section>

      {error && <div role="alert" className="flex flex-wrap items-center justify-between gap-3"><span>{error.message}</span><Button onClick={() => void reload()} variant="outline">Try again</Button></div>}
      {!data ? (
        !error && <p role="status">Loading customers…</p>
      ) : (
        <>
          <div className="flex flex-wrap items-center justify-between gap-2 text-sm text-muted-foreground">
            <p>{t(`Showing ${data.data.length} of ${data.meta.total} matching customers`)}</p>
            {filter.debt === "owing" && <span className="inline-flex items-center gap-1 rounded-full bg-amber-500/10 px-2.5 py-1 text-xs font-semibold text-amber-800 dark:text-amber-400"><BadgeDollarSign className="size-3.5" aria-hidden /> {t("Outstanding debt only")}</span>}
          </div>

          <ul className="grid gap-3 sm:hidden">
            {data.data.map((customer) => (
              <li key={customer.id} className="rounded-2xl border bg-card p-4 shadow-sm">
                <div className="flex items-start justify-between gap-3">
                  <div className="min-w-0"><Link href={`/dashboard/customers/${customer.id}`} className="font-semibold underline decoration-border underline-offset-4">{customer.name}</Link><p className="mt-1 truncate text-xs text-muted-foreground">{customer.code} · {customer.phone}</p></div>
                  <CustomerStatus status={customer.status} t={t} />
                </div>
                <div className="mt-4 grid grid-cols-2 gap-3 border-t pt-3">
                  <div><p className="mb-1 text-[11px] font-semibold uppercase tracking-wide text-muted-foreground">{t("Outstanding")}</p><DebtAmount customer={customer} t={t} /></div>
                  <div className="text-right"><p className="mb-1 text-[11px] font-semibold uppercase tracking-wide text-muted-foreground">{t("Credit available")}</p><p className="text-sm font-semibold tabular-nums">{money(customer.available_credit)}</p></div>
                </div>
              </li>
            ))}
          </ul>

          <div className="hidden sm:block overflow-x-auto rounded-2xl border bg-card shadow-sm">
            <table className="w-full text-left text-sm whitespace-nowrap">
              <thead className="bg-muted/80 text-xs uppercase tracking-wide text-muted-foreground"><tr className="border-b"><th className="px-4 py-3 text-foreground">{t("Customer")}</th><th className="px-4 py-3">{t("Phone")}</th><th className="px-4 py-3 text-right">{t("Outstanding debt")}</th><th className="px-4 py-3 text-right">{t("Credit limit")}</th><th className="px-4 py-3 text-right">{t("Credit available")}</th><th className="px-4 py-3">{t("Status")}</th></tr></thead>
              <tbody>
                {data.data.map((customer) => (
                  <tr key={customer.id}>
                    <td><div className="flex flex-col"><Link href={`/dashboard/customers/${customer.id}`} className="font-semibold underline decoration-border underline-offset-4 hover:decoration-foreground">{customer.name}</Link><span className="mt-0.5 text-xs text-muted-foreground">{customer.code}</span></div></td>
                    <td>{customer.phone || <span className="text-muted-foreground">—</span>}</td>
                    <td><DebtAmount customer={customer} align="right" t={t} /></td>
                    <td className="text-right tabular-nums">{money(customer.credit_limit)}</td>
                    <td className="text-right font-medium tabular-nums">{money(customer.available_credit)}</td>
                    <td><CustomerStatus status={customer.status} t={t} /></td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {data.data.length === 0 && <div className="rounded-2xl border border-dashed bg-card px-4 py-10 text-center"><UsersRound className="mx-auto size-8 text-muted-foreground/60" aria-hidden /><p className="mt-2 font-medium">{t("No customers match these filters")}</p><p className="mt-1 text-sm text-muted-foreground">{t("Try changing the search or clearing one of the filters.")}</p></div>}
          <Pager meta={data.meta} onPage={(page) => setFilter((current) => ({ ...current, page }))} />
        </>
      )}

      {creating && (
        <Modal title={t("New customer")} onClose={() => setCreating(false)}>
          <ActionForm
            submitLabel={t("Create customer")}
            onSubmit={async (form) => {
              const limit = form.get("credit_limit");
              await api("/customers", {
                method: "POST",
                body: { name: form.get("name"), phone: form.get("phone"), address: form.get("address"), ...(limit ? { credit_limit: limit } : {}) },
              });
              setCreating(false);
              reload();
            }}
          >
            <CustomerFields t={t} />
            {can("customers.manage_credit_limit") && <AmountField label={t("Credit limit")} name="credit_limit" defaultValue="0.00" />}
          </ActionForm>
        </Modal>
      )}
    </div>
  );
}
