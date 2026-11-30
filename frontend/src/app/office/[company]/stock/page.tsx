"use client";

import { ChartLine, Download } from "lucide-react";
import { useState } from "react";
import { CompareLine } from "@/components/office/charts";
import { useOffice, useOfficeData } from "@/components/office/context";
import { FormSheet, SelectField, TextField, useForm } from "@/components/office/form";
import { Card, FilterBar, FilterSelect, LoadError, Locked, PageHeader, Skeleton, Stat, StatGrid } from "@/components/office/kit";
import { Badge, Button, Tabs } from "@/components/ui";
import { daysAgo, money, officeDownload, query } from "@/lib/office";

type Summary = {
  stock_value: number;
  used: number;
  used_prev: number;
  waste: number;
  waste_prev: number;
  purchases: number;
  purchases_prev: number;
  count_fix: number;
  food_cost_bp: number | null;
  food_cost_bp_prev: number | null;
  items_tracked: number;
  out_of_stock: number;
};
type Alert = { level: "high" | "medium" | "low"; kind: string; title: string; text: string; ingredient: string; branch?: string; batch_code: string | null };
type Data =
  | { locked: true; hint: string }
  | {
      locked: false;
      days: number;
      summary: Summary;
      daily: { labels: string[]; now: number[]; prev: number[] };
      top: { ingredient_id: number; name: string; used_text: string; value: number; value_prev: number }[];
      alerts: Alert[];
      alert_counts: { high: number; medium: number; low: number };
      many_branches: boolean;
    };

export default function StockPage() {
  const { ctx } = useOffice();
  const [days, setDays] = useState("7");
  const [branch, setBranch] = useState("");
  const [level, setLevel] = useState<"high" | "medium" | "low">("high");
  const [exporting, setExporting] = useState(false);
  const { data, error, reload, loading } = useOfficeData<Data>(`stock${query({ days, branch })}`, { poll: 60_000 });
  const m = (v: number) => money(v, ctx.company.currency);
  const vs = (now: number, prev: number, upIsBad = true): [string, "success" | "danger" | undefined] => {
    if (prev === 0) return [now === 0 ? `Same as the ${days} days before` : `Nothing the ${days} days before`, undefined];
    const pct = Math.round(((now - prev) * 100) / prev);
    return [`${pct >= 0 ? "+" : ""}${pct}% vs the ${days} days before`, pct === 0 ? undefined : pct > 0 === upIsBad ? "danger" : "success"];
  };

  return (
    <>
      <PageHeader
        icon={ChartLine}
        title="Stock"
        description="Staff add items, stock in, waste and counts on the staff Stock screen. Here you only watch."
        actions={
          data && !data.locked && (
            <Button tone="neutral" icon={Download} onClick={() => setExporting(true)}>
              Export
            </Button>
          )
        }
      />
      <Locked feature="inventory" />
      {error && !data && <LoadError error={error} onRetry={reload} />}
      {data && !data.locked && (
        <div className={`flex flex-col gap-6 transition-opacity ${loading ? "opacity-70" : ""}`}>
          <FilterBar>
            <FilterSelect label="Period" value={days} onChange={setDays} options={[7, 14, 30, 90].map((d) => ({ value: d, label: `Last ${d} days` }))} />
            {ctx.branches.length > 1 && <FilterSelect label="Branch" value={branch} onChange={setBranch} options={[{ value: "", label: "All my branches" }, ...ctx.branches.map((b) => ({ value: b.id, label: b.name }))]} />}
          </FilterBar>
          <StatGrid cols={3}>
            <Stat label="Stock value now" value={m(data.summary.stock_value)} tone={data.summary.out_of_stock ? "warn" : "success"} sub={`${data.summary.items_tracked} items · ${data.summary.out_of_stock} out of stock`} />
            {(() => {
              const [t, tone] = vs(data.summary.used, data.summary.used_prev, false);
              return <Stat label={`Used by sales (last ${days} days)`} value={m(data.summary.used)} sub={t} subTone={tone} />;
            })()}
            <Stat
              label="Food cost"
              value={data.summary.food_cost_bp === null ? "—" : `${(data.summary.food_cost_bp / 100).toFixed(1)}%`}
              sub={data.summary.food_cost_bp_prev !== null ? `Was ${(data.summary.food_cost_bp_prev / 100).toFixed(1)}% · what was used ÷ what guests paid` : "What was used ÷ what guests paid"}
            />
            {(() => {
              const [t, tone] = vs(data.summary.waste, data.summary.waste_prev);
              return <Stat label="Waste" value={m(data.summary.waste)} sub={t} subTone={tone} />;
            })()}
            <Stat label="Bought (stock in)" value={m(data.summary.purchases)} sub={vs(data.summary.purchases, data.summary.purchases_prev)[0]} />
            <Stat
              label="Count differences"
              value={`${data.summary.count_fix < 0 ? "−" : ""}${m(Math.abs(data.summary.count_fix))}`}
              tone={data.summary.count_fix < 0 ? "danger" : "neutral"}
              sub={data.summary.count_fix < 0 ? "Missing on the shelf" : data.summary.count_fix > 0 ? "Found more than the system had" : "Counts matched"}
            />
          </StatGrid>
          <Card title={`Stock used per day (last ${days} days vs before)`}>
            <CompareLine labels={data.daily.labels} now={data.daily.now} before={data.daily.prev} format={m} />
          </Card>
          <div className="grid gap-6 xl:grid-cols-2">
            <Card
              title="Alerts"
              description="High = expired or out of stock. Medium and Low warn before a use-by date or minimum."
              actions={
                <Tabs
                  label="Alert level"
                  value={level}
                  onChange={setLevel}
                  tabs={[
                    { key: "high", label: "High", count: data.alert_counts.high, dot: "bg-[var(--danger)]" },
                    { key: "medium", label: "Medium", count: data.alert_counts.medium, dot: "bg-[var(--warn)]" },
                    { key: "low", label: "Low", count: data.alert_counts.low, dot: "bg-[var(--muted)]" },
                  ]}
                />
              }
            >
              <ul className="flex flex-col divide-y divide-[var(--line)]">
                {data.alerts.filter((a) => a.level === level).length === 0 && <li className="py-6 text-center text-sm text-[var(--muted)]">Nothing here. Well done.</li>}
                {data.alerts
                  .filter((a) => a.level === level)
                  .map((a, i) => (
                    <li key={i} className="flex items-start gap-3 py-3">
                      <Badge tone={a.level === "high" ? "danger" : a.level === "medium" ? "warn" : "neutral"}>{a.title}</Badge>
                      <span className="min-w-0 flex-1">
                        <span className="block font-semibold">{a.ingredient}{data.many_branches && a.branch ? <span className="font-normal text-[var(--muted)]"> · {a.branch}</span> : null}</span>
                        <span className="block text-sm text-[var(--muted)]">{a.text}</span>
                      </span>
                    </li>
                  ))}
              </ul>
            </Card>
            <Card title={`Most used (last ${days} days)`} padded={false}>
              {data.top.length === 0 ? (
                <p className="px-6 pb-6 text-sm text-[var(--muted)]">No sales used stock in this period.</p>
              ) : (
                <table className="w-full text-sm">
                  <thead className="text-xs text-[var(--muted)] uppercase">
                    <tr>
                      <th className="px-6 py-2 text-left">Item</th>
                      <th className="px-3 py-2 text-right">Used</th>
                      <th className="px-6 py-2 text-right">Value</th>
                    </tr>
                  </thead>
                  <tbody>
                    {data.top.map((t) => (
                      <tr key={t.ingredient_id} className="border-t border-[var(--line)]">
                        <td className="px-6 py-2.5 font-semibold">{t.name}</td>
                        <td className="px-3 py-2.5 text-right">{t.used_text}</td>
                        <td className="px-6 py-2.5 text-right tabular-nums">
                          {m(t.value)}
                          <span className="block text-xs text-[var(--muted)]">was {m(t.value_prev)}</span>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              )}
            </Card>
          </div>
        </div>
      )}
      {!data && !error && <Skeleton className="h-96" />}
      {exporting && <StockExport onClose={() => setExporting(false)} />}
    </>
  );
}

function StockExport({ onClose }: { onClose: () => void }) {
  const { slug, notify } = useOffice();
  const form = useForm({ type: "items", format: "xlsx", from: daysAgo(29), to: daysAgo(0) });
  return (
    <FormSheet
      title="Export to Excel or CSV"
      size="md"
      submitLabel="Download"
      busy={form.busy}
      error={form.error}
      onClose={onClose}
      onSubmit={() =>
        form.submit(async () => {
          const v = form.values;
          await officeDownload(`c/${slug}/stock/export${query({ type: v.type, format: v.format, ...(v.type === "movements" ? { from: v.from, to: v.to } : {}) })}`, `${v.type}.${v.format}`);
          notify("Your file is downloading.");
        })
      }
    >
      <SelectField label="What" value={form.values.type} onChange={(t) => form.set("type", t)} options={[{ value: "items", label: "Stock items with stock per branch" }, { value: "recipes", label: "Recipes" }, { value: "movements", label: "Stock movements (every change)" }]} />
      <SelectField label="Format" value={form.values.format} onChange={(f) => form.set("format", f)} options={[{ value: "xlsx", label: "Excel (.xlsx)" }, { value: "csv", label: "CSV" }]} />
      {form.values.type === "movements" && (
        <div className="grid gap-4 sm:grid-cols-2">
          <TextField label="From" type="date" value={form.values.from} onChange={(d) => form.set("from", d)} />
          <TextField label="To" type="date" value={form.values.to} onChange={(d) => form.set("to", d)} />
        </div>
      )}
    </FormSheet>
  );
}
