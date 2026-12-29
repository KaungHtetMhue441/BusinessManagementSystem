export interface Order {
  id: number;
  number: string;
  business_area: "restaurant" | "ktv" | "grocery";
  order_type: "dine_in" | "takeaway" | "ktv_session" | "retail";
  table_label: string | null;
  status: "open" | "completed" | "voided" | "cancelled";
  payment_status: "unpaid" | "partial" | "paid" | "credit";
  customer_id: number | null;
  restaurant_table_id: number | null;
  customer: string | null;
  subtotal: string;
  discount: string;
  tax: string;
  total: string;
  paid_amount: string;
  credit_amount: string;
  created_at: string;
  created_by?: string;
  ktv_session_id?: number | null;
  ktv_session_open?: boolean;
  items?: { product_id: number | null; line_type: string; description: string; unit_id: number | null; unit: string | null; quantity: string; unit_price: string; line_total: string; voided?: boolean }[];
  payments?: { id: number; number: string; direction: "in" | "out"; method: string; amount: string }[];
  approval?: { status: "pending" | "approved" | "rejected" | "used" | "expired"; amount: string } | null;
}

export interface PaymentMethod {
  id: number;
  name: string;
}
