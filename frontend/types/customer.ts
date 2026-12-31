import type { Paginated } from "@/types/auth";

export interface Customer {
  id: number;
  code: string;
  name: string;
  phone: string;
  address: string | null;
  status: "active" | "blocked";
  credit_limit: string;
  debt_balance: string;
  available_credit: string;
}

export type CustomerPage = Paginated<Customer> & {
  total_customers: number;
  owing_customers: number;
  total_debt: string;
};

export interface Debt {
  id: number;
  order_id: number | null;
  note: string | null;
  original_amount: string;
  outstanding_amount: string;
  status: "open" | "partial" | "paid" | "written_off";
  created_at: string;
}

export interface DebtTransaction {
  id: number;
  type: "charge" | "repayment" | "adjustment" | "write_off" | "reversal";
  amount: string;
  balance_after: string;
  created_at: string;
  user: string;
  payment: { id: number; number: string; method: string; reference: string | null; reversible: boolean } | null;
}
