"use client";

import { useCallback, useEffect, useState } from "react";
import { api, ApiError } from "@/lib/api";

/** Loads an API path. Existing data stays visible while it is reloaded. Pass null to skip. */
export function useResource<T>(path: string | null) {
  const [data, setData] = useState<T | null>(null);
  const [error, setError] = useState<ApiError | null>(null);
  const [version, setVersion] = useState(0);

  useEffect(() => {
    if (path === null) {
      return;
    }

    let stale = false;

    api<T>(path)
      .then((result) => {
        if (!stale) {
          setData(result);
          setError(null);
        }
      })
      .catch((caught: ApiError) => {
        if (!stale) {
          setError(caught);
        }
      });

    return () => {
      stale = true;
    };
  }, [path, version]);

  const reload = useCallback(() => setVersion((current) => current + 1), []);

  return { data, error, reload };
}
