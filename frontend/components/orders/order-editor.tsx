"use client";

import { useDeferredValue, useRef, useState } from "react";
import { PackageSearch, Plus, ShoppingCart, Trash2 } from "lucide-react";
import type { RestaurantTable } from "@/components/restaurant/table-board";
import { useAuth } from "@/components/auth-provider";
import { useLanguage } from "@/components/language-provider";
import { ActionForm } from "@/components/ui/action-form";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { SelectField } from "@/components/ui/select-field";
import { api } from "@/lib/api";
import { addQuantity, fromCents, money, multiplyCents, quantity, toCents } from "@/lib/format";
import { useResource } from "@/lib/use-resource";
import type { ApiResource, Paginated } from "@/types/auth";
import type { Customer } from "@/types/customer";
import type { Product } from "@/types/inventory";
import type { Order } from "@/types/order";

interface Line {
  product_id: number;
  name: string;
  unit_id: number;
  quantity: string;
  units: { unit_id: number; symbol: string; price: string }[];
}

interface Props {
  order?: Order;
  presetType?: string;
  presetTable?: number;
  onSaved: (order: Order, thenPay: boolean) => void;
}

export function OrderEditor({ order, presetType, presetTable, onSaved }: Props) {
  const { can } = useAuth();
  const { t } = useLanguage();
  const isKtv = order?.order_type === "ktv_session";
  const chargeLines = order?.items?.filter((item) => item.product_id === null && !item.voided) ?? [];
  const initialLines = (): Line[] =>
    order?.items?.filter((item) => item.product_id !== null && !item.voided).map((item) => ({
      product_id: item.product_id!,
      name: item.description,
      unit_id: item.unit_id!,
      quantity: quantity(item.quantity),
      units: [{ unit_id: item.unit_id!, symbol: item.unit!, price: item.unit_price }],
    })) ?? [];
  const [lines, setLines] = useState(initialLines);
  const [type, setType] = useState(order?.order_type ?? presetType ?? "retail");
  const [tableId, setTableId] = useState<number | null>(order?.restaurant_table_id ?? presetTable ?? null);
  const [customer, setCustomer] = useState<{ id: number; name: string } | null>(
    order?.customer_id ? { id: order.customer_id, name: order.customer ?? "" } : null,
  );
  const [discount, setDiscount] = useState(order?.discount ?? "0");
  const [search, setSearch] = useState("");
  const [scanError, setScanError] = useState<string | null>(null);
  const [customerSearch, setCustomerSearch] = useState("");
  const idempotencyKey = useRef<string | null>(null);
  const thenPay = useRef(false);
  const products = useResource<Paginated<Product>>(`/products?sellable=1&search=${encodeURIComponent(useDeferredValue(search))}`);
  const tables = useResource<ApiResource<RestaurantTable[]>>(type === "dine_in" ? "/restaurant/tables" : null);
  const customers = useResource<Paginated<Customer>>(
    can("customers.view") && customerSearch ? `/customers?search=${encodeURIComponent(customerSearch)}` : null,
  );
  const lineTotal = (line: Line) => multiplyCents(toCents(line.units.find((unit) => unit.unit_id === line.unit_id)!.price), line.quantity);
  const charges = chargeLines.reduce((sum, line) => sum + toCents(line.line_total), 0n);
  const subtotal = lines.reduce((sum, line) => sum + lineTotal(line), charges);
  const isRetail = !isKtv && type === "retail";

  function add(product: Product) {
    const existing = lines.find((line) => line.product_id === product.id && line.unit_id === product.base_unit_id);

    if (existing) {
      setLine(existing, { quantity: addQuantity(existing.quantity, "1") });
      return;
    }

    const units = [
      { unit_id: product.base_unit_id, symbol: product.unit, price: product.selling_price },
      ...product.units.map((pack) => ({
        unit_id: pack.unit_id,
        symbol: pack.symbol,
        price: pack.selling_price ?? fromCents(multiplyCents(toCents(product.selling_price), pack.factor)),
      })),
    ];
    setLines([...lines, { product_id: product.id, name: product.name, unit_id: product.base_unit_id, quantity: "1", units }]);
  }

  function setLine(target: Line, values: Partial<Line>) {
    setLines(lines.map((line) => (line === target ? { ...line, ...values } : line)));
  }

  async function save() {
    idempotencyKey.current ??= crypto.randomUUID();
    const pay = thenPay.current;
    thenPay.current = false;
    const { data } = await api<ApiResource<Order>>(order ? `/orders/${order.id}` : "/orders", {
      method: order ? "PUT" : "POST",
      body: {
        business_area: isKtv ? "ktv" : type === "retail" ? "grocery" : "restaurant",
        order_type: isKtv ? "ktv_session" : type,
        restaurant_table_id: type === "dine_in" ? tableId : null,
        customer_id: customer?.id ?? null,
        discount: discount || "0",
        idempotency_key: idempotencyKey.current,
        items: lines.map((line) => ({ product_id: line.product_id, unit_id: line.unit_id, quantity: line.quantity })),
      },
    });
    // Next.js keeps this page's state, so a new order must start empty next time.
    if (!order) {
      idempotencyKey.current = null;
      setLines([]);
      setCustomer(null);
      setDiscount("0");
      setTableId(presetTable ?? null);
    }
    onSaved(data, pay);
  }

  return (
    <div className={isRetail ? "grid gap-4 xl:grid-cols-[minmax(18rem,0.8fr)_minmax(0,1.6fr)]" : "flex flex-col gap-6 lg:flex-row"}>
      <section className={`rounded-2xl border bg-card p-4 shadow-sm ${isRetail ? "xl:sticky xl:top-4 xl:self-start" : "lg:w-80"}`} aria-label={t("Products")}>
        {isRetail && <div className="mb-3 flex items-center gap-2"><span className="grid size-9 place-items-center rounded-lg bg-emerald-500/10 text-emerald-700 dark:text-emerald-300"><PackageSearch className="size-4" aria-hidden /></span><div><h2 className="text-sm font-semibold">{t("Product catalog")}</h2><p className="text-xs text-muted-foreground">{t("Tap an item to add it to the sale")}</p></div></div>}
        <Input
          type="search"
          placeholder={t("Search products or scan barcode")}
          aria-label={t("Search products")}
          autoFocus
          value={search}
          onChange={(event) => setSearch(event.target.value)}
          onKeyDown={async (event) => {
            // A barcode scanner types the code and ends with Enter.
            if (event.key !== "Enter" || !search.trim()) {
              return;
            }
            event.preventDefault();
            try {
              setScanError(null);
              const { data: exact } = await api<Paginated<Product>>(`/products?sellable=1&barcode=${encodeURIComponent(search.trim())}`);
              const hit = exact[0] ?? (products.data?.data.length === 1 ? products.data.data[0] : null);
              if (hit) {
                add(hit);
                setSearch("");
              } else {
                setScanError(t("No sellable product matches that barcode or search."));
              }
            } catch (caught) {
              setScanError(caught instanceof Error ? caught.message : t("Could not look up that product."));
            }
          }}
        />
        <ul className={`mt-2 flex max-h-[min(65vh,38rem)] flex-col gap-2 overflow-y-auto ${isRetail ? "pr-1" : "gap-1"}`}>
          {products.data?.data.map((product) => (
            <li key={product.id}>
              <button type="button" onClick={() => add(product)} className={`flex w-full items-center justify-between gap-3 rounded-xl border text-left transition hover:border-emerald-500/30 hover:bg-emerald-500/5 ${isRetail ? "min-h-14 px-3 py-2.5" : "rounded-md px-3 py-2 text-sm"}`}>
                <span className="min-w-0"><span className="block truncate text-sm font-medium">{product.name}</span>{isRetail && <span className="mt-0.5 block text-xs text-muted-foreground">{product.sku} · {product.unit}</span>}</span>
                <span className="inline-flex shrink-0 items-center gap-1 whitespace-nowrap text-sm font-semibold tabular-nums">{money(product.selling_price)}{isRetail && <Plus className="size-4 text-emerald-700 dark:text-emerald-300" aria-hidden />}</span>
              </button>
            </li>
          ))}
        </ul>
        {scanError && <p role="alert">{scanError}</p>}
        {products.error && <p role="alert">{products.error.message}</p>}
        {products.data?.data.length === 0 && <p className="mt-2 text-sm text-muted-foreground">{t("No products to sell.")}</p>}
      </section>
      <section className="min-w-0 rounded-2xl border bg-card p-4 shadow-sm sm:p-5">
        <ActionForm submitLabel="Save order" onSubmit={save}>
          {isRetail && <div className="mb-1 flex flex-wrap items-center gap-3 border-b pb-3"><span className="grid size-9 place-items-center rounded-lg bg-primary/10 text-primary"><ShoppingCart className="size-4" aria-hidden /></span><div className="mr-auto"><h2 className="font-semibold">{t("Current sale")}</h2><p className="text-xs text-muted-foreground">{lines.length} {t("items in basket")}</p></div>{lines.length > 0 && <Button type="button" variant="outline" className="h-8 rounded-lg px-2.5 text-xs" onClick={() => setLines([])}><Trash2 className="size-3.5" aria-hidden />{t("Clear basket")}</Button>}</div>}
          <div className="flex flex-wrap gap-3">
            {!isKtv && (
              <SelectField label="Order type" value={type} onChange={(event) => setType(event.target.value as Order["order_type"])}>
                <option value="retail">Grocery sale</option>
                <option value="dine_in">Restaurant dine-in</option>
                <option value="takeaway">Restaurant takeaway</option>
              </SelectField>
            )}
            {type === "dine_in" && (
              <SelectField label="Table" required value={tableId ?? ""} onChange={(event) => setTableId(Number(event.target.value) || null)}>
                <option value="">Choose a table</option>
                {tables.data?.data
                  .filter((table) => table.is_active)
                  .map((table) => (
                    <option key={table.id} value={table.id}>
                      {table.label}
                      {table.seats ? ` (${table.seats} seats)` : ""}
                    </option>
                  ))}
              </SelectField>
            )}
          </div>
          {can("customers.view") && (
            <div className="text-sm">
              <p className="font-medium">{t("Customer (needed for credit)")}</p>
              {customer ? (
                <p className="flex items-center gap-2">
                  {customer.name}
                  <Button type="button" variant="outline" onClick={() => setCustomer(null)}>
                    {t("Remove")}
                  </Button>
                </p>
              ) : (
                <>
                  <Input type="search" placeholder={t("Search name or phone (optional)")} aria-label={t("Search customer")} value={customerSearch} onChange={(event) => setCustomerSearch(event.target.value)} />
                  {customerSearch &&
                    customers.data?.data.slice(0, 5).map((found) => (
                      <button
                        key={found.id}
                        type="button"
                        className="block w-full border-b px-2 py-1 text-left hover:bg-muted"
                        onClick={() => {
                          setCustomer(found);
                          setCustomerSearch("");
                        }}
                      >
                        {found.name} · {found.phone} · {t("owes")} {money(found.debt_balance)}
                      </button>
                    ))}
                </>
              )}
            </div>
          )}
          <ul className={`border-y ${isRetail ? "mt-2" : ""}`}>
            {chargeLines.map((line, index) => (
              <li key={`charge-${index}`} className="flex justify-between gap-2 border-b py-2 text-sm text-muted-foreground">
                <span>{line.description}</span>
                <span>{money(line.line_total)}</span>
              </li>
            ))}
            {lines.map((line) => (
              <li key={`${line.product_id}-${line.unit_id}`} className={`flex flex-wrap items-center gap-2 border-b text-sm last:border-0 ${isRetail ? "py-3" : "py-2"}`}>
                <span className="min-w-32 flex-1 font-medium">{line.name}</span>
                  <Input aria-label={t(`Quantity of ${line.name}`)} inputMode="decimal" required value={line.quantity} onChange={(event) => setLine(line, { quantity: event.target.value })} className="w-20" />
                <select
                  aria-label={t(`Unit of ${line.name}`)}
                  value={line.unit_id}
                  onChange={(event) => setLine(line, { unit_id: Number(event.target.value) })}
                  className="h-9 rounded-md border bg-background px-1"
                >
                  {line.units.map((unit) => (
                    <option key={unit.unit_id} value={unit.unit_id}>
                      {unit.symbol}
                    </option>
                  ))}
                </select>
                <span className="w-24 text-right">{money(fromCents(lineTotal(line)))}</span>
                <Button type="button" variant="outline" onClick={() => setLines(lines.filter((other) => other !== line))}>
                  {t("Remove")}
                </Button>
              </li>
            ))}
            {lines.length === 0 && <li className="py-4 text-sm text-muted-foreground">{t("Choose products to add them.")}</li>}
          </ul>
          {can("orders.discount") && (
            <label className="flex items-center justify-end gap-2 text-sm font-medium">
              {t("Discount (RM)")}
              <Input inputMode="decimal" value={discount} onChange={(event) => setDiscount(event.target.value)} className="w-28" />
            </label>
          )}
          <dl className={`ml-auto text-sm ${isRetail ? "w-full max-w-sm rounded-xl bg-muted/50 p-4" : "w-56"}`}>
            <div className="flex justify-between">
              <dt>{t("Subtotal")}</dt>
              <dd>{money(fromCents(subtotal))}</dd>
            </div>
            <div className="flex justify-between">
              <dt>{t("Tax")}</dt>
              <dd>{money("0.00")}</dd>
            </div>
            <div className={`flex justify-between font-semibold ${isRetail ? "mt-2 border-t pt-3 text-lg" : "text-base"}`}>
              <dt>{t("Total")}</dt>
              <dd>{money(fromCents(subtotal - toCents(discount)))}</dd>
            </div>
          </dl>
          {can("payments.create") && !order?.ktv_session_open && (
            <Button type="submit" variant="outline" className="self-end" disabled={lines.length === 0} onClick={() => (thenPay.current = true)}>
              {t("Save and take payment")}
            </Button>
          )}
        </ActionForm>
      </section>
    </div>
  );
}
