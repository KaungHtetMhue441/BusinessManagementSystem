import type { Metadata } from "next";
import { TableBoard } from "@/components/restaurant/table-board";

export const metadata: Metadata = { title: "Restaurant" };

export default function RestaurantPage() {
  return <TableBoard />;
}
