"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { UserPlus } from "lucide-react";
import AuthCard from "@/components/office/auth-card";
import { TextField, useForm } from "@/components/office/form";
import { Alert, Button } from "@/components/ui";
import { officeApi, saveOffice, type OfficeSession } from "@/lib/office";

/** A new account; the next step registers the restaurant (free trial). */
export default function SignUpPage() {
  const router = useRouter();
  const form = useForm({ name: "", email: "", password: "", password_confirmation: "" });

  return (
    <AuthCard
      title="Create your account"
      subtitle="Then register your restaurant and start the free trial. No card needed."
      footer={
        <>
          Already have an account?{" "}
          <Link href="/office" className="font-semibold text-[var(--brand)] hover:underline">
            Sign in
          </Link>
        </>
      }
    >
      <form
        className="flex flex-col gap-4"
        onSubmit={async (e) => {
          e.preventDefault();
          await form.submit(async () => {
            const session = await officeApi<OfficeSession>("register", { method: "POST", body: form.values });
            saveOffice(session);
            router.replace("/office/new");
          });
        }}
      >
        {form.error && <Alert>{form.error}</Alert>}
        <TextField label="Your name" autoComplete="name" required value={form.values.name} onChange={(v) => form.set("name", v)} error={form.errors.name} />
        <TextField label="Email" type="email" autoComplete="email" required value={form.values.email} onChange={(v) => form.set("email", v)} error={form.errors.email} />
        <TextField label="Password" type="password" autoComplete="new-password" hint="8 or more characters." required value={form.values.password} onChange={(v) => form.set("password", v)} error={form.errors.password} />
        <TextField label="Password again" type="password" autoComplete="new-password" required value={form.values.password_confirmation} onChange={(v) => form.set("password_confirmation", v)} />
        <Button type="submit" size="lg" icon={UserPlus} loading={form.busy}>
          Create account
        </Button>
      </form>
    </AuthCard>
  );
}
