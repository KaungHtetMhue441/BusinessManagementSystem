import {
  Boxes,
  ChartColumn,
  Mic,
  Package,
  ReceiptText,
  ScrollText,
  ShieldCheck,
  ShoppingBasket,
  Truck,
  UserCog,
  Users,
  UtensilsCrossed,
  Wallet,
  type LucideIcon,
} from "lucide-react";

export interface Module {
  href: string;
  label: string;
  permission: string;
  icon: LucideIcon;
  phase: number;
  ready?: boolean;
}

export const navigation: { title: string; modules: Module[] }[] = [
  {
    title: "Business",
    modules: [
      { href: "/dashboard/restaurant", label: "Restaurant", permission: "restaurant.view", icon: UtensilsCrossed, phase: 9, ready: true },
      { href: "/dashboard/ktv", label: "KTV", permission: "ktv.view", icon: Mic, phase: 10, ready: true },
      { href: "/dashboard/grocery", label: "Grocery", permission: "grocery.view", icon: ShoppingBasket, phase: 11, ready: true },
    ],
  },
  {
    title: "Sales",
    modules: [
      { href: "/dashboard/orders", label: "Orders", permission: "orders.view", icon: ReceiptText, phase: 8, ready: true },
      { href: "/dashboard/payments", label: "Payments", permission: "payments.view", icon: Wallet, phase: 8, ready: true },
      { href: "/dashboard/customers", label: "Customers", permission: "customers.view", icon: Users, phase: 6, ready: true },
    ],
  },
  {
    title: "Stock",
    modules: [
      { href: "/dashboard/products", label: "Products", permission: "products.view", icon: Package, phase: 7, ready: true },
      { href: "/dashboard/inventory", label: "Inventory", permission: "inventory.view", icon: Boxes, phase: 7, ready: true },
      { href: "/dashboard/purchases", label: "Purchases", permission: "purchases.view", icon: Truck, phase: 7, ready: true },
    ],
  },
  {
    title: "Management",
    modules: [
      { href: "/dashboard/reports", label: "Reports", permission: "reports.view", icon: ChartColumn, phase: 12, ready: true },
      { href: "/dashboard/users", label: "Users", permission: "users.view", icon: UserCog, phase: 5, ready: true },
      { href: "/dashboard/roles", label: "Roles", permission: "roles.view", icon: ShieldCheck, phase: 5, ready: true },
      { href: "/dashboard/audit-logs", label: "Audit logs", permission: "reports.view_audit_logs", icon: ScrollText, phase: 12, ready: true },
    ],
  },
];

export function visibleNavigation(can: (permission: string) => boolean) {
  return navigation
    .map((group) => ({ ...group, modules: group.modules.filter((module) => can(module.permission)) }))
    .filter((group) => group.modules.length > 0);
}
