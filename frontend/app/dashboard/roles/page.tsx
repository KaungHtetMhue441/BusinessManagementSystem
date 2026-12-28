import type { Metadata } from "next";
import { RoleManager } from "@/components/role-manager";

export const metadata: Metadata = { title: "Roles" };

export default function RolesPage() {
  return <RoleManager />;
}
