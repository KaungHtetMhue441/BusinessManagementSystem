import type { Metadata } from "next";
import { PasswordForm } from "@/components/password-form";

export const metadata: Metadata = { title: "My account" };

export default function AccountPage() {
  return (
    <>
      <h1 className="mb-4 text-xl font-semibold">My account</h1>
      <PasswordForm />
    </>
  );
}
