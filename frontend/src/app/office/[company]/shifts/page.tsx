"use client";

import { Banknote } from "lucide-react";
import { useState } from "react";
import { useOffice, useOfficeData } from "@/components/office/context";
import { DataTable, Fact, FilterBar, FilterSelect, PageHeader, Stat, StatGrid } from "@/components/office/kit";
import Sheet from "@/components/sheet";
import { Alert, Badge, Button } from "@/components/ui";
import { dateTime, money, query, timeOnly, type Paged } from "@/lib/office";

type Row = {
  id: number;
  status: "open" | "closed";
  branch: string | null;
  cashier: string | null;
  opened_at: string;
  closed_at: string | null;
  expected_usd: number | null;
  expected_khr: number | null;
  counted_usd: number | null;
  counted_khr: number | null;
  difference_usd: number | null;
  difference_khr: number | null;
};

type Summary = Record<string, number> & { by_method: Record<string, { count: number; amount: number }> };
type Detail = {
  id: number;
  status: "open" | "closed";
  branch: string | null;
  opened_at: string;
  opened_by: string | null;
  closed_at: string | null;
  closed_by: string | null;
  note: string | null;
  summary: Summary;
  counted_usd: number | null;
  counted_khr: number | null;
  difference_usd: number | null;
  difference_khr: number | null;
  methods: { method: string; label: string; count: number; amount: number }[];
  movements: { id: number; type: "in" | "out"; amount: number; currency: "USD" | "KHR"; reason: string | null; user: string | null; at: string }[];
};

/** "$18.00 · 81,500៛" with a minus sign when short. */
function both(usd: number | null, khr: number | null): string {
  if (usd === null && khr === null) return "—";
  return `${money(usd ?? 0, "USD")} · ${money(khr ?? 0, "KHR")}`;
}

function plus(v: number, cur: "USD" | "KHR"): string {
  return `${v > 0 ? "+" : ""}${money(v, cur)}`;
}

export default function ShiftsPage() {
  const { ctx } = useOffice();
  const [page, setPage] = useState(1);
  const [status, setStatus] = useState("");
  const [branch, setBranch] = useState("");
  const [open, setOpen] = useState<number | null>(null);
  const list = useOfficeData<Paged<Row>>(`shifts${query({ page, status, branch })}`);
  const tz = ctx.company.timezone;

  return (
    <>
      <PageHeader icon={Banknote} title="Cash shifts" description="Cash drawer shifts, read-only. Cashiers open and close them on the staff Cashier screen." />
      <FilterBar>
        <FilterSelect label="Status" value={status} onChange={(v) => { setStatus(v); setPage(1); }} options={[{ value: "", label: "Open and closed" }, { value: "open", label: "Open" }, { value: "closed", label: "Closed" }]} />
        {ctx.branches.length > 1 && <FilterSelect label="Branch" value={branch} onChange={(v) => { setBranch(v); setPage(1); }} options={[{ value: "", label: "All branches" }, ...ctx.branches.map((b) => ({ value: b.id, label: b.name }))]} />}
      </FilterBar>
      <DataTable
        rows={list.data?.rows}
        loading={list.loading}
        error={list.error}
        onRetry={list.reload}
        rowKey={(r) => r.id}
        onRowClick={(r) => setOpen(r.id)}
        empty={{ icon: Banknote, title: "No cash shifts yet", text: "The cashier opens the cash drawer on the staff Cashier screen. Each shift shows here with its totals." }}
        page={list.data?.page}
        pages={list.data?.pages}
        total={list.data?.total}
        onPage={setPage}
        columns={[
          { key: "o", label: "Opened", render: (r) => <span className="font-semibold whitespace-nowrap">{dateTime(r.opened_at, tz)}</span> },
          { key: "c", label: "Closed", from: "md", render: (r) => (r.closed_at ? dateTime(r.closed_at, tz) : <span className="text-[var(--muted)]">Still open</span>) },
          { key: "b", label: "Branch", from: "lg", render: (r) => r.branch },
          { key: "who", label: "Cashier", from: "md", render: (r) => r.cashier ?? "—" },
          { key: "s", label: "Status", render: (r) => <Badge tone={r.status === "open" ? "warn" : "neutral"}>{r.status === "open" ? "Open" : "Closed"}</Badge> },
          { key: "e", label: "Expected cash", from: "lg", render: (r) => both(r.expected_usd, r.expected_khr) },
          { key: "n", label: "Counted", from: "xl", render: (r) => both(r.counted_usd, r.counted_khr) },
          {
            key: "d",
            label: "Difference",
            render: (r) => <span className={`font-bold whitespace-nowrap ${(r.difference_usd ?? 0) < 0 || (r.difference_khr ?? 0) < 0 ? "text-[var(--danger)]" : ""}`}>{both(r.difference_usd, r.difference_khr)}</span>,
          },
        ]}
      />
      {open && <ShiftSheet id={open} onClose={() => setOpen(null)} />}
    </>
  );
}

function ShiftSheet({ id, onClose }: { id: number; onClose: () => void }) {
  const { ctx } = useOffice();
  const { data, error } = useOfficeData<Detail>(`shifts/${id}`);
  const tz = ctx.company.timezone;
  const cur = ctx.company.currency;

  return (
    <Sheet label="Shift" onClose={onClose} size="xl">
      {!data ? (
        error ? <Alert>{error}</Alert> : <div className="skeleton h-96 rounded-3xl" />
      ) : (
        <ShiftBody data={data} tz={tz} cur={cur} onClose={onClose} />
      )}
    </Sheet>
  );
}

function ShiftBody({ data, tz, cur, onClose }: { data: Detail; tz: string; cur: "USD" | "KHR"; onClose: () => void }) {
  const s = data.summary;
  const du = data.difference_usd;
  const dk = data.difference_khr;
  const words = [du ? (du < 0 ? "Dollars short" : "Dollars over") : null, dk ? (dk < 0 ? "Riel short" : "Riel over") : null].filter(Boolean).join(", ");
  const [tone, word] =
    du === null && dk === null
      ? (["muted", data.status === "open" ? "Counted when the shift closes" : "Not counted"] as const)
      : (du ?? 0) < 0 || (dk ?? 0) < 0
        ? (["danger", words] as const)
        : words
          ? (["warn", words] as const)
          : (["success", "Exact"] as const);
  const takings = data.methods.reduce((a, r) => a + r.amount, 0);
  const lines: [string, string, string][] = [
    ["Opening count", "opening", ""],
    ["Cash received", "cash_received", "+ "],
    ["Change given", "change_given", "− "],
    ["Cash in", "cash_in", "+ "],
    ["Cash out", "cash_out", "− "],
    ["Cash refunded", "refunded", "− "],
  ];
  const cell = (v: number, c: "USD" | "KHR", sign: string) => (v === 0 ? <span className="text-[var(--muted)]">—</span> : `${sign}${money(Math.abs(v), c)}`);

  return (
    <>
      <header className="flex flex-wrap items-center gap-3 pr-10">
        <h2 className="text-xl font-bold">Shift {dateTime(data.opened_at, tz)}</h2>
        <Badge tone={data.status === "open" ? "warn" : "neutral"}>{data.status === "open" ? "Open" : "Closed"}</Badge>
      </header>
      <dl className="grid grid-cols-2 gap-3 rounded-2xl bg-[var(--surface-2)] p-4 text-sm sm:grid-cols-4">
        <Fact label="Branch" value={data.branch} />
        <Fact label="Opened" value={dateTime(data.opened_at, tz, true)} sub={data.opened_by} />
        <Fact label="Closed" value={data.closed_at ? dateTime(data.closed_at, tz, true) : "Still open"} sub={data.closed_by} />
        <Fact label="Note" value={data.note} />
      </dl>
      <StatGrid>
        <Stat label="Expected in drawer" value={money(s.expected_usd, "USD")} sub={money(s.expected_khr, "KHR")} />
        <Stat label="Counted" value={data.counted_usd === null ? "Not yet" : money(data.counted_usd, "USD")} sub={data.counted_khr === null ? undefined : money(data.counted_khr, "KHR")} tone={data.counted_usd === null ? "muted" : "neutral"} />
        <Stat label="Difference" value={du === null ? "—" : plus(du, "USD")} sub={dk === null ? word : `${plus(dk, "KHR")} · ${word}`} tone={tone} />
        <Stat label="Takings, all methods" value={money(takings, cur)} sub={`${data.methods.reduce((a, r) => a + r.count, 0)} payments`} />
      </StatGrid>
      <div className="grid gap-4 lg:grid-cols-2">
        <MiniTable
          title="Cash drawer"
          head={["", "Dollars", "Riel"]}
          rows={lines.map(([label, key, sign]) => [label, cell(s[`${key}_usd`], "USD", sign), cell(s[`${key}_khr`], "KHR", sign)])}
          foot={["= Expected in drawer", money(s.expected_usd, "USD"), money(s.expected_khr, "KHR")]}
        />
        <MiniTable
          title="Payments by method"
          head={["Method", "Count", "Amount"]}
          rows={data.methods.map((r) => [r.label, String(r.count), money(r.amount, cur)])}
          foot={["Total", String(data.methods.reduce((a, r) => a + r.count, 0)), money(takings, cur)]}
          empty="No payments in this shift."
        />
      </div>
      <MiniTable
        title="Cash in and out"
        head={["Time", "", "Reason", "Amount"]}
        rows={data.movements.map((mv) => [
          timeOnly(mv.at, tz),
          <Badge key="t" tone={mv.type === "in" ? "brand" : "warn"}>{mv.type === "in" ? "In" : "Out"}</Badge>,
          <span key="r">
            {mv.reason || "—"}
            {mv.user && <span className="block text-xs text-[var(--muted)]">{mv.user}</span>}
          </span>,
          <span key="a" className={`font-bold ${mv.type === "in" ? "text-[var(--brand)]" : "text-[var(--danger)]"}`}>
            {mv.type === "in" ? "+ " : "− "}
            {money(mv.amount, mv.currency)}
          </span>,
        ])}
        empty="No cash taken in or out during this shift."
      />
      <div className="flex justify-end">
        <Button tone="neutral" onClick={onClose}>
          Close
        </Button>
      </div>
    </>
  );
}

function MiniTable({ title, head, rows, foot, empty }: { title: string; head: string[]; rows: React.ReactNode[][]; foot?: React.ReactNode[]; empty?: string }) {
  return (
    <div className="overflow-hidden rounded-2xl border border-[var(--line)]">
      <p className="border-b border-[var(--line)] bg-[var(--surface-2)] px-4 py-2.5 text-sm font-bold">{title}</p>
      {rows.length === 0 ? (
        <p className="px-4 py-4 text-sm text-[var(--muted)]">{empty}</p>
      ) : (
        <table className="w-full text-sm">
          <thead className="text-xs text-[var(--muted)] uppercase">
            <tr>
              {head.map((h, i) => (
                <th key={i} className={`px-4 py-2 font-semibold ${i === head.length - 1 || (i > 0 && head.length === 3) ? "text-right" : "text-left"}`}>
                  {h}
                </th>
              ))}
            </tr>
          </thead>
          <tbody>
            {rows.map((r, i) => (
              <tr key={i} className="border-t border-[var(--line)]">
                {r.map((c, j) => (
                  <td key={j} className={`px-4 py-2.5 tabular-nums ${j === r.length - 1 || (j > 0 && r.length === 3) ? "text-right" : ""}`}>
                    {c}
                  </td>
                ))}
              </tr>
            ))}
          </tbody>
          {foot && (
            <tfoot>
              <tr className="border-t-2 border-[var(--line)] bg-[var(--surface-2)] font-bold">
                {foot.map((c, j) => (
                  <td key={j} className={`px-4 py-2.5 tabular-nums ${j === foot.length - 1 || (j > 0 && foot.length === 3) ? "text-right" : ""}`}>
                    {c}
                  </td>
                ))}
              </tr>
            </tfoot>
          )}
        </table>
      )}
    </div>
  );
}
