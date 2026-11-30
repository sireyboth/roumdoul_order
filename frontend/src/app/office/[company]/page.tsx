"use client";

import Link from "next/link";
import { ArrowRight, Banknote, CircleCheck, Monitor, QrCode, ShoppingBag, TrendingUp, Utensils } from "lucide-react";
import { BarChart, Donut, Sparkline } from "@/components/office/charts";
import { useOffice, useOfficeData } from "@/components/office/context";
import { Card, LoadError, Skeleton, Stat, StatGrid } from "@/components/office/kit";
import { buttonClass } from "@/components/ui";
import { money } from "@/lib/office";

type Dashboard = {
  today: string;
  now: string;
  setup: { key: string; name: string; hint: string; done: boolean; page: string | null; go: string }[];
  stats: {
    today_net: number;
    today_bills: number;
    week_net: number;
    week_bills: number;
    week_change: number | null;
    open_tables: number;
    unpaid: number;
    today_cash: number;
    today_khqr: number;
    today_card: number;
    today_refunds: number;
    week_spark: number[];
  };
  chart: { date: string; net: number; bills: number }[];
  methods: { key: string; label: string; amount: number }[];
  best: { name: string; name_km: string | null; quantity: number; amount: number }[];
};

function greeting(now: string): string {
  const hour = Number(now.slice(11, 13));
  return hour < 12 ? "Good morning" : hour < 18 ? "Good afternoon" : "Good evening";
}

export default function TodayPage() {
  const { ctx, slug } = useOffice();
  const { data, error, reload } = useOfficeData<Dashboard>("dashboard", { poll: 30_000 });
  const cur = ctx.company.currency;
  const m = (v: number) => money(v, cur);
  const first = ctx.user.name.split(" ")[0];
  const trialDays = ctx.company.trial_days_left;

  return (
    <>
      <header className="anim-fade-up flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
          <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
            {data ? greeting(data.now) : "Hello"}
            {first ? `, ${first}` : ""}
          </h1>
          <p className="mt-1 text-sm text-[var(--muted)]">
            {ctx.company.name} · {new Date().toLocaleDateString("en-GB", { weekday: "long", day: "numeric", month: "long", year: "numeric", timeZone: ctx.company.timezone })}
            {trialDays !== null && (
              <span className="ml-2 rounded-full bg-[var(--accent-soft)] px-2 py-0.5 text-xs font-bold text-[var(--warn)]">
                Free trial: {trialDays} {trialDays === 1 ? "day" : "days"} left
              </span>
            )}
          </p>
        </div>
        <div className="flex flex-wrap gap-2">
          <a href={ctx.staff_url} target="_blank" rel="noopener" className={buttonClass("brand")}>
            <Monitor className="size-[18px]" aria-hidden />
            Open staff screens
          </a>
          <Link href={`/office/${slug}/tables`} className={buttonClass("neutral")}>
            <QrCode className="size-[18px]" aria-hidden />
            Tables & QR codes
          </Link>
        </div>
      </header>

      {error && !data && <LoadError error={error} onRetry={reload} />}

      {data && <Setup slug={slug} steps={data.setup} />}

      {data ? (
        <StatGrid>
          <Stat
            label="Sales today"
            value={m(data.stats.today_net)}
            tone="success"
            icon={ShoppingBag}
            sub={
              <span className="flex items-center justify-between gap-2">
                <span>
                  {data.stats.today_bills} bills{data.stats.today_bills ? ` · avg ${m(Math.floor(data.stats.today_net / data.stats.today_bills))}` : ""}
                </span>
                <Sparkline values={data.stats.week_spark} className="h-6 w-16" />
              </span>
            }
          />
          <Stat
            label="Last 7 days"
            value={m(data.stats.week_net)}
            icon={TrendingUp}
            sub={data.stats.week_change === null ? `${data.stats.week_bills} bills` : `${data.stats.week_change >= 0 ? "+" : ""}${data.stats.week_change}% vs the 7 days before`}
            subTone={data.stats.week_change === null ? undefined : data.stats.week_change >= 0 ? "success" : "danger"}
          />
          <Stat label="Tables open now" value={data.stats.open_tables} icon={Utensils} sub={data.stats.open_tables ? `${m(data.stats.unpaid)} not paid yet` : "No one waiting to pay"} />
          <Stat
            label="Cash today"
            value={m(data.stats.today_cash)}
            icon={Banknote}
            sub={`KHQR ${m(data.stats.today_khqr)}${data.stats.today_card ? ` · Card ${m(data.stats.today_card)}` : ""}${data.stats.today_refunds ? ` · Refunds ${m(data.stats.today_refunds)}` : ""}`}
          />
        </StatGrid>
      ) : (
        !error && (
          <StatGrid>
            {[0, 1, 2, 3].map((i) => (
              <Skeleton key={i} className="h-28" />
            ))}
          </StatGrid>
        )
      )}

      {data && (
        <div className="grid gap-6 xl:grid-cols-[1.6fr_1fr]">
          <Card title="Sales, last 14 days" description="Paid bills per business day.">
            <BarChart
              data={data.chart.map((d) => ({ label: new Date(`${d.date}T00:00:00`).toLocaleDateString("en-GB", { weekday: "short", day: "numeric" }), value: d.net, sub: `${d.bills} bills` }))}
              format={m}
            />
          </Card>
          <Card title="Payment methods" description="Last 7 days.">
            <Donut data={data.methods.map((x) => ({ label: x.label, value: x.amount }))} format={m} />
          </Card>
        </div>
      )}

      {data && (
        <Card
          title="Best sellers, last 7 days"
          actions={
            <Link href={`/office/${slug}/daily-sales`} className="flex items-center gap-1 text-sm font-semibold text-[var(--brand)] hover:underline">
              Daily sales <ArrowRight className="size-4" />
            </Link>
          }
          padded={false}
        >
          {data.best.length === 0 ? (
            <p className="px-6 pb-6 text-sm text-[var(--muted)]">No sales yet in the last 7 days.</p>
          ) : (
            <ol className="divide-y divide-[var(--line)]">
              {data.best.map((b, i) => {
                const top = data.best[0].quantity || 1;
                return (
                  <li key={b.name + i} className="flex items-center gap-4 px-5 py-3 sm:px-6">
                    <span className="w-5 text-sm font-bold text-[var(--muted)] tabular-nums">{i + 1}</span>
                    <span className="min-w-0 flex-1">
                      <span className="block truncate font-semibold">{b.name}</span>
                      <span className="mt-1 block h-1.5 overflow-hidden rounded-full bg-[var(--chip)]">
                        <span className="block h-full rounded-full bg-[var(--brand)]" style={{ width: `${(b.quantity * 100) / top}%` }} />
                      </span>
                    </span>
                    <span className="w-16 text-right text-sm tabular-nums">× {b.quantity}</span>
                    <span className="w-24 text-right font-semibold tabular-nums">{m(b.amount)}</span>
                  </li>
                );
              })}
            </ol>
          )}
        </Card>
      )}
    </>
  );
}

/** "Get ready to take QR orders": hides once every step is done. */
function Setup({ slug, steps }: { slug: string; steps: Dashboard["setup"] }) {
  const done = steps.filter((s) => s.done).length;
  if (done === steps.length) return null;
  const next = steps.findIndex((s) => !s.done);

  return (
    <Card title="Get ready to take QR orders" description={`${done} of ${steps.length} done. Do them in this order.`}>
      <div className="mb-5 h-2 overflow-hidden rounded-full bg-[var(--chip)]">
        <div className="h-full rounded-full bg-[var(--brand)] transition-all" style={{ width: `${(done * 100) / steps.length}%` }} />
      </div>
      <ol className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
        {steps.map((s, i) => (
          <li key={s.key} className={`flex items-start gap-3 rounded-2xl border p-4 ${i === next ? "border-[var(--brand)] bg-[var(--brand-soft)]" : "border-[var(--line)]"}`}>
            {s.done ? (
              <CircleCheck className="mt-0.5 size-6 shrink-0 text-[var(--brand)]" aria-label="Done" />
            ) : (
              <span className="grid size-6 shrink-0 place-items-center rounded-full border-2 border-[var(--line)] text-xs font-bold text-[var(--muted)]">{i + 1}</span>
            )}
            <div className="min-w-0 flex-1">
              <p className={`font-semibold ${s.done ? "text-[var(--muted)] line-through" : ""}`}>
                {s.name}
                {i === next && <span className="ml-2 rounded-full bg-[var(--brand)] px-2 py-0.5 text-[10px] font-bold text-white uppercase dark:text-[#06140f]">Next</span>}
              </p>
              <p className="mt-0.5 text-sm text-[var(--muted)]">{s.hint}</p>
              {!s.done && s.page && (
                <Link href={`/office/${slug}/${s.page}`} className="mt-2 inline-flex items-center gap-1 text-sm font-semibold text-[var(--brand)] hover:underline">
                  {s.go} <ArrowRight className="size-4" />
                </Link>
              )}
            </div>
          </li>
        ))}
      </ol>
    </Card>
  );
}
