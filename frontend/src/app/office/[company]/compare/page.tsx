"use client";

import { GitCompareArrows } from "lucide-react";
import { useState } from "react";
import { HeatGrid } from "@/components/office/charts";
import { useOffice, useOfficeData } from "@/components/office/context";
import { Card, DataTable, LoadError, Locked, PageHeader, Stat, StatGrid } from "@/components/office/kit";
import { Tabs } from "@/components/ui";
import { dayLabel, money } from "@/lib/office";

type Totals = { net: number; bills: number; orders: number; cancelled: number; discounts: number; items: number; average: number };
type BranchRow = { id: number; name: string; is_active: boolean; now: Totals; before: Totals; change: number | null; best: { name: string; quantity: number; amount: number }[]; heat: number[][] };
type Data = {
  period: string;
  periods: Record<string, string>;
  range: { from: string; to: string; before_from: string; before_to: string };
  days: number;
  total: { net: number; bills: number; cancelled: number; discounts: number; change: number | null };
  branches: BranchRow[];
  hours: number[];
};

function Change({ value }: { value: number | null }) {
  if (value === null) return <span className="text-[var(--muted)]">—</span>;
  if (value === 0) return <span className="text-[var(--muted)]">0%</span>;
  return <span className={`font-semibold ${value > 0 ? "text-[var(--brand)]" : "text-[var(--danger)]"}`}>{value > 0 ? `▲ ${value}%` : `▼ ${Math.abs(value)}%`}</span>;
}

export default function ComparePage() {
  const { ctx, allowed } = useOffice();
  const [period, setPeriod] = useState("7");
  const { data, error, reload, loading } = useOfficeData<Data>(allowed("multi_branch_reports") ? `compare?period=${period}` : null);
  const m = (v: number) => money(v, ctx.company.currency);

  if (!allowed("multi_branch_reports")) {
    return (
      <>
        <PageHeader icon={GitCompareArrows} title="Compare branches" />
        <Locked feature="multi_branch_reports" />
      </>
    );
  }

  const leader = data ? [...data.branches].sort((a, b) => b.now.net - a.now.net)[0] : null;

  return (
    <>
      <PageHeader
        icon={GitCompareArrows}
        title="Compare branches"
        description={data ? `${dayLabel(data.range.from, { year: false })} – ${dayLabel(data.range.to, { year: true })} · compared with ${dayLabel(data.range.before_from, { year: false })} – ${dayLabel(data.range.before_to, { year: false })}` : "Every branch side by side, against the same length of time before."}
        actions={data && <Tabs label="Period" value={period} onChange={setPeriod} tabs={Object.entries(data.periods).map(([key, label]) => ({ key, label }))} />}
      />
      {error && !data && <LoadError error={error} onRetry={reload} />}
      {data && (
        <div className={`flex flex-col gap-6 transition-opacity ${loading ? "opacity-60" : ""}`}>
          <StatGrid>
            <Stat
              label="Sales, all branches"
              value={m(data.total.net)}
              sub={data.total.change === null ? "Nothing to compare with" : data.total.change >= 0 ? `Up ${data.total.change}% on the ${data.days} days before` : `Down ${Math.abs(data.total.change)}% on the ${data.days} days before`}
              subTone={data.total.change === null ? undefined : data.total.change >= 0 ? "success" : "danger"}
            />
            <Stat label="Paid bills" value={data.total.bills} />
            <Stat label="Average bill" value={m(data.total.bills ? Math.floor(data.total.net / data.total.bills) : 0)} />
            <Stat label="Top branch" value={leader && leader.now.net > 0 ? leader.name : "—"} sub={leader && leader.now.net > 0 && data.total.net > 0 ? `${Math.round((leader.now.net * 100) / data.total.net)}% of all sales` : undefined} />
          </StatGrid>
          <DataTable
            rows={data.branches}
            rowKey={(r) => r.id}
            footer
            empty={{ icon: GitCompareArrows, title: "No branches" }}
            columns={[
              { key: "n", label: "Branch", render: (r) => <span className="font-semibold">{r.name}{!r.is_active && <span className="block text-xs font-normal text-[var(--muted)]">Switched off</span>}</span>, foot: "All branches" },
              { key: "s", label: "Sales", align: "end", render: (r) => <span className="font-bold tabular-nums">{m(r.now.net)}</span>, foot: m(data.total.net) },
              { key: "c", label: "vs before", align: "end", render: (r) => <Change value={r.change} />, foot: <Change value={data.total.change} /> },
              { key: "b", label: "Bills", align: "end", from: "sm", render: (r) => r.now.bills, foot: data.total.bills },
              { key: "a", label: "Average bill", align: "end", from: "md", render: (r) => <span>{m(r.now.average)}{r.before.average ? <span className="block text-xs text-[var(--muted)]">was {m(r.before.average)}</span> : null}</span> },
              {
                key: "x",
                label: "Cancelled",
                align: "end",
                from: "md",
                render: (r) => {
                  const rate = r.now.orders + r.now.cancelled > 0 ? Math.round((r.now.cancelled * 100) / (r.now.orders + r.now.cancelled)) : 0;
                  return <span className={rate >= 10 ? "text-[var(--danger)]" : ""}>{r.now.cancelled}{r.now.cancelled ? <span className="block text-xs">{rate}% of orders</span> : null}</span>;
                },
                foot: data.total.cancelled,
              },
              { key: "d", label: "Discounts", align: "end", from: "lg", render: (r) => (r.now.discounts ? m(r.now.discounts) : "—"), foot: m(data.total.discounts) },
              { key: "best", label: "Best seller", from: "lg", render: (r) => r.best[0]?.name ?? "—" },
            ]}
          />
          <div className="grid gap-6 lg:grid-cols-2">
            {data.branches.map((b) => (
              <Card key={b.id} title={b.name} description="Best sellers and busy hours (orders per weekday and hour).">
                <ol className="mb-5 flex flex-col gap-1.5 text-sm">
                  {b.best.length === 0 && <li className="text-[var(--muted)]">No sales in this period.</li>}
                  {b.best.map((it, i) => (
                    <li key={it.name + i} className="flex items-center gap-3">
                      <span className="w-4 text-xs font-bold text-[var(--muted)]">{i + 1}</span>
                      <span className="flex-1 truncate">{it.name}</span>
                      <span className="tabular-nums">× {it.quantity}</span>
                      <span className="w-20 text-right font-semibold tabular-nums">{m(it.amount)}</span>
                    </li>
                  ))}
                </ol>
                <HeatGrid hours={data.hours} rows={b.heat} />
              </Card>
            ))}
          </div>
        </div>
      )}
    </>
  );
}
