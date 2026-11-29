"use client";

import { useEffect, useState } from "react";
import { ClipboardCheck, PackagePlus, Pencil, Trash2, type LucideIcon } from "lucide-react";
import { daysUntil, shortDate, staffApi, type StockItem, type StockMove } from "@/lib/staff";
import Sheet from "../../sheet";
import { Badge, Button } from "../../ui";
import { STATUS } from "./parts";

/** One stock item: how much, which batch to use first, quick actions and its latest changes. */
export default function ItemSheet({
  branchId,
  item,
  today,
  onAction,
  onEdit,
  onClose,
}: {
  branchId: number;
  item: StockItem;
  today: string;
  onAction: (action: "receive" | "waste" | "count", batchId?: number) => void;
  /** Owner, manager, stock keeper: open the item's edit form on the Items tab. */
  onEdit?: () => void;
  onClose: () => void;
}) {
  const [moves, setMoves] = useState<StockMove[] | null>(null);
  const status = STATUS[item.status];

  useEffect(() => {
    let cancelled = false;
    staffApi<StockMove[]>(`branches/${branchId}/stock/items/${item.id}/movements`)
      .then((rows) => !cancelled && setMoves(rows))
      .catch(() => !cancelled && setMoves([]));
    return () => {
      cancelled = true;
    };
  }, [branchId, item.id]);

  const action = (icon: LucideIcon, label: string, a: "receive" | "waste" | "count", tone: "brand" | "neutral" | "danger") => (
    <Button tone={tone} icon={icon} onClick={() => onAction(a)} className="flex-1">
      {label}
    </Button>
  );

  return (
    <Sheet onClose={onClose} label={item.name} size="lg">
      <div className="flex flex-wrap items-start gap-3 sm:pr-10">
        <div className="min-w-0 flex-1">
          <h2 className="text-2xl font-bold tracking-tight">{item.name}</h2>
          <p className="text-sm text-[var(--muted)]">{[item.name_km, item.group].filter(Boolean).join(" · ")}</p>
        </div>
        <Badge tone={status.badge}>{status.label}</Badge>
        {onEdit && <Button size="sm" tone="neutral" icon={Pencil} onClick={onEdit}>Edit item</Button>}
      </div>

      <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
        <Stat label="In stock" value={item.quantity_text} strong />
        <Stat label="Minimum" value={item.min_text ?? "Not set"} />
        <Stat label="Last counted" value={item.last_counted_at ? new Date(item.last_counted_at).toLocaleDateString("en-GB", { day: "numeric", month: "short" }) : "Never"} />
      </div>

      <div className="flex gap-2">
        {action(PackagePlus, "Stock in", "receive", "brand")}
        {action(ClipboardCheck, "Count", "count", "neutral")}
        {action(Trash2, "Waste", "waste", "neutral")}
      </div>

      {item.batches.length > 0 && (
        <section className="flex flex-col gap-2">
          <h3 className="text-sm font-semibold">On the shelf (use the top one first)</h3>
          <ul className="flex flex-col gap-2">
            {item.batches.map((b, i) => {
              const days = b.expires_on ? daysUntil(b.expires_on, today) : null;
              return (
                <li key={b.id} className={`flex items-center gap-3 rounded-2xl border p-3 ${i === 0 ? "border-[var(--brand)] bg-[var(--brand-soft)]/40" : "border-[var(--line)]"}`}>
                  <span className="min-w-0 flex-1">
                    <span className="block font-semibold">{b.code}{i === 0 && <span className="ml-2 text-xs font-bold text-[var(--brand)]">USE FIRST</span>}</span>
                    <span className="block text-xs text-[var(--muted)]">In {shortDate(b.received_on)} · {b.text}</span>
                  </span>
                  {days !== null && (
                    <Badge tone={days < 0 ? "danger" : days <= 3 ? "warn" : "neutral"}>
                      {days < 0 ? `Expired ${shortDate(b.expires_on)}` : days === 0 ? "Use today" : `Use by ${shortDate(b.expires_on)}`}
                    </Badge>
                  )}
                  {days !== null && days < 0 && (
                    <Button size="sm" tone="danger" icon={Trash2} onClick={() => onAction("waste", b.id)}>Throw away</Button>
                  )}
                </li>
              );
            })}
          </ul>
        </section>
      )}

      <section className="flex flex-col gap-2">
        <h3 className="text-sm font-semibold">Latest changes</h3>
        {moves === null ? (
          <div className="skeleton h-24 rounded-2xl" />
        ) : moves.length === 0 ? (
          <p className="text-sm text-[var(--muted)]">No changes yet.</p>
        ) : (
          <ul className="divide-y divide-[var(--line)] rounded-2xl border border-[var(--line)]">
            {moves.slice(0, 30).map((m) => (
              <li key={m.id} className="flex items-center gap-3 px-3 py-2 text-sm">
                <span className="w-24 shrink-0 text-xs text-[var(--muted)]">{new Date(m.at).toLocaleString("en-GB", { day: "numeric", month: "short", hour: "2-digit", minute: "2-digit" })}</span>
                <span className="min-w-0 flex-1 truncate">
                  <strong className="font-semibold">{m.type_label}</strong>
                  <span className="text-[var(--muted)]"> {[m.order ? `#${m.order}` : null, m.batch, m.supplier, m.order ? null : m.reason, m.user].filter(Boolean).join(" · ")}</span>
                </span>
                <span className={`shrink-0 font-semibold tabular-nums ${m.quantity >= 0 ? "text-[var(--brand)]" : "text-[var(--danger)]"}`}>{m.quantity_text}</span>
              </li>
            ))}
          </ul>
        )}
      </section>
    </Sheet>
  );
}

function Stat({ label, value, strong }: { label: string; value: string; strong?: boolean }) {
  return (
    <div className="rounded-2xl bg-[var(--surface-2)] p-3">
      <p className="text-xs font-medium text-[var(--muted)]">{label}</p>
      <p className={`mt-0.5 font-bold tracking-tight ${strong ? "text-xl" : ""}`}>{value}</p>
    </div>
  );
}
