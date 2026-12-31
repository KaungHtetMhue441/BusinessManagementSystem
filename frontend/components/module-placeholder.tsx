"use client";

import { useAuth } from "@/components/auth-provider";
import { Forbidden } from "@/components/forbidden";
import { useLanguage } from "@/components/language-provider";
import { navigation } from "@/lib/navigation";

export function ModulePlaceholder({ href }: { href: string }) {
  const { can } = useAuth();
  const { t } = useLanguage();
  const found = navigation.flatMap((group) => group.modules).find((module) => module.href === href);

  if (!found || !can(found.permission)) {
    return <Forbidden />;
  }

  const Icon = found.icon;

  return (
    <>
      <h1 className="text-2xl font-semibold tracking-tight">{t(found.label)}</h1>
      <div className="mt-4 flex flex-col items-center gap-3 rounded-xl border border-dashed p-10 text-center">
        <Icon className="size-10 text-muted-foreground" aria-hidden />
        <p className="text-muted-foreground">{t("This module is not built yet. It is planned for Phase")} {found.phase}.</p>
      </div>
    </>
  );
}
