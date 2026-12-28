import type { Metadata } from "next";
import { AuditLogList } from "@/components/audit-log-list";

export const metadata: Metadata = { title: "Audit Logs" };

export default function AuditLogsPage() {
  return <AuditLogList />;
}
