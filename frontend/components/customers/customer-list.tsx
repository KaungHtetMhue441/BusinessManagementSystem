"use client";

import Link from "next/link";
import { useState, type FormEvent } from "react";
import { useAuth } from "@/components/auth-provider";
import { AmountField, CustomerFields } from "@/components/customers/customer-fields";
import { Forbidden } from "@/components/forbidden";
import { ActionForm } from "@/components/ui/action-form";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Modal } from "@/components/ui/modal";
import { Pager } from "@/components/ui/pager";
import { api } from "@/lib/api";
import { money } from "@/lib/format";
import { useResource } from "@/lib/use-resource";
import type { CustomerPage } from "@/types/customer";

export function CustomerList() {
  const { can } = useAuth();
  const allowed = can("customers.view");
  const [filter, setFilter] = useState({ search: "", owing: false, page: 1 });
  const [creating, setCreating] = useState(false);
  const query = new URLSearchParams({ page: String(filter.page), search: filter.search, owing: filter.owing ? "1" : "0" });
  const { data, error, reload } = useResource<CustomerPage>(allowed ? `/customers?${query}` : null);

  if (!allowed || error?.status === 403) {
    return <Forbidden />;
  }

  function handleSearch(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setFilter({ ...filter, search: String(new FormData(event.currentTarget).get("search")), page: 1 });
  }

  return (
    <>
      <div className="mb-4 flex flex-wrap items-center gap-3">
        <h1 className="text-xl font-semibold">Customers</h1>
        <form role="search" onSubmit={handleSearch} className="ml-auto flex gap-2">
          <Input name="search" type="search" placeholder="Name, phone or code" aria-label="Search customers" className="w-52" />
          <Button type="submit" variant="outline">
            Search
          </Button>
        </form>
        {can("customers.create") && <Button onClick={() => setCreating(true)}>New customer</Button>}
      </div>
      <div className="mb-3 flex flex-wrap items-center justify-between gap-3 text-sm">
        <label className="flex items-center gap-2">
          <input type="checkbox" checked={filter.owing} onChange={(event) => setFilter({ ...filter, owing: event.target.checked, page: 1 })} />
          Only customers who owe
        </label>
        {data && (
          <p>
            Total outstanding debt: <strong>{money(data.total_debt)}</strong>
          </p>
        )}
      </div>
      {error && (
        <div role="alert" className="mb-3 flex items-center gap-3">
          <p>{error.message}</p>
          <Button onClick={reload}>Try again</Button>
        </div>
      )}
      {!data ? (
        !error && <p role="status">Loading customers…</p>
      ) : (
        <>
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm whitespace-nowrap">
              <thead>
                <tr className="border-b">
                  <th className="py-2 pr-4">Code</th>
                  <th className="pr-4">Name</th>
                  <th className="pr-4">Phone</th>
                  <th className="pr-4 text-right">Debt</th>
                  <th className="pr-4 text-right">Credit limit</th>
                  <th>Status</th>
                </tr>
              </thead>
              <tbody>
                {data.data.map((customer) => (
                  <tr key={customer.id} className="border-b">
                    <td className="py-2 pr-4">{customer.code}</td>
                    <td className="pr-4">
                      <Link href={`/dashboard/customers/${customer.id}`} className="font-medium underline">
                        {customer.name}
                      </Link>
                    </td>
                    <td className="pr-4">{customer.phone}</td>
                    <td className="pr-4 text-right">{money(customer.debt_balance)}</td>
                    <td className="pr-4 text-right">{money(customer.credit_limit)}</td>
                    <td className="capitalize">{customer.status}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {data.data.length === 0 && <p className="py-4 text-muted-foreground">No customers found.</p>}
          <Pager meta={data.meta} onPage={(page) => setFilter({ ...filter, page })} />
        </>
      )}
      {creating && (
        <Modal title="New customer" onClose={() => setCreating(false)}>
          <ActionForm
            submitLabel="Create customer"
            onSubmit={async (form) => {
              const limit = form.get("credit_limit");
              await api("/customers", {
                method: "POST",
                body: {
                  name: form.get("name"),
                  phone: form.get("phone"),
                  address: form.get("address"),
                  ...(limit ? { credit_limit: limit } : {}),
                },
              });
              setCreating(false);
              reload();
            }}
          >
            <CustomerFields />
            {can("customers.manage_credit_limit") && <AmountField label="Credit limit" name="credit_limit" defaultValue="0.00" />}
          </ActionForm>
        </Modal>
      )}
    </>
  );
}
