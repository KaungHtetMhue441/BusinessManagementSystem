import type { ComponentProps } from "react";

export function SelectField({ label, children, ...props }: ComponentProps<"select"> & { label: string }) {
  return (
    <label className="flex flex-col gap-1 text-sm font-medium">
      {label}
      <select {...props} className="h-9 w-full rounded-md border bg-background px-2 font-normal">
        {children}
      </select>
    </label>
  );
}
