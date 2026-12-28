"use client";

import { useState, type FormEvent } from "react";
import { useAuth } from "@/components/auth-provider";
import { Forbidden } from "@/components/forbidden";
import { ProductDialog } from "@/components/products/product-dialog";
import { ActionForm } from "@/components/ui/action-form";
import { Button } from "@/components/ui/button";
import { Field } from "@/components/ui/field";
import { Input } from "@/components/ui/input";
import { Modal } from "@/components/ui/modal";
import { Pager } from "@/components/ui/pager";
import { SelectField } from "@/components/ui/select-field";
import { api } from "@/lib/api";
import { money, quantity } from "@/lib/format";
import { useResource } from "@/lib/use-resource";
import type { ApiResource, Paginated } from "@/types/auth";
import type { Category, Product, Unit } from "@/types/inventory";

export function ProductList() {
  const { can } = useAuth();
  const allowed = can("products.view");
  const [filter, setFilter] = useState({ search: "", page: 1 });
  const [editing, setEditing] = useState<Product | "new" | null>(null);
  const [addingCategory, setAddingCategory] = useState(false);
  const query = new URLSearchParams({ page: String(filter.page), search: filter.search });
  const products = useResource<Paginated<Product>>(allowed ? `/products?${query}` : null);
  const categories = useResource<ApiResource<Category[]>>(allowed ? "/categories" : null);
  const units = useResource<ApiResource<Unit[]>>(allowed ? "/units" : null);

  if (!allowed || products.error?.status === 403) {
    return <Forbidden />;
  }

  function handleSearch(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setFilter({ search: String(new FormData(event.currentTarget).get("search")), page: 1 });
  }

  const canOpen = can("products.update") || can("inventory.view");

  return (
    <>
      <div className="mb-4 flex flex-wrap items-center gap-3">
        <h1 className="text-xl font-semibold">Products</h1>
        <form role="search" onSubmit={handleSearch} className="ml-auto flex gap-2">
          <Input name="search" type="search" placeholder="Name, SKU or barcode" aria-label="Search products" className="w-52" />
          <Button type="submit" variant="outline">
            Search
          </Button>
        </form>
        {can("products.create") && (
          <>
            <Button variant="outline" onClick={() => setAddingCategory(true)}>
              New category
            </Button>
            <Button onClick={() => setEditing("new")} disabled={!categories.data?.data.length}>
              New product
            </Button>
          </>
        )}
      </div>
      {categories.data?.data.length === 0 && <p className="mb-3 text-sm">Add a category first, then you can add products.</p>}
      {products.error && <p role="alert">{products.error.message}</p>}
      {!products.data ? (
        !products.error && <p role="status">Loading products…</p>
      ) : (
        <>
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm whitespace-nowrap">
              <thead>
                <tr className="border-b">
                  <th className="py-2 pr-4">SKU</th>
                  <th className="pr-4">Name</th>
                  <th className="pr-4">Category</th>
                  <th className="pr-4">Type</th>
                  <th className="pr-4 text-right">Price</th>
                  <th className="pr-4 text-right">Stock</th>
                  <th>
                    <span className="sr-only">Actions</span>
                  </th>
                </tr>
              </thead>
              <tbody>
                {products.data.data.map((product) => (
                  <tr key={product.id} className="border-b">
                    <td className="py-2 pr-4">{product.sku}</td>
                    <td className="pr-4">
                      {product.name}
                      {!product.is_active && <span className="text-muted-foreground"> (inactive)</span>}
                    </td>
                    <td className="pr-4">{product.category}</td>
                    <td className="pr-4 capitalize">{product.type.replace("_", " ")}</td>
                    <td className="pr-4 text-right">{money(product.selling_price)}</td>
                    <td className="pr-4 text-right">{product.stock ? `${quantity(product.stock.quantity)} ${product.unit}` : "—"}</td>
                    <td className="text-right">
                      {canOpen && (
                        <Button variant="outline" onClick={() => setEditing(product)}>
                          Open
                        </Button>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {products.data.data.length === 0 && <p className="py-4 text-muted-foreground">No products found.</p>}
          <Pager meta={products.data.meta} onPage={(page) => setFilter({ ...filter, page })} />
        </>
      )}
      {editing && (
        <ProductDialog
          product={editing === "new" ? undefined : editing}
          categories={categories.data?.data ?? []}
          units={units.data?.data ?? []}
          onSaved={products.reload}
          onClose={() => setEditing(null)}
        />
      )}
      {addingCategory && (
        <Modal title="New category" onClose={() => setAddingCategory(false)}>
          <ActionForm
            submitLabel="Add category"
            onSubmit={async (form) => {
              await api("/categories", { method: "POST", body: { name: form.get("name"), business_area: form.get("business_area") } });
              categories.reload();
              setAddingCategory(false);
            }}
          >
            <Field label="Name" name="name" placeholder="Drinks" required />
            <SelectField label="Business" name="business_area" defaultValue="shared">
              <option value="shared">Shared</option>
              <option value="restaurant">Restaurant</option>
              <option value="ktv">KTV</option>
              <option value="grocery">Grocery</option>
            </SelectField>
          </ActionForm>
        </Modal>
      )}
    </>
  );
}
