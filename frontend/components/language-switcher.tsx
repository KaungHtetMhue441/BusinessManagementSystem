"use client";

import { useLanguage } from "@/components/language-provider";

export function LanguageSwitcher() {
  const { language, setLanguage } = useLanguage();

  return (
    <div role="group" aria-label="Language" className="inline-flex shrink-0 items-center rounded-lg border bg-background p-0.5 text-xs font-semibold shadow-sm">
      <button type="button" aria-pressed={language === "en"} onClick={() => setLanguage("en")} className={`rounded-md px-2.5 py-1.5 transition ${language === "en" ? "bg-primary text-primary-foreground" : "text-muted-foreground hover:text-foreground"}`}>EN</button>
      <button type="button" aria-pressed={language === "mm"} onClick={() => setLanguage("mm")} className={`rounded-md px-2.5 py-1.5 transition ${language === "mm" ? "bg-primary text-primary-foreground" : "text-muted-foreground hover:text-foreground"}`}>မြန်မာ</button>
    </div>
  );
}
