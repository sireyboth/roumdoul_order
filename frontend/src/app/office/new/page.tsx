"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { Store } from "lucide-react";
import { useEffect, useState } from "react";
import AuthCard from "@/components/office/auth-card";
import { Checkbox, ImageField, SelectField, TextField, useForm } from "@/components/office/form";
import { Alert, Button } from "@/components/ui";
import { loadOffice, officeUpload, saveOffice, type OfficeSession } from "@/lib/office";
import { TERMS_VERSION } from "@/lib/terms";

/** "Register your restaurant": a free trial with a first branch; the signed-in person becomes the owner. */
export default function NewRestaurantPage() {
  const router = useRouter();
  const [session, setSession] = useState<OfficeSession | null>(null);
  const [logo, setLogo] = useState<File | null | undefined>(undefined);
  const [cover, setCover] = useState<File | null | undefined>(undefined);
  const form = useForm({ name: "", tagline: "", phone: "", contact_telegram: "", branch_name: "Main branch", currency: "USD", accept_terms: false });

  useEffect(() => {
    const s = loadOffice();
    if (!s) router.replace("/office?next=/office/new");
    // eslint-disable-next-line react-hooks/set-state-in-effect -- reading the saved sign-in once
    else setSession(s);
  }, [router]);

  if (!session) return null;

  return (
    <AuthCard
      title="Register your restaurant"
      subtitle={`Signed in as ${session.user.email}. You become the owner. The free trial starts today.`}
      footer={
        session.companies.length > 0 ? (
          <Link href={`/office/${session.companies[0].slug}`} className="font-semibold text-[var(--brand)] hover:underline">
            Back to {session.companies[0].name}
          </Link>
        ) : (
          <button
            type="button"
            className="font-semibold hover:underline"
            onClick={() => {
              saveOffice(null);
              router.replace("/office");
            }}
          >
            Sign out
          </button>
        )
      }
    >
      <form
        className="flex flex-col gap-4"
        onSubmit={async (e) => {
          e.preventDefault();
          await form.submit(async () => {
            const result = await officeUpload<OfficeSession & { slug: string }>("companies", { ...form.values, terms_version: TERMS_VERSION }, { logo: logo ?? undefined, cover: cover ?? undefined }, true);
            saveOffice({ ...session, user: result.user, companies: result.companies });
            router.replace(`/office/${result.slug}`);
          });
        }}
      >
        {form.error && <Alert>{form.error}</Alert>}
        <TextField label="Restaurant or café name" required maxLength={120} value={form.values.name} onChange={(v) => form.set("name", v)} error={form.errors.name} />
        <div className="grid gap-4 sm:grid-cols-[160px_1fr]">
          <ImageField label="Logo" hint="Shown at the top of your menu." url={null} file={logo} onChange={setLogo} error={form.errors.logo} />
          <ImageField label="Cover photo" hint="A wide photo of your shop or food." url={null} file={cover} onChange={setCover} aspect="aspect-[16/9]" maxMb={4} error={form.errors.cover} />
        </div>
        <TextField label="Short description" placeholder="e.g. Coffee & brunch in BKK1" maxLength={120} value={form.values.tagline} onChange={(v) => form.set("tagline", v)} />
        <div className="grid gap-4 sm:grid-cols-2">
          <TextField label="Phone" type="tel" required hint="The Roumdoul team calls you here to help you set up." value={form.values.phone} onChange={(v) => form.set("phone", v)} error={form.errors.phone} />
          <TextField label="Telegram" placeholder="@username or phone" hint="Optional." value={form.values.contact_telegram} onChange={(v) => form.set("contact_telegram", v)} />
        </div>
        <div className="grid gap-4 sm:grid-cols-2">
          <TextField label="First branch name" required placeholder="e.g. BKK1" value={form.values.branch_name} onChange={(v) => form.set("branch_name", v)} error={form.errors.branch_name} />
          <SelectField label="Menu prices are in" value={form.values.currency} onChange={(v) => form.set("currency", v)} options={[{ value: "USD", label: "US Dollar ($)" }, { value: "KHR", label: "Khmer Riel (៛)" }]} />
        </div>
        <Checkbox
          checked={form.values.accept_terms}
          onChange={(v) => form.set("accept_terms", v)}
          label={
            <>
              I have read and agree to the{" "}
              <a href="/terms" target="_blank" rel="noopener" className="font-semibold underline">
                Terms and conditions
              </a>{" "}
              (version {TERMS_VERSION}).
            </>
          }
        />
        {form.errors.accept_terms && <p className="text-xs font-semibold text-[var(--danger)]">{form.errors.accept_terms}</p>}
        <Button type="submit" size="lg" icon={Store} loading={form.busy}>
          Start my free trial
        </Button>
      </form>
    </AuthCard>
  );
}
