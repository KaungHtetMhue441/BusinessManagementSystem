import { Children, cloneElement, isValidElement, type ComponentProps, type ReactNode } from "react";
import { useLanguage } from "@/components/language-provider";

export function SelectField({ label, children, ...props }: ComponentProps<"select"> & { label: string }) {
  const { t } = useLanguage();

  function localizeOptions(options: ReactNode): ReactNode {
    return Children.map(options, (child) => {
      if (!isValidElement<{ children?: ReactNode }>(child)) return child;
      if (child.type === "option" && typeof child.props.children === "string") {
        return cloneElement(child, undefined, t(child.props.children));
      }
      if (child.type === "optgroup") {
        return cloneElement(child, undefined, localizeOptions(child.props.children));
      }
      return child;
    });
  }

  return (
    <label className="flex flex-col gap-1 text-sm font-medium">
      {t(label)}
      <select {...props} className="h-10 w-full rounded-lg border border-input bg-background px-3 text-sm font-normal shadow-sm outline-none transition focus-visible:ring-3 focus-visible:ring-ring/50">
        {localizeOptions(children)}
      </select>
    </label>
  );
}
