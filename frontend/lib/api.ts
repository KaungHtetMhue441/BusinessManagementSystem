export const API_URL = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000";

export class ApiError extends Error {
  constructor(
    public readonly status: number,
    message: string,
    public readonly errors: Record<string, string[]> = {},
  ) {
    super(message);
  }
}

let unauthorizedListener: () => void = () => {};

export function onUnauthorized(listener: () => void): void {
  unauthorizedListener = listener;
}

function xsrfToken(): string | null {
  const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);

  return match ? decodeURIComponent(match[1]) : null;
}

async function send(path: string, init: RequestInit = {}): Promise<Response> {
  try {
    return await fetch(`${API_URL}${path}`, { ...init, credentials: "include", cache: "no-store" });
  } catch {
    throw new ApiError(0, "Cannot reach the server. Check your connection and try again.");
  }
}

export async function fetchCsrfCookie(): Promise<void> {
  await send("/sanctum/csrf-cookie");
}

interface ApiOptions {
  method?: "GET" | "POST" | "PUT" | "PATCH" | "DELETE";
  body?: unknown;
}

export async function api<T>(path: string, { method = "GET", body }: ApiOptions = {}, retried = false): Promise<T> {
  const headers: Record<string, string> = { Accept: "application/json" };

  if (body !== undefined) {
    headers["Content-Type"] = "application/json";
  }

  if (method !== "GET") {
    if (!xsrfToken()) {
      await fetchCsrfCookie();
    }

    headers["X-XSRF-TOKEN"] = xsrfToken() ?? "";
  }

  const response = await send(`/api/v1${path}`, { method, headers, body: body === undefined ? undefined : JSON.stringify(body) });

  if (response.status === 419 && !retried) {
    await fetchCsrfCookie();

    return api<T>(path, { method, body }, true);
  }

  if (response.status === 204) {
    return undefined as T;
  }

  const payload: unknown = await response.json().catch(() => null);

  if (!response.ok || payload === null) {
    if (response.status === 401) {
      unauthorizedListener();
    }

    const { message, errors } = (payload ?? {}) as { message?: string; errors?: Record<string, string[]> };

    throw new ApiError(response.status, message ?? "Something went wrong.", errors);
  }

  return payload as T;
}
