import { ShieldAlert } from "lucide-react";
import Link from "next/link";

export function Forbidden() {
  return (
    <div role="alert" className="flex flex-col items-center gap-3 py-16 text-center">
      <ShieldAlert className="size-10 text-destructive" aria-hidden />
      <h1 className="text-xl font-semibold">403 — Access denied</h1>
      <p className="text-muted-foreground">You do not have permission to view this page.</p>
      <Link href="/dashboard" className="text-sm underline">
        Back to dashboard
      </Link>
    </div>
  );
}
