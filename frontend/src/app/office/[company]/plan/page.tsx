"use client";

/* eslint-disable @next/next/no-img-element -- the payment QR is Roumdoul's own picture */

import { ArrowLeftRight, BadgeCheck, Copy, CreditCard, TriangleAlert, Undo2 } from "lucide-react";
import { useEffect, useState } from "react";
import { useOffice, useOfficeData } from "@/components/office/context";
import { Checkbox, FieldShell, FormSheet, ImageField, Segmented, SelectField, TextField, useForm } from "@/components/office/form";
import { Card, Confirm, Fact, LoadError, PageHeader, Skeleton } from "@/components/office/kit";
import { Alert, Badge, Button } from "@/components/ui";
import { dateTime, dayLabel, officeUpload } from "@/lib/office";

type Invoice = { id: number; number: string; amount: string; kind: string; plan: string | null; interval: string; description: string | null; status: string; status_label: string; due_at: string | null; period_starts_at: string | null; period_ends_at: string | null; proof_sent_at: string | null; paid_at: string | null; void_reason: string | null };
type PlanData = {
  subscription: { plan: string | null; plan_id: number; interval: string; price: string; is_trial: boolean; ends_at: string | null; scheduled_plan: string | null } | null;
  pending: Invoice[];
  history: Invoice[];
  payment: { qr_url: string | null; account_name: string | null; account_number: string | null; note: string | null; support_phone: string | null; support_telegram: string | null };
  plans: { id: number; name: string; monthly: string; yearly: string }[];
  terms_url: string;
  terms_version: string;
};

export default function PlanPage() {
  const { ctx, api, notify, refresh } = useOffice();
  const { data, error, reload } = useOfficeData<PlanData>(ctx.is_owner ? "plan" : null);
  const [paid, setPaid] = useState(false);
  const [change, setChange] = useState(false);
  const [keep, setKeep] = useState(false);
  const tz = ctx.company.timezone;

  if (!ctx.is_owner) {
    return (
      <>
        <PageHeader icon={CreditCard} title="Your plan" />
        <Alert tone="warn">Only the restaurant owner can see and pay the plan.</Alert>
      </>
    );
  }

  const after = () => {
    void reload();
    void refresh();
  };

  return (
    <>
      <PageHeader
        icon={CreditCard}
        title="Your plan"
        description="What you pay, until when, invoices to pay, and changing plan. This page works even when the back office is read-only."
        actions={
          data && (
            <>
              {data.pending.length > 0 && (
                <Button icon={BadgeCheck} onClick={() => setPaid(true)}>
                  I have paid
                </Button>
              )}
              <Button tone="neutral" icon={ArrowLeftRight} onClick={() => setChange(true)}>
                Change plan
              </Button>
              {data.subscription?.scheduled_plan && (
                <Button tone="neutral" icon={Undo2} onClick={() => setKeep(true)}>
                  Keep my plan
                </Button>
              )}
            </>
          )
        }
      />
      {error && !data && <LoadError error={error} onRetry={reload} />}
      {!data && !error && <Skeleton className="h-80" />}
      {data && (
        <>
          <Card title="Current plan">
            <dl className="grid gap-4 sm:grid-cols-3">
              <Fact label="Plan" value={<span className="text-lg">{data.subscription?.plan ?? "No plan"}</span>} />
              <Fact label="Price" value={data.subscription?.price ?? "—"} />
              <Fact label={data.subscription?.is_trial ? "Free trial until" : "Paid until"} value={dayLabel(data.subscription?.ends_at, { year: true })} />
            </dl>
            {data.subscription?.scheduled_plan && (
              <p className="mt-4 rounded-2xl bg-[var(--warn-bg)] px-4 py-3 text-sm text-[var(--warn)]">
                Moves to <strong>{data.subscription.scheduled_plan}</strong> on {dayLabel(data.subscription.ends_at, { year: true })} (downgrade, no refund).
              </p>
            )}
            <p className="mt-4 text-sm text-[var(--muted)]">
              <a href={data.terms_url} target="_blank" rel="noopener" className="font-semibold underline">
                Terms and conditions
              </a>{" "}
              (version {data.terms_version})
            </p>
          </Card>

          {data.pending.map((inv) => (
            <Card key={inv.id} className={inv.proof_sent_at ? "" : "border-[var(--warn)]"}>
              <div className="flex flex-wrap items-start gap-3">
                <TriangleAlert className={`mt-0.5 size-5 ${inv.proof_sent_at ? "text-[var(--muted)]" : "text-[var(--warn)]"}`} />
                <div className="min-w-0 flex-1">
                  <p className="font-bold">
                    {inv.number} · {inv.amount}
                  </p>
                  <p className="text-sm text-[var(--muted)]">
                    {inv.kind} · due {dayLabel(inv.due_at, { year: true })}
                    {inv.proof_sent_at && ` · payment sent ${dateTime(inv.proof_sent_at, tz)}, waiting for Roumdoul to confirm`}
                  </p>
                  <dl className="mt-3 grid gap-3 sm:grid-cols-2">
                    <Fact label="For" value={`${inv.plan} (${inv.interval}), ${dayLabel(inv.period_starts_at, { year: true })} – ${dayLabel(inv.period_ends_at, { year: true })}`} />
                    <Fact label="Amount" value={inv.description ?? inv.amount} />
                  </dl>
                </div>
                {inv.proof_sent_at ? <Badge>Checking</Badge> : <Badge tone="warn">To pay</Badge>}
              </div>
            </Card>
          ))}

          {data.pending.length > 0 && (
            <Card title="How to pay" description='Scan with ABA or any KHQR bank app, then tap "I have paid" and add the screenshot.'>
              <div className="grid gap-6 md:grid-cols-[260px_1fr]">
                {data.payment.qr_url ? <img src={data.payment.qr_url} alt="Roumdoul payment QR" className="w-full max-w-[260px] rounded-2xl bg-white p-3 shadow-card" /> : <p className="text-sm text-[var(--muted)]">Ask the Roumdoul team for the payment QR.</p>}
                <dl className="flex flex-col gap-4">
                  <Fact label="Account name" value={data.payment.account_name ?? "—"} />
                  <div>
                    <dt className="text-xs font-semibold text-[var(--muted)]">Account number</dt>
                    <dd className="flex items-center gap-2 font-semibold">
                      {data.payment.account_number ?? "—"}
                      {data.payment.account_number && (
                        <button
                          type="button"
                          className="rounded-full p-1.5 text-[var(--muted)] hover:bg-[var(--chip)]"
                          aria-label="Copy account number"
                          onClick={() => {
                            void navigator.clipboard?.writeText(data.payment.account_number ?? "");
                            notify("Account number copied.", { tone: "info" });
                          }}
                        >
                          <Copy className="size-4" />
                        </button>
                      )}
                    </dd>
                  </div>
                  {data.payment.note && <p className="text-sm">{data.payment.note}</p>}
                  <Fact label="Questions?" value={[data.payment.support_phone, data.payment.support_telegram].filter(Boolean).join(" · ") || "—"} />
                </dl>
              </div>
            </Card>
          )}

          {data.history.length > 0 && (
            <Card title="Past invoices" padded={false}>
              <ul className="divide-y divide-[var(--line)]">
                {data.history.map((inv) => (
                  <li key={inv.id} className="flex flex-wrap items-center gap-3 px-5 py-3 text-sm sm:px-6">
                    <span className="font-semibold">{inv.number}</span>
                    <span className="text-[var(--muted)]">
                      {inv.kind} · {inv.plan}
                    </span>
                    <span className="ml-auto font-semibold">{inv.amount}</span>
                    <Badge tone={inv.status === "paid" ? "brand" : "neutral"}>
                      {inv.status_label}
                      {inv.paid_at ? ` ${dayLabel(inv.paid_at, { year: true })}` : ""}
                    </Badge>
                    {inv.void_reason && <span className="w-full text-xs text-[var(--muted)]">{inv.void_reason}</span>}
                  </li>
                ))}
              </ul>
            </Card>
          )}
        </>
      )}
      {paid && data && <PaidSheet invoices={data.pending} onClose={() => setPaid(false)} onSaved={after} />}
      {change && data && <ChangeSheet data={data} onClose={() => setChange(false)} onSaved={after} />}
      {keep && (
        <Confirm
          title="Keep your current plan?"
          text="Cancel the planned downgrade and stay on your current plan."
          confirmLabel="Keep my plan"
          danger={false}
          onClose={() => setKeep(false)}
          onConfirm={async () => {
            const r = await api<{ message: string }>("plan/keep", { method: "POST" });
            notify(r.message);
            after();
          }}
        />
      )}
    </>
  );
}

function PaidSheet({ invoices, onClose, onSaved }: { invoices: Invoice[]; onClose: () => void; onSaved: () => void }) {
  const { slug, notify } = useOffice();
  const [proof, setProof] = useState<File | null | undefined>(undefined);
  const form = useForm({ invoice_id: String(invoices[0]?.id ?? ""), note: "" });
  return (
    <FormSheet
      title="I have paid"
      description="Send us the screenshot of your transfer. The Roumdoul team checks it and confirms, usually the same day."
      size="md"
      submitLabel="Send"
      busy={form.busy}
      error={form.error}
      onClose={onClose}
      onSubmit={() =>
        form.submit(async () => {
          const r = await officeUpload<{ message: string }>(`c/${slug}/plan/proof`, form.values, { proof: proof ?? undefined }, true);
          notify(r.message);
          onSaved();
        })
      }
    >
      <SelectField label="Invoice" value={form.values.invoice_id} onChange={(v) => form.set("invoice_id", v)} options={invoices.map((i) => ({ value: i.id, label: `${i.number} · ${i.amount}` }))} />
      <div className="max-w-xs">
        <ImageField label="Screenshot of the transfer" url={null} file={proof} onChange={setProof} aspect="aspect-[3/4]" maxMb={4} error={form.errors.proof} />
      </div>
      <TextField label="Note (optional)" placeholder="e.g. paid from Sokha's account" maxLength={255} value={form.values.note} onChange={(v) => form.set("note", v)} />
    </FormSheet>
  );
}

type Quote = { kind: string; summary: string; amount: number; currency: string; reminders: string[]; needs_terms: boolean };

function ChangeSheet({ data, onClose, onSaved }: { data: PlanData; onClose: () => void; onSaved: () => void }) {
  const { api, notify } = useOffice();
  const form = useForm({ plan_id: String(data.subscription?.plan_id ?? ""), interval: (data.subscription?.interval === "yearly" ? "yearly" : "monthly") as "monthly" | "yearly", accept_terms: false });
  const [quote, setQuote] = useState<Quote | null>(null);
  const v = form.values;

  useEffect(() => {
    if (!v.plan_id) return;
    let live = true;
    api<Quote>(`plan/quote?plan_id=${v.plan_id}&interval=${v.interval}`)
      .then((q) => live && setQuote(q))
      .catch(() => live && setQuote(null));
    return () => {
      live = false;
    };
  }, [api, v.plan_id, v.interval]);

  return (
    <FormSheet
      title="Change plan"
      description="Upgrade: starts once paid, you pay only the difference for the days left. Downgrade: starts at your next renewal, no refund. Pay-per-order plans: please call us."
      size="lg"
      submitLabel="Confirm"
      busy={form.busy}
      error={form.error}
      onClose={onClose}
      onSubmit={() =>
        form.submit(async () => {
          const r = await api<{ message: string }>("plan/change", { method: "POST", body: { ...v, plan_id: Number(v.plan_id) } });
          notify(r.message);
          onSaved();
        })
      }
    >
      <FieldShell label="New plan">
        <div className="grid gap-2 sm:grid-cols-2">
          {data.plans.map((p) => (
            <button key={p.id} type="button" onClick={() => form.set("plan_id", String(p.id))} className={`rounded-2xl border-2 px-4 py-3 text-left transition ${v.plan_id === String(p.id) ? "border-[var(--brand)] bg-[var(--brand-soft)]" : "border-[var(--line)] hover:border-[var(--muted)]"}`}>
              <span className="block font-bold">{p.name}</span>
              <span className="block text-sm text-[var(--muted)]">{v.interval === "yearly" ? p.yearly : p.monthly}</span>
            </button>
          ))}
        </div>
      </FieldShell>
      <Segmented label="Pay" value={v.interval} onChange={(x) => form.set("interval", x)} options={[{ value: "monthly", label: "Monthly" }, { value: "yearly", label: "Yearly" }]} />
      {quote && (
        <Alert tone={quote.kind === "none" ? "warn" : "brand"} title="What happens">
          {quote.summary}
        </Alert>
      )}
      {quote?.needs_terms && (
        <div className="flex flex-col gap-3 rounded-2xl border border-[var(--line)] p-4">
          <p className="text-sm font-bold">Before you confirm</p>
          <ul className="list-disc space-y-1 pl-5 text-sm text-[var(--muted)]">
            {quote.reminders.map((r) => (
              <li key={r}>{r}</li>
            ))}
          </ul>
          <Checkbox
            checked={v.accept_terms}
            onChange={(x) => form.set("accept_terms", x)}
            label={
              <>
                I have read and agree to the{" "}
                <a href={data.terms_url} target="_blank" rel="noopener" className="font-semibold underline">
                  Terms and conditions
                </a>{" "}
                (version {data.terms_version}).
              </>
            }
          />
          {form.errors.accept_terms && <p className="text-xs font-semibold text-[var(--danger)]">{form.errors.accept_terms}</p>}
        </div>
      )}
    </FormSheet>
  );
}
