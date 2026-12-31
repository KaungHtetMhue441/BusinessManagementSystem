import { Button } from "@/components/ui/button";
import { useLanguage } from "@/components/language-provider";
import type { Paginated } from "@/types/auth";

export function Pager({ meta, onPage }: { meta: Paginated<unknown>["meta"]; onPage: (page: number) => void }) {
  const { t } = useLanguage();
  return (
    <div className="mt-4 flex items-center gap-3 text-sm">
      <Button variant="outline" disabled={meta.current_page <= 1} onClick={() => onPage(meta.current_page - 1)}>
        {t("Previous")}
      </Button>
      <span>
        {t(`Page ${meta.current_page} of ${meta.last_page}`)}
      </span>
      <Button variant="outline" disabled={meta.current_page >= meta.last_page} onClick={() => onPage(meta.current_page + 1)}>
        {t("Next")}
      </Button>
    </div>
  );
}
