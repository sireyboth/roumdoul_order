"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { LogIn } from "lucide-react";
import { useEffect } from "react";
import AuthCard from "@/components/office/auth-card";
import { TextField, useForm } from "@/components/office/form";
import { Alert, Button } from "@/components/ui";
import { landing, loadOffice, officeApi, saveOffice, type OfficeSession } from "@/lib/office";

export default function SignInPage() {
  const router = useRouter();
  const form = useForm({ email: "", password: "" });

  useEffect(() => {
    const s = loadOffice();
    if (s) router.replace(landing(s));
  }, [router]);

  return (
    <AuthCard
      title="Sign in"
      subtitle="For restaurant owners and managers. Kitchen, waiters and cashiers use the staff screens."
      footer={
        <>
          New to Roumdoul Order?{" "}
          <Link href="/office/signup" className="font-semibold text-[var(--brand)] hover:underline">
            Create an account
          </Link>
          <span className="mx-2">·</span>
          <Link href="/staff" className="font-semibold hover:underline">
            Staff screens
          </Link>
        </>
      }
    >
      <form
        className="flex flex-col gap-4"
        onSubmit={async (e) => {
          e.preventDefault();
          await form.submit(async () => {
            const session = await officeApi<OfficeSession>("login", { method: "POST", body: form.values });
            saveOffice(session);
            router.replace(landing(session));
          });
        }}
      >
        {form.error && <Alert>{form.error}</Alert>}
        <TextField label="Email" type="email" autoComplete="email" required value={form.values.email} onChange={(v) => form.set("email", v)} />
        <TextField label="Password" type="password" autoComplete="current-password" required value={form.values.password} onChange={(v) => form.set("password", v)} />
        <div className="flex justify-end">
          <Link href="/office/forgot" className="text-sm font-semibold text-[var(--brand)] hover:underline">
            Forgot your password?
          </Link>
        </div>
        <Button type="submit" size="lg" icon={LogIn} loading={form.busy}>
          Sign in
        </Button>
      </form>
    </AuthCard>
  );
}
