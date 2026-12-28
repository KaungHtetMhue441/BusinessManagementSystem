import type { Metadata } from "next";
import { GroceryPos } from "@/components/grocery/pos";

export const metadata: Metadata = { title: "Grocery" };

export default function GroceryPage() {
  return <GroceryPos />;
}
