"use client";

import { useState } from "react";
import { useAuth } from "@/components/auth-provider";
import { Forbidden } from "@/components/forbidden";
import { StockDocumentDialog } from "@/components/inventory/stock-document-dialog";
import { Button } from "@/components/ui/button";
import { Modal } from "@/components/ui/modal";
import { Pager } from "@/components/ui/pager";
import { dateTime, money, quantity } from "@/lib/format";
import { useResource } from "@/lib/use-resource";
import type { ApiResource, Paginated } from "@/types/auth";
import type { Product } from "@/types/inventory";

interface Movement {
  id: number;
  type: string;
  quantity: string;
  unit_cost: string;
  quantity_after: string;
  by: string;
  at: string;
}

export function InventoryView() {
  const { can } = useAuth();
  const allowed = can("inventory.view");
  const [page, setPage] = useState(1);
  const [dialog, setDialog] = useState<"usage" | "adjustment" | null>(null);
  const [viewing, setViewing] = useState<Product | null>(null);
  const products = useResource<Paginated<Product>>(allowed ? `/products?tracked=1&page=${page}` : null);
  const summary = useResource<ApiResource<{ total_value: string }>>(allowed ? "/inventory/summary" : null);

  if (!allowed || products.error?.status === 403) {
    return <Forbidden />;
  }

  return (
    <>
      <div className="mb-4 flex flex-wrap items-center gap-3">
        <h1 className="mr-auto text-xl font-semibold">Inventory</h1>
        {can("inventory.record_usage") && (
          <Button variant="outline" onClick={() => setDialog("usage")}>
            Record usage
          </Button>
        )}
        {can("inventory.adjust") && <Button onClick={() => setDialog("adjustment")}>Adjust stock</Button>}
      </div>
      {summary.data && (
        <p className="mb-3 text-sm">
          Total stock value: <strong>{money(summary.data.data.total_value)}</strong>
        </p>
      )}
      {products.error && <p role="alert">{products.error.message}</p>}
      {!products.data ? (
        !products.error && <p role="status">Loading stock…</p>
      ) : (
        <>
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm whitespace-nowrap">
              <thead>
                <tr className="border-b">
                  <th className="py-2 pr-4">Product</th>
                  <th className="pr-4 text-right">In stock</th>
                  <th className="pr-4 text-right">Average cost</th>
                  <th className="pr-4 text-right">Value</th>
                  <th>
                    <span className="sr-only">Actions</span>
                  </th>
                </tr>
              </thead>
              <tbody>
                {products.data.data.map((product) => (
                  <tr key={product.id} className="border-b">
                    <td className="py-2 pr-4">{product.name}</td>
                    <td className="pr-4 text-right">
                      {quantity(product.stock?.quantity ?? "0")} {product.unit}
                    </td>
                    <td className="pr-4 text-right">{money(product.stock?.average_cost ?? "0")}</td>
                    <td className="pr-4 text-right">{money(product.stock?.total_value ?? "0")}</td>
                    <td className="text-right">
                      <Button variant="outline" onClick={() => setViewing(product)}>
                        Movements
                      </Button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {products.data.data.length === 0 && <p className="py-4 text-muted-foreground">No stock items yet. Add products first.</p>}
          <Pager meta={products.data.meta} onPage={setPage} />
        </>
      )}
      {dialog && (
        <StockDocumentDialog
          kind={dialog}
          onClose={() => setDialog(null)}
          onSaved={() => {
            products.reload();
            summary.reload();
          }}
        />
      )}
      {viewing && <Movements product={viewing} onClose={() => setViewing(null)} />}
    </>
  );
}

function Movements({ product, onClose }: { product: Product; onClose: () => void }) {
  const { data, error } = useResource<ApiResource<Movement[]>>(`/products/${product.id}/movements`);

  return (
    <Modal title={`${product.name} movements`} onClose={onClose}>
      {!data && <p role="status">{error ? error.message : "Loading…"}</p>}
      {data?.data.length === 0 && <p>No movements yet.</p>}
      <ul className="text-sm">
        {data?.data.map((movement) => (
          <li key={movement.id} className="border-b py-2">
            <p className="flex justify-between gap-2 font-medium">
              <span className="capitalize">{movement.type.replaceAll("_", " ")}</span>
              <span>
                {movement.quantity.startsWith("-") ? "" : "+"}
                {quantity(movement.quantity)} {product.unit}
              </span>
            </p>
            <p className="text-muted-foreground">
              Balance {quantity(movement.quantity_after)} · {money(movement.unit_cost)} each · {dateTime(movement.at)} · {movement.by}
            </p>
          </li>
        ))}
      </ul>
    </Modal>
  );
}
