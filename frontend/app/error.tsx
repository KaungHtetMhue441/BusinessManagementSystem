"use client";

import { Button } from "@/components/ui/button";

export default function ErrorPage({ retry }: { error: unknown; retry: () => void }) {
  return (
    <div role="alert" className="m-auto flex flex-col items-center gap-3 p-6 text-center">
      <p>Something went wrong.</p>
      <Button onClick={() => retry()}>Try again</Button>
    </div>
  );
}
