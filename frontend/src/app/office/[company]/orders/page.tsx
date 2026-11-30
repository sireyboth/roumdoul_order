"use client";

import { Ban, ReceiptText } from "lucide-react";
import { useState } from "react";
import { OrderStatusBadge } from "@/components/office/badges";
import { useOffice, useOfficeData } from "@/components/office/context";
import { FieldShell } from "@/components/office/form";
import { Confirm, DataTable, DateInput, Fact, FilterBar, FilterSelect, Muted, PageHeader, RowMenu, TwoLine, useDebounced } from "@/components/office/kit";
import Sheet from "@/components/sheet";
import { Alert, Badge, Button } from "@/components/ui";
import { dateTime, money, nameIn, query, timeOnly, type Currency, type Names, type Paged } from "@/lib/office";

type Row = { id: number; number: number; status: string; source: string; branch: string | null; table: string | null; subtotal: number; currency: Currency; created_at: string; can_cancel: boolean };
type Detail = {
  id: number;
  number: number;
  status: string;
  source: string;
  placed_by: string | null;
  branch: string | null;
  table: string | null;
  currency: Currency;
  subtotal: number;
  note: string | null;
  cancel_reason: string | null;
  business_date: string | null;
  created_at: string;
  ready_at: string | null;
  ready_minutes: number | null;
  served_at: string | null;
  distance_m: number | null;
  items: { kind: "item" | "set" | "part"; name: Names; quantity: number; unit_price: number; line_total: number; options: Names[]; note: string | null }[];
  can_cancel: boolean;
  needs_made_answer: boolean;
};

const CANCEL_REASONS = ["Customer changed their mind", "Wrong item", "Wrong table", "Out of stock"];

export default function OrdersPage() {
  const { ctx } = useOffice();
  const [page, setPage] = useState(1);
  const [search, setSearch] = useState("");
  const [status, setStatus] = useState("");
  const [branch, setBranch] = useState("");
  const [date, setDate] = useState("");
  const [open, setOpen] = useState<number | null>(null);
  const [cancel, setCancel] = useState<{ id: number; number: number; made: boolean } | null>(null);
  const q = useDebounced(search);
  const list = useOfficeData<Paged<Row, { statuses: Record<string, string> }>>(`orders${query({ page, search: q, status: status ? [status] : undefined, branch, date })}`, { poll: 15_000 });
  const tz = ctx.company.timezone;

  return (
    <>
      <PageHeader icon={ReceiptText} title="Orders" description="Every order from QR codes and staff. Orders are changed on the staff screens; here you can look and cancel." />
      <FilterBar search={search} onSearch={(v) => { setSearch(v); setPage(1); }} placeholder="Order # or table">
        <FilterSelect label="Status" value={status} onChange={(v) => { setStatus(v); setPage(1); }} options={[{ value: "", label: "Any status" }, ...Object.entries(list.data?.statuses ?? {}).map(([value, label]) => ({ value, label }))]} />
        {ctx.branches.length > 1 && <FilterSelect label="Branch" value={branch} onChange={(v) => { setBranch(v); setPage(1); }} options={[{ value: "", label: "All branches" }, ...ctx.branches.map((b) => ({ value: b.id, label: b.name }))]} />}
        <DateInput label="Day" value={date} onChange={(v) => { setDate(v); setPage(1); }} />
        {(status || branch || date || search) && (
          <Button tone="ghost" size="sm" onClick={() => { setStatus(""); setBranch(""); setDate(""); setSearch(""); setPage(1); }}>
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
        onRowClick={(r) => setOpen(r.id)}
        empty={{ icon: ReceiptText, title: q || status || date ? "No orders match" : "No orders yet", text: "Orders from QR codes and waiters appear here as soon as they are sent." }}
        page={list.data?.page}
        pages={list.data?.pages}
        total={list.data?.total}
        onPage={setPage}
        columns={[
          { key: "n", label: "#", render: (r) => <span className="font-bold">#{r.number}</span> },
          { key: "t", label: "Time", from: "sm", render: (r) => dateTime(r.created_at, tz) },
          { key: "b", label: "Branch", from: "lg", render: (r) => r.branch },
          { key: "table", label: "Table", render: (r) => r.table ?? <Muted>—</Muted> },
          { key: "s", label: "Status", render: (r) => <OrderStatusBadge status={r.status} /> },
          { key: "src", label: "From", from: "lg", render: (r) => <Badge>{r.source === "qr" ? "QR" : r.source}</Badge> },
          { key: "a", label: "Amount", align: "end", render: (r) => <span className="font-semibold tabular-nums">{money(r.subtotal, r.currency)}</span> },
        ]}
        actions={(r) => (
          <RowMenu
            actions={[
              { label: "View order", icon: ReceiptText, onClick: () => setOpen(r.id) },
              { label: "Cancel order", icon: Ban, danger: true, hidden: !r.can_cancel, onClick: () => setCancel({ id: r.id, number: r.number, made: false }) },
            ]}
          />
        )}
      />
      {open && <OrderSheet id={open} onClose={() => setOpen(null)} onCancel={(d) => setCancel({ id: d.id, number: d.number, made: d.needs_made_answer })} />}
      {cancel && (
        <CancelOrder
          order={cancel}
          onClose={() => setCancel(null)}
          onDone={() => {
            setCancel(null);
            setOpen(null);
            void list.reload();
          }}
        />
      )}
    </>
  );
}

function CancelOrder({ order, onClose, onDone }: { order: { id: number; number: number; made: boolean }; onClose: () => void; onDone: () => void }) {
  const { api, notify } = useOffice();
  const [made, setMade] = useState<boolean | null>(null);
  const detail = useOfficeData<Detail>(order.made ? null : `orders/${order.id}`);
  const needsMade = order.made || Boolean(detail.data?.needs_made_answer);

  return (
    <Confirm
      title={`Cancel order #${order.number}?`}
      text="The kitchen stops preparing it. The reason is saved in the audit log."
      confirmLabel="Cancel order"
      reason={{ label: "Reason", placeholder: "e.g. Customer changed their mind", suggestions: CANCEL_REASONS }}
      onClose={onClose}
      onConfirm={async (reason) => {
        if (needsMade && made === null) throw new Error("Please say whether it was already made.");
        await api(`orders/${order.id}/cancel`, { method: "POST", body: { reason, made: needsMade ? made : null } });
        notify(`Order #${order.number} cancelled.`);
        onDone();
      }}
    >
      {needsMade && (
        <FieldShell label="Was it already made?">
          <div className="grid gap-2">
            {[
              { v: false, t: "No, not made yet", s: "Ingredients go back to stock." },
              { v: true, t: "Yes, already made", s: "Ingredients count as waste." },
            ].map((o) => (
              <button key={String(o.v)} type="button" onClick={() => setMade(o.v)} className={`rounded-2xl border-2 px-4 py-3 text-left transition ${made === o.v ? "border-[var(--brand)] bg-[var(--brand-soft)]" : "border-[var(--line)] hover:border-[var(--muted)]"}`}>
                <span className="block font-semibold">{o.t}</span>
                <span className="block text-xs text-[var(--muted)]">{o.s}</span>
              </button>
            ))}
          </div>
        </FieldShell>
      )}
    </Confirm>
  );
}

function OrderSheet({ id, onClose, onCancel }: { id: number; onClose: () => void; onCancel: (d: Detail) => void }) {
  const { ctx } = useOffice();
  const { data, error } = useOfficeData<Detail>(`orders/${id}`);
  const tz = ctx.company.timezone;
  const lang = ctx.company.languages[0];

  return (
    <Sheet label="Order" onClose={onClose} size="lg">
      {!data ? (
        error ? <Alert>{error}</Alert> : <div className="skeleton h-80 rounded-3xl" />
      ) : (
        <>
          <header className="flex flex-wrap items-center gap-3 pr-10">
            <h2 className="text-xl font-bold">Order #{data.number}</h2>
            <OrderStatusBadge status={data.status} />
          </header>
          <dl className="grid grid-cols-2 gap-3 rounded-2xl bg-[var(--surface-2)] p-4 text-sm sm:grid-cols-4">
            <Fact label="Table" value={data.table ?? "—"} sub={data.branch} />
            <Fact label="Sent by" value={data.source === "qr" ? "Customer (QR)" : (data.placed_by ?? data.source)} />
            <Fact label="Placed" value={dateTime(data.created_at, tz, true)} sub={data.business_date ? `Business day ${data.business_date}` : null} />
            <Fact label="Ready" value={timeOnly(data.ready_at, tz)} sub={data.ready_minutes !== null ? `after ${data.ready_minutes} min` : null} />
            <Fact label="Served" value={timeOnly(data.served_at, tz)} />
            {data.source === "qr" && <Fact label="Phone was" value={data.distance_m === null ? "Not checked" : `${data.distance_m} m from the shop`} />}
          </dl>
          {data.cancel_reason && <Alert title="Cancelled">{data.cancel_reason}</Alert>}
          {data.note && <Alert tone="warn" title="Note from the guest">{data.note}</Alert>}
          <div className="overflow-hidden rounded-2xl border border-[var(--line)]">
            <table className="w-full text-sm">
              <thead className="bg-[var(--surface-2)] text-xs text-[var(--muted)] uppercase">
                <tr>
                  <th className="px-3 py-2 text-left">Item</th>
                  <th className="px-3 py-2 text-right">Qty</th>
                  <th className="hidden px-3 py-2 text-right sm:table-cell">Price</th>
                  <th className="px-3 py-2 text-right">Total</th>
                </tr>
              </thead>
              <tbody>
                {data.items.map((it, i) => (
                  <tr key={i} className="border-t border-[var(--line)]">
                    <td className={`px-3 py-2.5 ${it.kind === "part" ? "pl-8" : ""}`}>
                      <TwoLine title={`${it.kind === "part" ? "↳ " : ""}${nameIn(it.name, lang)}`} strong={it.kind !== "part"} sub={[it.options.map((o) => nameIn(o, "en")).join(", "), it.note ? `Note: ${it.note}` : "", it.kind === "part" ? "in the set" : ""].filter(Boolean).join(" · ") || undefined} />
                    </td>
                    <td className="px-3 py-2.5 text-right tabular-nums">× {it.quantity}</td>
                    <td className="hidden px-3 py-2.5 text-right text-[var(--muted)] tabular-nums sm:table-cell">{it.kind === "part" ? "—" : money(it.unit_price, data.currency)}</td>
                    <td className="px-3 py-2.5 text-right font-semibold tabular-nums">{it.kind === "part" ? "—" : money(it.line_total, data.currency)}</td>
                  </tr>
                ))}
              </tbody>
              <tfoot>
                <tr className="border-t-2 border-[var(--line)] bg-[var(--surface-2)] font-bold">
                  <td className="px-3 py-2.5">Subtotal</td>
                  <td className="px-3 py-2.5 text-right tabular-nums">× {data.items.filter((i) => i.kind !== "part").reduce((s, i) => s + i.quantity, 0)}</td>
                  <td className="hidden sm:table-cell" />
                  <td className="px-3 py-2.5 text-right tabular-nums">{money(data.subtotal, data.currency)}</td>
                </tr>
              </tfoot>
            </table>
          </div>
          <div className="flex justify-end gap-2">
            {data.can_cancel && (
              <Button tone="danger" icon={Ban} onClick={() => onCancel(data)}>
                Cancel order
              </Button>
            )}
            <Button tone="neutral" onClick={onClose}>
              Close
            </Button>
          </div>
        </>
      )}
    </Sheet>
  );
}
