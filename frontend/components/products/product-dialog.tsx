"use client";

import { useState } from "react";
import { useAuth } from "@/components/auth-provider";
import { useLanguage } from "@/components/language-provider";
import { AmountField } from "@/components/customers/customer-fields";
import { ActionForm } from "@/components/ui/action-form";
import { Button } from "@/components/ui/button";
import { Field } from "@/components/ui/field";
import { Input } from "@/components/ui/input";
import { Modal } from "@/components/ui/modal";
import { SelectField } from "@/components/ui/select-field";
import { api } from "@/lib/api";
import { dateTime, money } from "@/lib/format";
import { useResource } from "@/lib/use-resource";
import type { ApiResource } from "@/types/auth";
import type { Category, Product, Unit } from "@/types/inventory";

interface Props {
  product?: Product;
  categories: Category[];
  units: Unit[];
  onSaved: () => void;
  onClose: () => void;
}

interface Price {
  id: number;
  type: "purchase" | "selling";
  price: string;
  unit: string;
  by: string;
  at: string;
}

export function ProductDialog({ product, categories, units, onSaved, onClose }: Props) {
  const { can } = useAuth();
  const { t } = useLanguage();
  const [packs, setPacks] = useState(
    () => product?.units.map((pack, key) => ({ key, unit_id: String(pack.unit_id), factor: pack.factor, price: pack.selling_price ?? "" })) ?? [],
  );
  const history = useResource<ApiResource<Price[]>>(product && can("inventory.view") ? `/products/${product.id}/prices` : null);
  const canSave = can(product ? "products.update" : "products.create");

  function setPack(key: number, field: "unit_id" | "factor" | "price", value: string) {
    setPacks(packs.map((pack) => (pack.key === key ? { ...pack, [field]: value } : pack)));
  }

  async function archive() {
    if (product && window.confirm(t(`Archive ${product.name}?`))) {
      await api(`/products/${product.id}`, { method: "DELETE" });
      onSaved();
      onClose();
    }
  }

  return (
    <Modal title={product ? product.name : "New product"} onClose={onClose}>
      {canSave && (
        <ActionForm
          submitLabel="Save product"
          onSubmit={async (form) => {
            await api(product ? `/products/${product.id}` : "/products", {
              method: product ? "PUT" : "POST",
              body: {
                name: form.get("name"),
                sku: form.get("sku"),
                barcode: form.get("barcode") || null,
                category_id: Number(form.get("category_id")),
                base_unit_id: Number(form.get("base_unit_id")),
                type: form.get("type"),
                selling_price: form.get("selling_price") ?? product?.selling_price ?? "0",
                is_active: form.get("is_active") === "on",
                units: packs.map((pack) => ({ unit_id: Number(pack.unit_id), factor: pack.factor, selling_price: pack.price || null })),
              },
            });
            onSaved();
            onClose();
          }}
        >
          <div className="grid gap-x-5 gap-y-4 sm:grid-cols-2">
          <Field label="Name" name="name" defaultValue={product?.name} required />
          <Field label={t("SKU (your item code)")} name="sku" defaultValue={product?.sku} required />
          <Field label="Barcode (optional)" name="barcode" defaultValue={product?.barcode ?? ""} />
          <SelectField label="Type" name="type" defaultValue={product?.type ?? "goods"}>
            <option value="goods">Goods (stock is deducted when sold)</option>
            <option value="raw_material">Raw material (used manually)</option>
            <option value="menu_item">Menu item (no stock)</option>
          </SelectField>
          <SelectField label="Category" name="category_id" defaultValue={product?.category_id} required>
            {categories.map((category) => (
              <option key={category.id} value={category.id}>
                {category.name} ({category.business_area})
              </option>
            ))}
          </SelectField>
          <SelectField label="Base unit" name="base_unit_id" defaultValue={product?.base_unit_id}>
            {units.map((unit) => (
              <option key={unit.id} value={unit.id}>
                {unit.name}
              </option>
            ))}
          </SelectField>
          {can("products.manage_prices") ? (
            <AmountField label="Selling price per base unit" name="selling_price" defaultValue={product?.selling_price ?? "0.00"} />
          ) : (
            <p className="text-sm text-muted-foreground">{t("Selling price")}: {money(product?.selling_price ?? "0.00")}</p>
          )}
          </div>
          <fieldset className="flex flex-col gap-2">
            <legend className="mb-1 text-sm font-medium">{t("Pack units (optional), e.g. 1 case = 24")}</legend>
            {packs.map((pack) => (
              <div key={pack.key} className="flex gap-2">
                <select
                  aria-label={t("Pack unit")}
                  value={pack.unit_id}
                  onChange={(event) => setPack(pack.key, "unit_id", event.target.value)}
                  className="h-9 rounded-md border bg-background px-1 text-sm"
                >
                  {units.map((unit) => (
                    <option key={unit.id} value={unit.id}>
                      {unit.symbol}
                    </option>
                  ))}
                </select>
                <Input aria-label={t("Base units in one pack")} placeholder={t("Qty")} inputMode="decimal" value={pack.factor} required onChange={(event) => setPack(pack.key, "factor", event.target.value)} />
                <Input aria-label={t("Pack selling price")} placeholder={t("Price RM")} inputMode="decimal" value={pack.price} disabled={!can("products.manage_prices")} onChange={(event) => setPack(pack.key, "price", event.target.value)} />
                <Button type="button" variant="outline" onClick={() => setPacks(packs.filter((other) => other.key !== pack.key))}>
                  {t("Remove")}
                </Button>
              </div>
            ))}
            <Button
              type="button"
              variant="outline"
              className="self-start"
              onClick={() => setPacks([...packs, { key: Math.max(0, ...packs.map((pack) => pack.key + 1)), unit_id: String(units.at(-1)?.id), factor: "", price: "" }])}
            >
              {t("Add pack unit")}
            </Button>
          </fieldset>
          <label className="flex items-center gap-2 text-sm">
            <input type="checkbox" name="is_active" defaultChecked={product?.is_active ?? true} /> {t("Active")}
          </label>
        </ActionForm>
      )}
      {history.data && history.data.data.length > 0 && (
        <section className="mt-6">
          <h3 className="mb-1 text-sm font-semibold">{t("Price history")}</h3>
          <ul className="text-sm">
            {history.data.data.map((entry) => (
              <li key={entry.id} className="border-b py-1">
                <span className="capitalize">{entry.type}</span> {money(entry.price)} / {entry.unit} · {dateTime(entry.at)} · {entry.by}
              </li>
            ))}
          </ul>
        </section>
      )}
      {product && can("products.delete") && (
        <ActionForm submitLabel="Archive product" onSubmit={archive}>
          <p className="mt-6 text-sm text-muted-foreground">{t("Only products with no stock can be archived.")}</p>
        </ActionForm>
      )}
    </Modal>
  );
}
