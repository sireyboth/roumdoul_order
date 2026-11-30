"use client";

import { ChartColumn, Download } from "lucide-react";
import { useState } from "react";
import { useOffice, useOfficeData } from "@/components/office/context";
import { FormSheet, SelectField, TextField, useForm } from "@/components/office/form";
import { DataTable, DateInput, FilterBar, FilterSelect, Locked, PageHeader } from "@/components/office/kit";
import { Button } from "@/components/ui";
import { dayLabel, daysAgo, money, officeDownload, query, type Paged } from "@/lib/office";

type Fields = { bills_count: number; orders_count: number; net: number; cash: number; khqr: number; card: number; discounts: number; refunds: number; service_charge: number; vat: number; cancelled_count: number };
type Row = Fields & { id: number; business_date: string; branch: string | null };
type Data = Paged<Row, { totals: Fields; exports: Record<string, string>; can_export: boolean }>;

export default function DailySalesPage() {
  const { ctx } = useOffice();
  const [page, setPage] = useState(1);
  const [branch, setBranch] = useState("");
  const [from, setFrom] = useState("");
  const [to, setTo] = useState("");
  const [exporting, setExporting] = useState<string | null>(null);
  const list = useOfficeData<Data>(`daily-sales${query({ page, branch, from, to })}`);
  const m = (v: number) => money(v, ctx.company.currency);
  const t = list.data?.totals;

  return (
    <>
      <PageHeader
        icon={ChartColumn}
        title="Daily sales"
        description="Paid bills per branch and business day. Download spreadsheets that open in Excel, Khmer included."
        actions={Object.entries(list.data?.exports ?? {}).map(([type, label]) => (
          <Button key={type} tone="neutral" size="sm" icon={Download} disabled={!list.data?.can_export} onClick={() => setExporting(type)}>
            {label}
          </Button>
        ))}
      />
      <Locked feature="export" />
      <FilterBar>
        {ctx.branches.length > 1 && <FilterSelect label="Branch" value={branch} onChange={(v) => { setBranch(v); setPage(1); }} options={[{ value: "", label: "All branches" }, ...ctx.branches.map((b) => ({ value: b.id, label: b.name }))]} />}
        <DateInput label="From" value={from} onChange={(v) => { setFrom(v); setPage(1); }} />
        <DateInput label="To" value={to} onChange={(v) => { setTo(v); setPage(1); }} />
      </FilterBar>
      <DataTable
        rows={list.data?.rows}
        loading={list.loading}
        error={list.error}
        onRetry={list.reload}
        rowKey={(r) => r.id}
        footer
        empty={{ icon: ChartColumn, title: "No sales yet", text: "Days appear here after the first bill is paid." }}
        page={list.data?.page}
        pages={list.data?.pages}
        total={list.data?.total}
        onPage={setPage}
        columns={[
          { key: "d", label: "Business day", render: (r) => <span className="font-semibold whitespace-nowrap">{dayLabel(r.business_date)}</span>, foot: "Total" },
          { key: "b", label: "Branch", from: "lg", render: (r) => r.branch },
          { key: "bills", label: "Bills", align: "end", from: "sm", render: (r) => r.bills_count, foot: t?.bills_count },
          { key: "net", label: "Net sales", align: "end", render: (r) => <span className="font-bold tabular-nums">{m(r.net)}</span>, foot: t && m(t.net) },
          { key: "cash", label: "Cash", align: "end", from: "md", render: (r) => m(r.cash), foot: t && m(t.cash) },
          { key: "khqr", label: "KHQR", align: "end", from: "md", render: (r) => m(r.khqr), foot: t && m(t.khqr) },
          { key: "card", label: "Card", align: "end", from: "xl", render: (r) => m(r.card), foot: t && m(t.card) },
          { key: "disc", label: "Discounts", align: "end", from: "lg", render: (r) => m(r.discounts), foot: t && m(t.discounts) },
          { key: "ref", label: "Refunds", align: "end", from: "lg", render: (r) => m(r.refunds), foot: t && m(t.refunds) },
          { key: "svc", label: "Service", align: "end", from: "xl", render: (r) => m(r.service_charge), foot: t && m(t.service_charge) },
          { key: "vat", label: "VAT", align: "end", from: "xl", render: (r) => m(r.vat), foot: t && m(t.vat) },
          { key: "cx", label: "Cancelled", align: "end", from: "xl", render: (r) => r.cancelled_count, foot: t?.cancelled_count },
        ]}
      />
      {exporting && list.data && <ExportSheet type={exporting} label={list.data.exports[exporting]} onClose={() => setExporting(null)} />}
    </>
  );
}

function ExportSheet({ type, label, onClose }: { type: string; label: string; onClose: () => void }) {
  const { ctx, slug, notify } = useOffice();
  const form = useForm({ from: daysAgo(6), to: daysAgo(0), branch: "" });
  return (
    <FormSheet
      title={`Export ${label}`}
      description="A spreadsheet file (CSV) that opens in Excel, Khmer included."
      size="md"
      submitLabel="Download"
      busy={form.busy}
      error={form.error}
      onClose={onClose}
      onSubmit={() =>
        form.submit(async () => {
          await officeDownload(`c/${slug}/daily-sales/export${query({ type, ...form.values })}`, `${type}.csv`);
          notify("Your file is downloading.");
        })
      }
    >
      <div className="grid gap-4 sm:grid-cols-2">
        <TextField label="From business day" type="date" required value={form.values.from} onChange={(v) => form.set("from", v)} error={form.errors.from} />
        <TextField label="To business day" type="date" required value={form.values.to} onChange={(v) => form.set("to", v)} error={form.errors.to} />
      </div>
      {ctx.branches.length > 1 && <SelectField label="Branch" value={form.values.branch} onChange={(v) => form.set("branch", v)} placeholder="All branches" options={ctx.branches.map((b) => ({ value: b.id, label: b.name }))} />}
    </FormSheet>
  );
}
