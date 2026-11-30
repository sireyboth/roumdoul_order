"use client";

import Link from "next/link";
import { Mail } from "lucide-react";
import { useState } from "react";
import AuthCard from "@/components/office/auth-card";
import { TextField, useForm } from "@/components/office/form";
import { Alert, Button } from "@/components/ui";
import { officeApi } from "@/lib/office";

export default function ForgotPage() {
  const form = useForm({ email: "" });
  const [sent, setSent] = useState<string | null>(null);

  return (
    <AuthCard
      title="Forgot your password?"
      subtitle="Type your email. We send a link to choose a new password."
      footer={
        <Link href="/office" className="font-semibold text-[var(--brand)] hover:underline">
          Back to sign in
        </Link>
      }
    >
      {sent ? (
        <Alert tone="brand" title="Check your email">
          {sent}
        </Alert>
      ) : (
        <form
          className="flex flex-col gap-4"
          onSubmit={async (e) => {
            e.preventDefault();
            await form.submit(async () => {
              const r = await officeApi<{ message: string }>("forgot-password", { method: "POST", body: form.values });
              setSent(r.message);
            });
          }}
        >
          {form.error && <Alert>{form.error}</Alert>}
          <TextField label="Email" type="email" autoComplete="email" required value={form.values.email} onChange={(v) => form.set("email", v)} />
          <Button type="submit" size="lg" icon={Mail} loading={form.busy}>
            Send the link
          </Button>
        </form>
      )}
    </AuthCard>
  );
}
