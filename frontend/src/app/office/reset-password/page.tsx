"use client";

import Link from "next/link";
import { KeyRound } from "lucide-react";
import { useState } from "react";
import AuthCard from "@/components/office/auth-card";
import { TextField, useForm } from "@/components/office/form";
import { Alert, Button, buttonClass } from "@/components/ui";
import { officeApi } from "@/lib/office";

/** Opened from the reset email: /office/reset-password?token=...&email=... */
export default function ResetPage() {
  const form = useForm({ password: "", password_confirmation: "" });
  const [done, setDone] = useState(false);

  return (
    <AuthCard title="Choose a new password">
      {done ? (
        <>
          <Alert tone="brand" title="Password changed">
            You can sign in with your new password now.
          </Alert>
          <Link href="/office" className={buttonClass("brand", "lg")}>
            Sign in
          </Link>
        </>
      ) : (
        <form
          className="flex flex-col gap-4"
          onSubmit={async (e) => {
            e.preventDefault();
            const params = new URLSearchParams(window.location.search);
            await form.submit(async () => {
              await officeApi("reset-password", { method: "POST", body: { ...form.values, token: params.get("token") ?? "", email: params.get("email") ?? "" } });
              setDone(true);
            });
          }}
        >
          {form.error && <Alert>{form.error}</Alert>}
          <TextField label="New password" type="password" autoComplete="new-password" hint="8 or more characters." required value={form.values.password} onChange={(v) => form.set("password", v)} error={form.errors.password} />
          <TextField label="New password again" type="password" autoComplete="new-password" required value={form.values.password_confirmation} onChange={(v) => form.set("password_confirmation", v)} />
          <Button type="submit" size="lg" icon={KeyRound} loading={form.busy}>
            Save new password
          </Button>
        </form>
      )}
    </AuthCard>
  );
}
