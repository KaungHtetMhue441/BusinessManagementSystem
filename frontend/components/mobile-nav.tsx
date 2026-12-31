"use client";

import { Menu, X } from "lucide-react";
import { Dialog } from "radix-ui";
import { useState } from "react";
import { SidebarNav } from "@/components/sidebar-nav";
import { useLanguage } from "@/components/language-provider";

export function MobileNav() {
  const [open, setOpen] = useState(false);
  const { t } = useLanguage();

  return (
    <Dialog.Root open={open} onOpenChange={setOpen}>
      <Dialog.Trigger className="rounded-md p-2 hover:bg-muted md:hidden" aria-label="Open menu">
        <Menu className="size-5" aria-hidden />
      </Dialog.Trigger>
      <Dialog.Portal>
        <Dialog.Overlay className="fixed inset-0 bg-black/40" />
        <Dialog.Content aria-describedby={undefined} className="fixed inset-y-0 left-0 w-64 overflow-y-auto border-r bg-background">
          <div className="flex items-center justify-between border-b px-4 py-3">
            <Dialog.Title className="font-semibold">{t("Menu")}</Dialog.Title>
            <Dialog.Close className="rounded-md p-1 hover:bg-muted" aria-label="Close menu">
              <X className="size-5" aria-hidden />
            </Dialog.Close>
          </div>
          <SidebarNav onNavigate={() => setOpen(false)} />
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>
  );
}
