export interface DailySales {
  date: string;
  sales: {
    orders: number;
    gross: string | number;
    discount: string | number;
    net: string | number;
    paid: string | number;
    credit: string | number;
    voided: number;
    voided_total: string | number;
    cancelled: number;
  };
  by_area: Record<string, { orders: number; net: string | number }>;
  collected: Record<string, string | number>;
  paid_out: Record<string, string | number>;
}

export interface ProductSales {
  from: string;
  to: string;
  lines: { product: string; sku: string | null; qty: string | number; revenue: string | number; cost?: string | number; margin?: string | number }[];
  charges: Record<string, string | number>;
  revenue: string | number;
}

export interface DebtAging {
  customers: { customer: string | null; code: string | null; buckets: Record<"0-30" | "31-60" | "61-90" | "90+", string>; total: string | number }[];
  total: string | number;
}

export interface StockValuation {
  lines: { product: string | null; sku: string | null; type: string | null; quantity: string; average_cost?: string; total_value?: string }[];
  total_value?: string | number;
}

export interface StockMovements {
  from: string;
  to: string;
  in: string | number;
  out: string | number;
  lines: { at: string; product: string | null; sku: string | null; type: string; quantity: string; unit_cost?: string; total_cost?: string; quantity_after: string; by: string | null }[];
}

export interface PurchasesReport {
  from: string;
  to: string;
  lines: { supplier: string; documents: number; total: string | number; returned: string | number; paid: string | number; owed: string | number }[];
  total: string | number;
  owed: string | number;
}

export interface CustomerStatement {
  customer: { name: string; code: string };
  from: string;
  to: string;
  opening: string;
  rows: { at: string; type: string; debt_id: number; order_id: number | null; method: string | null; amount: string; balance: string; by: string | null }[];
  closing: string;
}

export interface SupplierPayments {
  from: string;
  to: string;
  lines: { at: string; number: string; supplier: string; purchase: string | null; direction: string; method: string; amount: string; by: string | null }[];
  total_out: string | number;
}

export interface AuditPage {
  data: {
    data: {
      id: number;
      action: string;
      auditable_type: string | null;
      auditable_id: number | null;
      old_values: Record<string, unknown> | null;
      new_values: Record<string, unknown> | null;
      ip_address: string | null;
      created_at: string;
      user: string | null;
    }[];
    current_page: number;
    last_page: number;
    total: number;
  };
}
