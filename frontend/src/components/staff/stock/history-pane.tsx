"use client";

import { useEffect, useState } from "react";
import { CalendarDays, History as HistoryIcon, X } from "lucide-react";
import { useStaffData } from "@/hooks/use-staff-data";
import { type StockHistory, type StockItem } from "@/lib/staff";
import { Alert, Chip, EmptyState, Pager, inputClass } from "../../ui";
import { ItemPicker } from "./parts";

/** History tab: every stock change at this branch (sales, stock in, waste, counts), filtered and paged on the server. */
export default function HistoryPane({ branchId, items, onSignedOut }: { branchId: number; items: StockItem[]; onSignedOut: () => void }) {
  const [type, setType] = useState<string | null>(null);
  const [item, setItem] = useState<number | null>(null);
  const [from, setFrom] = useState("");
  const [to, setTo] = useState("");
  const [page, setPage] = useState(1);

  const query = new URLSearchParams({ page: String(page) });
  if (type) query.set("type", type);
  if (item) query.set("item", String(item));
  if (from) query.set("from", from);
  if (to) query.set("to", to);
  const { data, error, signedOut, loading } = useStaffData<StockHistory>(`branches/${branchId}/stock/history?${query}`, { errorText: "Can't load the history." });

  useEffect(() => {
    if (signedOut) onSignedOut();
  }, [signedOut, onSignedOut]);

  /** Any filter change starts again at page 1. */
  const filter = <T,>(set: (v: T) => void) => (v: T) => {
    set(v);
    setPage(1);
  };

  return (
    <section className="flex flex-col gap-4">
      <div className="grid gap-2 sm:grid-cols-[1fr_auto_auto] sm:items-start">
        <div className="flex items-start gap-2">
          <div className="min-w-0 flex-1">
            <ItemPicker items={items} value={item} onChange={filter(setItem)} placeholder="All items" />
          </div>
          {item && (
            <button type="button" aria-label="All items" onClick={() => filter(setItem)(null)} className="grid size-11 place-items-center rounded-2xl text-[var(--muted)] hover:bg-[var(--chip)]">
              <X className="size-4" aria-hidden />
            </button>
          )}
        </div>
        <label className="flex items-center gap-2">
          <CalendarDays className="size-4 text-[var(--muted)]" aria-hidden />
          <span className="sr-only">From</span>
          <input type="date" value={from} max={to || undefined} onChange={(e) => filter(setFrom)(e.target.value)} className={`${inputClass} w-auto`} />
        </label>
        <label className="flex items-center gap-2">
          <span className="text-sm text-[var(--muted)]">to</span>
          <input type="date" value={to} min={from || undefined} onChange={(e) => filter(setTo)(e.target.value)} className={`${inputClass} w-auto`} />
        </label>
      </div>

      <div className="flex gap-2 overflow-x-auto pb-1">
        <Chip active={type === null} onClick={() => filter(setType)(null)}>Everything</Chip>
        {Object.entries(data?.types ?? {}).map(([k, label]) => (
          <Chip key={k} active={type === k} onClick={() => filter(setType)(k)}>{label}</Chip>
        ))}
      </div>

      {error && <Alert>{error}</Alert>}

      {!data ? (
        <div className="skeleton h-80 rounded-3xl" />
      ) : data.rows.length === 0 ? (
        <EmptyState icon={HistoryIcon} title="No changes found" text="Try another item, type or date." />
      ) : (
        <ul className={`divide-y divide-[var(--line)] rounded-3xl border border-[var(--line)] bg-[var(--surface)] transition ${loading ? "opacity-60" : ""}`}>
          {data.rows.map((m) => (
            <li key={m.id} className="flex items-center gap-3 px-4 py-3 text-sm">
              <span className="w-24 shrink-0 text-xs text-[var(--muted)]">
                {new Date(m.at).toLocaleString("en-GB", { day: "numeric", month: "short", hour: "2-digit", minute: "2-digit" })}
              </span>
              <span className="min-w-0 flex-1">
                <span className="block truncate font-semibold">{m.ingredient} · {m.type_label}</span>
                <span className="block truncate text-xs text-[var(--muted)]">
                  {[m.order ? `Order #${m.order}` : null, m.batch, m.supplier, m.order ? null : m.reason, m.user].filter(Boolean).join(" · ") || " "}
                </span>
              </span>
              <span className="shrink-0 text-right">
                <span className={`block font-semibold tabular-nums ${m.quantity >= 0 ? "text-[var(--brand)]" : "text-[var(--danger)]"}`}>{m.quantity_text}</span>
                <span className="block text-xs text-[var(--muted)] tabular-nums">left {m.balance_text}</span>
              </span>
            </li>
          ))}
        </ul>
      )}

      {data && <Pager page={data.page} pages={data.pages} total={data.total} onPage={setPage} />}
    </section>
  );
}
