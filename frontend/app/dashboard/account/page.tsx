import type { Metadata } from "next";
import { PasswordForm } from "@/components/password-form";

export const metadata: Metadata = { title: "My account" };

export default function AccountPage() {
  return <PasswordForm />;
}
