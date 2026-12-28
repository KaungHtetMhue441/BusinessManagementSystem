import type { Metadata } from "next";
import { ReportScreen } from "@/components/reports/report-screen";

export const metadata: Metadata = { title: "Reports" };

export default function ReportsPage() {
  return <ReportScreen />;
}
