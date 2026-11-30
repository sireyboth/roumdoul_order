"use client";

import { ArrowLeftRight } from "lucide-react";
import { useState } from "react";
import { useOffice, useOfficeData } from "@/components/office/context";
import { DataTable, DateInput, FilterBar, FilterSelect, Locked, PageHeader, TwoLine, useDebounced } from "@/components/office/kit";
import { Button } from "@/components/ui";
import { dateTime, money, query, type Paged } from "@/lib/office";

type Row = { id: number; at: string; type: string; type_label: string; ingredient: string | null; quantity: number; quantity_text: string; balance_text: string; value: number; branch: string | null; details: string };
type Data = Paged<Row, { types: Record<string, string>; ingredients: { id: number; name: string }[]; locked: boolean }>;

export default function StockMovementsPage() {
  const { ctx } = useOffice();
  const [page, setPage] = useState(1);
  const [search, setSearch] = useState("");
  const [type, setType] = useState("");
  const [ingredient, setIngredient] = useState("");
  const [branch, setBranch] = useState("");
  const [from, setFrom] = useState("");
  const [until, setUntil] = useState("");
  const q = useDebounced(search);
  const list = useOfficeData<Data>(`stock/movements${query({ page, search: q, type: type ? [type] : undefined, ingredient, branch, from, until })}`);
  const reset = () => setPage(1);

  return (
    <>
      <PageHeader icon={ArrowLeftRight} title="Stock movements" description="Every change to stock, read-only: sales, stock in, waste, counts, cancelled orders." />
      <Locked feature="inventory" />
      <FilterBar search={search} onSearch={(v) => { setSearch(v); reset(); }} placeholder="Stock item">
        <FilterSelect label="Type" value={type} onChange={(v) => { setType(v); reset(); }} options={[{ value: "", label: "Every type" }, ...Object.entries(list.data?.types ?? {}).map(([value, label]) => ({ value, label }))]} />
        <FilterSelect label="Item" value={ingredient} onChange={(v) => { setIngredient(v); reset(); }} options={[{ value: "", label: "Every item" }, ...(list.data?.ingredients ?? []).map((i) => ({ value: i.id, label: i.name }))]} />
        {ctx.branches.length > 1 && <FilterSelect label="Branch" value={branch} onChange={(v) => { setBranch(v); reset(); }} options={[{ value: "", label: "All branches" }, ...ctx.branches.map((b) => ({ value: b.id, label: b.name }))]} />}
        <DateInput label="From" value={from} onChange={(v) => { setFrom(v); reset(); }} />
        <DateInput label="Until" value={until} onChange={(v) => { setUntil(v); reset(); }} />
        {(type || ingredient || branch || from || until || search) && (
          <Button tone="ghost" size="sm" onClick={() => { setType(""); setIngredient(""); setBranch(""); setFrom(""); setUntil(""); setSearch(""); reset(); }}>
            Clear filters
          </Button>
        )}
      </FilterBar>
      <DataTable
        rows={list.data?.rows}
        loading={list.loading}
        error={list.error}
        onRetry={list.reload}
        rowKey={(r) => r.id}
        empty={{ icon: ArrowLeftRight, title: "No stock movements yet", text: "Deliveries, sales, waste and counts show here once staff use the Stock screen." }}
        page={list.data?.page}
        pages={list.data?.pages}
        total={list.data?.total}
        onPage={setPage}
        columns={[
          { key: "w", label: "When", render: (r) => <span className="whitespace-nowrap">{dateTime(r.at, ctx.company.timezone)}</span> },
          { key: "i", label: "Item", render: (r) => <TwoLine title={r.ingredient ?? "?"} sub={r.type_label} /> },
          { key: "q", label: "Change", align: "end", render: (r) => <span className={`font-semibold whitespace-nowrap ${r.quantity >= 0 ? "text-[var(--brand)]" : "text-[var(--danger)]"}`}>{r.quantity_text}</span> },
          { key: "a", label: "After", align: "end", from: "md", render: (r) => r.balance_text },
          { key: "v", label: "Value", align: "end", from: "md", render: (r) => money(r.value, ctx.company.currency) },
          { key: "d", label: "Details", from: "lg", className: "max-w-xs", render: (r) => <span className="line-clamp-2 text-[var(--muted)]">{r.details || "—"}</span> },
          ...(ctx.branches.length > 1 ? [{ key: "b", label: "Branch", from: "xl" as const, render: (r: Row) => r.branch }] : []),
        ]}
      />
    </>
  );
}
