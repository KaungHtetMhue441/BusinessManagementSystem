"use client";

import { useDeferredValue, useState } from "react";
import { useAuth } from "@/components/auth-provider";
import { useLanguage } from "@/components/language-provider";
import { Forbidden } from "@/components/forbidden";
import { Input } from "@/components/ui/input";
import { API_URL } from "@/lib/api";
import { dateTime, money, quantity } from "@/lib/format";
import { useResource } from "@/lib/use-resource";
import type { CustomerPage } from "@/types/customer";
import type { CustomerStatement, DailySales, DebtAging, ProductSales, PurchasesReport, StockMovements, StockValuation, SupplierPayments } from "@/types/report";

function ExportLink({ path, enabled }: { path: string; enabled: boolean }) {
  const { t } = useLanguage();
  if (!enabled) {
    return null;
  }

  const href = `${API_URL}/api/v1${path}${path.includes("?") ? "&" : "?"}export=1`;

  return (
    <span className="flex gap-2">
      {["CSV", "PDF"].map((format) => (
        <a key={format} href={`${href}&format=${format.toLowerCase()}`} className="inline-flex items-center rounded-lg border px-3 py-1.5 text-sm font-medium hover:bg-accent">
          {t(`Export ${format}`)}
        </a>
      ))}
    </span>
  );
}

function Stat({ label, value }: { label: string; value: string | number }) {
  const { t } = useLanguage();
  return (
    <div className="rounded-xl border bg-muted/30 p-4">
      <dt className="text-sm text-muted-foreground">{t(label)}</dt>
      <dd className="text-lg font-semibold">{value}</dd>
    </div>
  );
}

function RangePicker({ from, to, onChange }: { from: string; to: string; onChange: (from: string, to: string) => void }) {
  const { t } = useLanguage();
  return (
    <span className="flex items-center gap-2">
      <Input
        type="date"
        aria-label={t("From")}
        value={from}
        onChange={(event) => {
          const next = event.target.value;
          onChange(next, next && to && next > to ? next : to);
        }}
        className="w-40"
      />
      <span className="text-muted-foreground">{t("to")}</span>
      <Input
        type="date"
        aria-label={t("To")}
        value={to}
        onChange={(event) => {
          const next = event.target.value;
          onChange(next && from && next < from ? next : from, next);
        }}
        className="w-40"
      />
    </span>
  );
}

function DailySalesSection({ enabled, canExport }: { enabled: boolean; canExport: boolean }) {
  const { t } = useLanguage();
  const [date, setDate] = useState("");
  const { data, error } = useResource<{ data: DailySales }>(enabled ? `/reports/daily-sales?date=${date}` : null);
  const report = data?.data;

  return (
    <section className="mb-8 rounded-2xl border bg-card p-4 shadow-sm sm:p-5">
      <div className="mb-3 flex flex-wrap items-center gap-3">
        <h2 className="mr-auto text-lg font-semibold">{t("Daily sales")}</h2>
        <Input type="date" aria-label={t("Date")} value={date || (report?.date ?? "")} onChange={(event) => setDate(event.target.value)} className="w-44" />
        <ExportLink path={`/reports/daily-sales?date=${date}`} enabled={canExport} />
      </div>
      {error && <p role="alert">{error.message}</p>}
      {!report ? (
        !error && <p role="status" className="text-muted-foreground">{t("Loading…")}</p>
      ) : (
        <>
          <dl className="mb-3 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
            <Stat label="Orders" value={report.sales.orders} />
            <Stat label="Gross" value={money(report.sales.gross)} />
            <Stat label="Discount" value={money(report.sales.discount)} />
            <Stat label="Net sales" value={money(report.sales.net)} />
            <Stat label="Paid" value={money(report.sales.paid)} />
            <Stat label="On credit" value={money(report.sales.credit)} />
          </dl>
          <div className="grid gap-3 lg:grid-cols-3">
            <div className="rounded-xl border bg-muted/30 p-4">
              <h3 className="mb-2 text-sm font-medium text-muted-foreground">{t("By area")}</h3>
              {Object.entries(report.by_area).map(([area, row]) => (
                <p key={area} className="flex justify-between py-0.5 text-sm">
                  <span className="capitalize">{t(area.replace("_", " "))} · {row.orders} {t("orders")}</span>
                  <span>{money(row.net)}</span>
                </p>
              ))}
              {Object.keys(report.by_area).length === 0 && <p className="text-sm text-muted-foreground">{t("No sales.")}</p>}
            </div>
            <div className="rounded-xl border bg-muted/30 p-4">
              <h3 className="mb-2 text-sm font-medium text-muted-foreground">{t("Collected (in)")}</h3>
              {Object.entries(report.collected).map(([method, total]) => (
                <p key={method} className="flex justify-between py-0.5 text-sm"><span>{method}</span><span>{money(total)}</span></p>
              ))}
              {Object.keys(report.collected).length === 0 && <p className="text-sm text-muted-foreground">{t("None.")}</p>}
            </div>
            <div className="rounded-xl border bg-muted/30 p-4">
              <h3 className="mb-2 text-sm font-medium text-muted-foreground">{t("Paid out · voids")}</h3>
              {Object.entries(report.paid_out).map(([purpose, total]) => (
                <p key={purpose} className="flex justify-between py-0.5 text-sm"><span className="capitalize">{purpose.replace("_", " ")}</span><span>{money(total)}</span></p>
              ))}
              <p className="flex justify-between py-0.5 text-sm">
                <span>{t("Voided orders")}</span><span>{report.sales.voided} ({money(report.sales.voided_total)})</span>
              </p>
              <p className="flex justify-between py-0.5 text-sm"><span>{t("Cancelled orders")}</span><span>{report.sales.cancelled}</span></p>
            </div>
          </div>
        </>
      )}
    </section>
  );
}

function ProductSalesSection({ enabled, canExport }: { enabled: boolean; canExport: boolean }) {
  const { t } = useLanguage();
  const [range, setRange] = useState({ from: "", to: "" });
  const { data, error } = useResource<{ data: ProductSales }>(
    enabled ? `/reports/product-sales?from=${range.from}&to=${range.to}` : null,
  );
  const report = data?.data;
  const showMargin = report?.lines.some((line) => line.margin !== undefined) ?? false;

  return (
    <section className="mb-8 rounded-2xl border bg-card p-4 shadow-sm sm:p-5">
      <div className="mb-3 flex flex-wrap items-center gap-3">
        <h2 className="mr-auto text-lg font-semibold">{t("Product sales")}</h2>
        <RangePicker from={range.from} to={range.to} onChange={(from, to) => setRange({ from, to })} />
        <ExportLink path={`/reports/product-sales?from=${range.from}&to=${range.to}`} enabled={canExport} />
      </div>
      {error && <p role="alert">{error.message}</p>}
      {!report ? (
        !error && <p role="status" className="text-muted-foreground">{t("Loading…")}</p>
      ) : (
        <>
          <p className="mb-2 text-sm text-muted-foreground">
            {report.from} {t("to")} {report.to} · {t("revenue")} {money(report.revenue)}
            {Object.keys(report.charges).length > 0 &&
              ` · ${t("charges")}: ${Object.entries(report.charges).map(([type, total]) => `${t(type.replace("_", " "))} ${money(total)}`).join(", ")}`}
          </p>
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm whitespace-nowrap">
              <thead>
                <tr className="border-b">
                  <th>{t("Product")}</th>
                  <th>SKU</th>
                  <th className="text-right">{t("Qty")}</th>
                  <th className="text-right">{t("Revenue")}</th>
                  {showMargin && <th className="text-right">{t("Cost")}</th>}
                  {showMargin && <th className="text-right">{t("Margin")}</th>}
                </tr>
              </thead>
              <tbody>
                {report.lines.map((line, index) => (
                  <tr key={index} className="border-b">
                    <td className="py-2 pr-4">{line.product}</td>
                    <td className="pr-4">{line.sku ?? "—"}</td>
                    <td className="pr-4 text-right">{quantity(line.qty)}</td>
                    <td className="pr-4 text-right">{money(line.revenue)}</td>
                    {showMargin && <td className="pr-4 text-right">{line.cost !== undefined ? money(line.cost) : "—"}</td>}
                    {showMargin && <td className="text-right">{line.margin !== undefined ? money(line.margin) : "—"}</td>}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {report.lines.length === 0 && <p className="py-3 text-muted-foreground">{t("No product sales in this range.")}</p>}
        </>
      )}
    </section>
  );
}

function DebtAgingSection({ enabled, canExport }: { enabled: boolean; canExport: boolean }) {
  const { t } = useLanguage();
  const { data, error } = useResource<{ data: DebtAging }>(enabled ? "/reports/debt-aging" : null);
  const report = data?.data;

  return (
    <section className="mb-8 rounded-2xl border bg-card p-4 shadow-sm sm:p-5">
      <div className="mb-3 flex items-center gap-3">
        <h2 className="mr-auto text-lg font-semibold">{t("Debt aging")}</h2>
        {report && <p className="font-semibold">{money(report.total)} outstanding</p>}
        <ExportLink path="/reports/debt-aging" enabled={canExport} />
      </div>
      {error && <p role="alert">{error.message}</p>}
      {!report ? (
        !error && <p role="status" className="text-muted-foreground">{t("Loading…")}</p>
      ) : (
        <div className="overflow-x-auto">
          <table className="w-full text-left text-sm whitespace-nowrap">
            <thead>
              <tr className="border-b">
                <th>{t("Customer")}</th>
                <th className="pr-4 text-right">0–30 days</th>
                <th className="pr-4 text-right">31–60</th>
                <th className="pr-4 text-right">61–90</th>
                <th className="pr-4 text-right">90+</th>
                <th className="text-right">{t("Total")}</th>
              </tr>
            </thead>
            <tbody>
              {report.customers.map((row, index) => (
                <tr key={index} className="border-b">
                  <td className="py-2 pr-4">{row.customer}{row.code ? ` (${row.code})` : ""}</td>
                  <td className="pr-4 text-right">{money(row.buckets["0-30"])}</td>
                  <td className="pr-4 text-right">{money(row.buckets["31-60"])}</td>
                  <td className="pr-4 text-right">{money(row.buckets["61-90"])}</td>
                  <td className="pr-4 text-right">{money(row.buckets["90+"])}</td>
                  <td className="text-right font-medium">{money(row.total)}</td>
                </tr>
              ))}
            </tbody>
          </table>
          {report.customers.length === 0 && <p className="py-3 text-muted-foreground">{t("No outstanding debts.")}</p>}
        </div>
      )}
    </section>
  );
}

function StockValuationSection({ enabled, canExport }: { enabled: boolean; canExport: boolean }) {
  const { t } = useLanguage();
  const { data, error } = useResource<{ data: StockValuation }>(enabled ? "/reports/stock-valuation" : null);
  const report = data?.data;

  return (
    <section className="mb-8 rounded-2xl border bg-card p-4 shadow-sm sm:p-5">
      <div className="mb-3 flex items-center gap-3">
        <h2 className="mr-auto text-lg font-semibold">{t("Stock valuation")}</h2>
        {report?.total_value !== undefined && <p className="font-semibold">{money(report.total_value)} on hand</p>}
        <ExportLink path="/reports/stock-valuation" enabled={canExport} />
      </div>
      {error && <p role="alert">{error.message}</p>}
      {!report ? (
        !error && <p role="status" className="text-muted-foreground">{t("Loading…")}</p>
      ) : (
        <div className="overflow-x-auto">
          <table className="w-full text-left text-sm whitespace-nowrap">
            <thead>
              <tr className="border-b">
                <th>{t("Product")}</th>
                <th>{t("Type")}</th>
                <th className="text-right">{t("Qty")}</th>
                {report.lines[0]?.average_cost !== undefined && <th className="text-right">{t("Average cost")}</th>}
                {report.lines[0]?.total_value !== undefined && <th className="text-right">{t("Value")}</th>}
              </tr>
            </thead>
            <tbody>
              {report.lines.map((line, index) => (
                <tr key={index} className="border-b">
                  <td className="py-2 pr-4">{line.product}{line.sku ? ` (${line.sku})` : ""}</td>
                  <td className="pr-4 capitalize">{line.type?.replace("_", " ") ?? "—"}</td>
                  <td className="pr-4 text-right">{quantity(line.quantity)}</td>
                  {line.average_cost !== undefined && <td className="pr-4 text-right">{money(line.average_cost)}</td>}
                  {line.total_value !== undefined && <td className="text-right">{money(line.total_value)}</td>}
                </tr>
              ))}
            </tbody>
          </table>
          {report.lines.length === 0 && <p className="py-3 text-muted-foreground">{t("No stock on hand.")}</p>}
        </div>
      )}
    </section>
  );
}

function StockMovementsSection({ enabled, canExport }: { enabled: boolean; canExport: boolean }) {
  const { t } = useLanguage();
  const [range, setRange] = useState({ from: "", to: "" });
  const { data, error } = useResource<{ data: StockMovements }>(
    enabled ? `/reports/stock-movements?from=${range.from}&to=${range.to}` : null,
  );
  const report = data?.data;

  return (
    <section className="mb-8 rounded-2xl border bg-card p-4 shadow-sm sm:p-5">
      <div className="mb-3 flex flex-wrap items-center gap-3">
        <h2 className="mr-auto text-lg font-semibold">{t("Stock movements")}</h2>
        <RangePicker from={range.from} to={range.to} onChange={(from, to) => setRange({ from, to })} />
        <ExportLink path={`/reports/stock-movements?from=${range.from}&to=${range.to}`} enabled={canExport} />
      </div>
      {error && <p role="alert">{error.message}</p>}
      {!report ? (
        !error && <p role="status" className="text-muted-foreground">{t("Loading…")}</p>
      ) : (
        <>
          <p className="mb-2 text-sm text-muted-foreground">
            {report.from} to {report.to} · in {quantity(report.in)} · out {quantity(report.out)}
            {report.lines.length >= 500 && " · showing latest 500 lines"}
          </p>
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm whitespace-nowrap">
              <thead>
                <tr className="border-b">
                  <th>{t("Time")}</th>
                  <th>{t("Product")}</th>
                  <th>{t("Type")}</th>
                  <th className="text-right">{t("Qty")}</th>
                  {report.lines[0]?.total_cost !== undefined && <th className="text-right">{t("Cost")}</th>}
                  <th className="text-right">{t("After")}</th>
                  <th>{t("By")}</th>
                </tr>
              </thead>
              <tbody>
                {report.lines.map((line, index) => (
                  <tr key={index} className="border-b">
                    <td className="py-2 pr-4">{dateTime(line.at)}</td>
                    <td className="pr-4">{line.product ?? "—"}</td>
                    <td className="pr-4 capitalize">{line.type.replace("_", " ")}</td>
                    <td className="pr-4 text-right">{quantity(line.quantity)}</td>
                    {line.total_cost !== undefined && <td className="pr-4 text-right">{money(line.total_cost)}</td>}
                    <td className="pr-4 text-right">{quantity(line.quantity_after)}</td>
                    <td>{line.by ?? "—"}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {report.lines.length === 0 && <p className="py-3 text-muted-foreground">{t("No movements in this range.")}</p>}
        </>
      )}
    </section>
  );
}

function PurchasesSection({ enabled, canExport }: { enabled: boolean; canExport: boolean }) {
  const { t } = useLanguage();
  const [range, setRange] = useState({ from: "", to: "" });
  const { data, error } = useResource<{ data: PurchasesReport }>(
    enabled ? `/reports/purchases?from=${range.from}&to=${range.to}` : null,
  );
  const report = data?.data;

  return (
    <section className="mb-8 rounded-2xl border bg-card p-4 shadow-sm sm:p-5">
      <div className="mb-3 flex flex-wrap items-center gap-3">
        <h2 className="mr-auto text-lg font-semibold">{t("Purchases by supplier")}</h2>
        <RangePicker from={range.from} to={range.to} onChange={(from, to) => setRange({ from, to })} />
        <ExportLink path={`/reports/purchases?from=${range.from}&to=${range.to}`} enabled={canExport} />
      </div>
      {error && <p role="alert">{error.message}</p>}
      {!report ? (
        !error && <p role="status" className="text-muted-foreground">{t("Loading…")}</p>
      ) : (
        <div className="overflow-x-auto">
          <table className="w-full text-left text-sm whitespace-nowrap">
            <thead>
              <tr className="border-b">
                <th>{t("Supplier")}</th>
                <th className="text-right">{t("Documents")}</th>
                <th className="text-right">{t("Total")}</th>
                <th className="text-right">{t("Returned")}</th>
                <th className="text-right">{t("Paid")}</th>
                <th className="text-right">{t("Owed")}</th>
              </tr>
            </thead>
            <tbody>
              {report.lines.map((line, index) => (
                <tr key={index} className="border-b">
                  <td className="py-2 pr-4">{line.supplier}</td>
                  <td className="pr-4 text-right">{line.documents}</td>
                  <td className="pr-4 text-right">{money(line.total)}</td>
                  <td className="pr-4 text-right">{money(line.returned)}</td>
                  <td className="pr-4 text-right">{money(line.paid)}</td>
                  <td className="text-right">{money(line.owed)}</td>
                </tr>
              ))}
            </tbody>
          </table>
          {report.lines.length === 0 && <p className="py-3 text-muted-foreground">{t("No purchases in this range.")}</p>}
        </div>
      )}
    </section>
  );
}

function CustomerStatementSection({ enabled, canExport, canSeeCustomers }: { enabled: boolean; canExport: boolean; canSeeCustomers: boolean }) {
  const { t } = useLanguage();
  const [range, setRange] = useState({ from: "", to: "" });
  const [customerId, setCustomerId] = useState("");
  const [customerSearch, setCustomerSearch] = useState("");
  const deferredSearch = useDeferredValue(customerSearch);
  const { data: customers } = useResource<CustomerPage>(
    enabled && canSeeCustomers ? `/customers?search=${encodeURIComponent(deferredSearch)}` : null,
  );
  const { data, error } = useResource<{ data: CustomerStatement }>(
    enabled && customerId ? `/reports/customer-statement?customer_id=${customerId}&from=${range.from}&to=${range.to}` : null,
  );
  const report = data?.data;

  return (
    <section className="mb-8 rounded-2xl border bg-card p-4 shadow-sm sm:p-5">
      <div className="mb-3 flex flex-wrap items-center gap-3">
        <h2 className="mr-auto text-lg font-semibold">{t("Customer statement")}</h2>
        <Input
          type="search"
          placeholder={t("Find a customer")}
          aria-label={t("Find a customer")}
          value={customerSearch}
          onChange={(event) => setCustomerSearch(event.target.value)}
          className="w-40"
        />
        <select aria-label={t("Customer")} value={customerId} onChange={(event) => setCustomerId(event.target.value)} className="h-9 rounded-lg border bg-background px-3 text-sm">
          <option value="">{t("Choose a customer…")}</option>
          {customers?.data.map((customer) => (
            <option key={customer.id} value={customer.id}>{customer.name} ({customer.code})</option>
          ))}
        </select>
        <RangePicker from={range.from} to={range.to} onChange={(from, to) => setRange({ from, to })} />
        <ExportLink path={`/reports/customer-statement?customer_id=${customerId}&from=${range.from}&to=${range.to}`} enabled={canExport && !!customerId} />
      </div>
      {error && <p role="alert">{error.message}</p>}
      {!customerId ? (
        <p className="text-muted-foreground">{t("Pick a customer to see their full ledger.")}</p>
      ) : !report ? (
        !error && <p role="status" className="text-muted-foreground">{t("Loading…")}</p>
      ) : (
        <>
          <p className="mb-2 text-sm text-muted-foreground">
            {report.customer.name} · {report.from} to {report.to} · opening {money(report.opening)} → closing <strong>{money(report.closing)}</strong>
          </p>
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm whitespace-nowrap">
              <thead>
                <tr className="border-b">
                  <th>{t("Time")}</th>
                  <th>{t("Type")}</th>
                  <th>{t("Method")}</th>
                  <th className="text-right">{t("Amount")}</th>
                  <th className="text-right">{t("Balance")}</th>
                  <th>{t("By")}</th>
                </tr>
              </thead>
              <tbody>
                {report.rows.map((row, index) => (
                  <tr key={index} className="border-b">
                    <td className="py-2 pr-4">{dateTime(row.at)}</td>
                    <td className="pr-4 capitalize">{row.type.replace("_", " ")}</td>
                    <td className="pr-4">{row.method ?? "—"}</td>
                    <td className="pr-4 text-right">{money(row.amount)}</td>
                    <td className="pr-4 text-right">{money(row.balance)}</td>
                    <td>{row.by ?? "—"}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {report.rows.length === 0 && <p className="py-3 text-muted-foreground">{t("No transactions in this range.")}</p>}
        </>
      )}
    </section>
  );
}

function SupplierPaymentsSection({ enabled, canExport }: { enabled: boolean; canExport: boolean }) {
  const { t } = useLanguage();
  const [range, setRange] = useState({ from: "", to: "" });
  const { data, error } = useResource<{ data: SupplierPayments }>(
    enabled ? `/reports/supplier-payments?from=${range.from}&to=${range.to}` : null,
  );
  const report = data?.data;

  return (
    <section className="mb-8 rounded-2xl border bg-card p-4 shadow-sm sm:p-5">
      <div className="mb-3 flex flex-wrap items-center gap-3">
        <h2 className="mr-auto text-lg font-semibold">{t("Supplier payments")}</h2>
        {report && <p className="font-semibold">{money(report.total_out)} paid</p>}
        <RangePicker from={range.from} to={range.to} onChange={(from, to) => setRange({ from, to })} />
        <ExportLink path={`/reports/supplier-payments?from=${range.from}&to=${range.to}`} enabled={canExport} />
      </div>
      {error && <p role="alert">{error.message}</p>}
      {!report ? (
        !error && <p role="status" className="text-muted-foreground">{t("Loading…")}</p>
      ) : (
        <div className="overflow-x-auto">
          <table className="w-full text-left text-sm whitespace-nowrap">
            <thead>
              <tr className="border-b">
                <th>{t("Time")}</th>
                <th>{t("Number")}</th>
                <th>{t("Supplier")}</th>
                <th>{t("Purchase")}</th>
                <th>{t("Method")}</th>
                <th className="text-right">{t("Amount")}</th>
                <th>{t("By")}</th>
              </tr>
            </thead>
            <tbody>
              {report.lines.map((line, index) => (
                <tr key={index} className="border-b">
                  <td className="py-2 pr-4">{dateTime(line.at)}</td>
                  <td className="pr-4">{line.number}</td>
                  <td className="pr-4">{line.supplier}</td>
                  <td className="pr-4">{line.purchase ?? "—"}</td>
                  <td className="pr-4">{line.method}</td>
                  <td className="pr-4 text-right">{money(line.direction === "out" ? `-${line.amount}` : line.amount)}</td>
                  <td>{line.by ?? "—"}</td>
                </tr>
              ))}
            </tbody>
          </table>
          {report.lines.length === 0 && <p className="py-3 text-muted-foreground">{t("No supplier payments in this range.")}</p>}
        </div>
      )}
    </section>
  );
}

export function ReportScreen() {
  const { can } = useAuth();
  const { t } = useLanguage();
  const allowed = can("reports.view");
  const canExport = can("reports.export");
  const canSeeCustomers = can("customers.view");

  if (!allowed) {
    return <Forbidden />;
  }

  return (
    <>
      <h1 className="mb-4 text-2xl font-semibold tracking-tight">{t("Reports")}</h1>
      <DailySalesSection enabled={allowed} canExport={canExport} />
      <ProductSalesSection enabled={allowed} canExport={canExport} />
      <DebtAgingSection enabled={allowed} canExport={canExport} />
      <StockValuationSection enabled={allowed} canExport={canExport} />
      <StockMovementsSection enabled={allowed} canExport={canExport} />
      <PurchasesSection enabled={allowed} canExport={canExport} />
      <SupplierPaymentsSection enabled={allowed} canExport={canExport} />
      <CustomerStatementSection enabled={allowed} canExport={canExport} canSeeCustomers={canSeeCustomers} />
    </>
  );
}
