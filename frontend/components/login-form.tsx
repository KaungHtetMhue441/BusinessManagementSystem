"use client";

import { useRouter } from "next/navigation";
import { useEffect, useState, type FormEvent } from "react";
import { useAuth } from "@/components/auth-provider";
import { LanguageSwitcher } from "@/components/language-switcher";
import { useLanguage } from "@/components/language-provider";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { ApiError } from "@/lib/api";

export function LoginForm() {
  const { session, login } = useAuth();
  const { t } = useLanguage();
  const router = useRouter();
  const [error, setError] = useState<string | null>(null);
  const [pending, setPending] = useState(false);

  useEffect(() => {
    if (session.status === "authenticated") {
      router.replace("/dashboard");
    }
  }, [session.status, router]);

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    const data = new FormData(form);
    setPending(true);
    setError(null);

    try {
      await login(String(data.get("email")), String(data.get("password")));
      form.reset();
    } catch (caught) {
      setError(caught instanceof ApiError ? (caught.errors.email?.[0] ?? caught.message) : t("Could not sign in."));
    } finally {
      setPending(false);
    }
  }

  return (
    <form method="post" onSubmit={handleSubmit} className="flex w-full max-w-sm flex-col gap-4 rounded-xl border bg-card p-6">
      <div className="flex items-center justify-between gap-3"><h1 className="text-2xl font-semibold tracking-tight">{t("Sign in")}</h1><LanguageSwitcher /></div>
      {session.status === "guest" && session.expired && (
        <p role="status" className="text-sm text-muted-foreground">
          {t("Your session has ended. Sign in again.")}
        </p>
      )}
      <label className="flex flex-col gap-1 text-sm font-medium">
        {t("Email")}
        <Input name="email" type="email" autoComplete="username" required aria-invalid={error !== null} />
      </label>
      <label className="flex flex-col gap-1 text-sm font-medium">
        {t("Password")}
        <Input name="password" type="password" autoComplete="current-password" required />
      </label>
      {error && (
        <p role="alert" className="text-sm text-destructive">
          {error}
        </p>
      )}
      <Button type="submit" disabled={pending || session.status === "loading"}>
        {pending ? t("Signing in…") : t("Sign in")}
      </Button>
    </form>
  );
}
