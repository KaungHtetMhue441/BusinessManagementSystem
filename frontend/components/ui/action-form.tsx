"use client";

import { useState, type FormEvent, type ReactNode } from "react";
import { Button } from "@/components/ui/button";
import { ApiError } from "@/lib/api";
import { useLanguage } from "@/components/language-provider";

interface ActionFormProps {
  submitLabel: string;
  successMessage?: string;
  resetOnSuccess?: boolean;
  disabled?: boolean;
  onSubmit: (data: FormData) => Promise<unknown>;
  children: ReactNode;
}

export function ActionForm({ submitLabel, successMessage, resetOnSuccess, disabled, onSubmit, children }: ActionFormProps) {
  const { t } = useLanguage();
  const [pending, setPending] = useState(false);
  const [errors, setErrors] = useState<string[]>([]);
  const [succeeded, setSucceeded] = useState(false);

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    setPending(true);
    setErrors([]);
    setSucceeded(false);

    try {
      const result = await onSubmit(new FormData(form));

      if (result === false) {
        return;
      }

      setSucceeded(true);

      if (resetOnSuccess) {
        form.reset();
      }
    } catch (error) {
      if (!(error instanceof ApiError)) {
        setErrors(["Something went wrong."]);
      } else {
        const fields = Object.values(error.errors).flat();
        setErrors(fields.length > 0 ? fields : [error.message]);
      }
    } finally {
      setPending(false);
    }
  }

  return (
    <form method="post" onSubmit={handleSubmit} className="flex flex-col gap-3">
      {children}
      {errors.length > 0 && (
        <ul role="alert" className="text-sm text-destructive">
          {errors.map((error) => (
            <li key={error}>{error}</li>
          ))}
        </ul>
      )}
      {succeeded && successMessage && (
        <p role="status" className="text-sm text-muted-foreground">
          {t(successMessage)}
        </p>
      )}
      <Button type="submit" disabled={pending || disabled} className="self-start">
        {pending ? t("Saving…") : t(submitLabel)}
      </Button>
    </form>
  );
}
