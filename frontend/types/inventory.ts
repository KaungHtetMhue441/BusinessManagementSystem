export interface Unit {
  id: number;
  name: string;
  symbol: string;
}

export interface Category {
  id: number;
  name: string;
  business_area: "restaurant" | "ktv" | "grocery" | "shared";
}

export interface Product {
  id: number;
  sku: string;
  barcode: string | null;
  name: string;
  type: "goods" | "raw_material" | "menu_item";
  track_stock: boolean;
  selling_price: string;
  is_active: boolean;
  category_id: number;
  category: string;
  base_unit_id: number;
  unit: string;
  units: { unit_id: number; symbol: string; factor: string; selling_price: string | null }[];
  stock?: { quantity: string; average_cost: string; total_value: string };
}

export interface ProductOption {
  id: number;
  name: string;
  units: { unit_id: number; symbol: string }[];
}

export interface Supplier {
  id: number;
  name: string;
  phone: string | null;
  address: string | null;
}

export interface Purchase {
  id: number;
  number: string;
  status: "draft" | "received" | "cancelled";
  total: string;
  paid_amount: string;
  returned_total: string;
  returns?: { id: number; number: string; reason: string; total: string; by: string; at: string }[];
  payments?: { id: number; number: string; method: string; amount: string; direction: "in" | "out"; reversible: boolean }[];
  supplier_id: number | null;
  supplier: string | null;
  created_at: string;
  items?: { id: number; returned_quantity: string; product_id: number; product: string; unit_id: number; unit: string; quantity: string; unit_cost: string; line_total: string }[];
}
