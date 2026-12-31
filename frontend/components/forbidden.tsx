"use client";

import { ShieldAlert } from "lucide-react";
import Link from "next/link";
import { useLanguage } from "@/components/language-provider";

export function Forbidden() {
  const { t } = useLanguage();

  return (
    <div role="alert" className="flex flex-col items-center gap-3 py-16 text-center">
      <ShieldAlert className="size-10 text-destructive" aria-hidden />
      <h1 className="text-2xl font-semibold tracking-tight">{t("403 — Access denied")}</h1>
      <p className="text-muted-foreground">{t("You do not have permission to view this page.")}</p>
      <Link href="/dashboard" className="text-sm underline">
        {t("Back to dashboard")}
      </Link>
    </div>
  );
}
