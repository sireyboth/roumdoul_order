"use client";

import { useMemo, useState } from "react";
import { Check, ChevronDown, Plus, Search, X } from "lucide-react";
import { staffApi, type StockItem, type StockUnit } from "@/lib/staff";
import { Alert, Button, inputClass } from "../../ui";
import { cleanNumber, readNumber } from "@/lib/number";

/** Shared pieces of the stock sheets: item picker, amount + unit, small chips. */

export { chipClass } from "../../ui";

/** "2.5" + bottle (500 ml) → "= 1,250 ml" so nobody has to work it out. */
export function inBase(amount: string, unit: StockUnit | undefined, base: string): string | null {
  const n = readNumber(amount) ?? NaN;
  if (!unit || unit.id === null || !Number.isFinite(n) || n <= 0) return null;
  const total = (n * unit.factor) / 1000;
  return `= ${total.toLocaleString("en-US", { maximumFractionDigits: 3 })} ${base}`;
}

/** Searchable list of stock items (name, Khmer name, group). */
export function ItemPicker({
  items,
  value,
  onChange,
  placeholder = "Choose an item",
  autoFocus,
}: {
  items: StockItem[];
  value: number | null;
  onChange: (id: number) => void;
  placeholder?: string;
  autoFocus?: boolean;
}) {
  const [open, setOpen] = useState(autoFocus ?? false);
  const [q, setQ] = useState("");
  const picked = items.find((i) => i.id === value);
  const list = useMemo(() => {
    const needle = q.trim().toLowerCase();
    return needle ? items.filter((i) => `${i.name} ${i.name_km ?? ""} ${i.group ?? ""}`.toLowerCase().includes(needle)) : items;
  }, [items, q]);

  if (!open) {
    return (
      <button type="button" onClick={() => setOpen(true)} className={`${inputClass} flex items-center justify-between text-left`}>
        <span className={`truncate ${picked ? "font-semibold" : "text-[var(--muted)]"}`}>{picked ? picked.name : placeholder}</span>
        <ChevronDown className="size-4 shrink-0 text-[var(--muted)]" aria-hidden />
      </button>
    );
  }

  return (
    <div className="flex flex-col gap-1.5 rounded-2xl border border-[var(--brand)] bg-[var(--surface)] p-2 ring-4 ring-[var(--ring)]">
      <div className="flex items-center gap-2 px-1">
        <Search className="size-4 text-[var(--muted)]" aria-hidden />
        <input
          autoFocus
          value={q}
          onChange={(e) => setQ(e.target.value)}
          placeholder="Search milk, cups, ..."
          className="h-9 min-w-0 flex-1 bg-transparent text-[15px] outline-none"
          onKeyDown={(e) => {
            if (e.key === "Enter" && list[0]) {
              e.preventDefault();
              onChange(list[0].id);
              setOpen(false);
            }
            if (e.key === "Escape") setOpen(false);
          }}
        />
        {picked && (
          <button type="button" onClick={() => setOpen(false)} aria-label="Close list" className="grid size-8 place-items-center rounded-full text-[var(--muted)] hover:bg-[var(--chip)]">
            <X className="size-4" aria-hidden />
          </button>
        )}
      </div>
      <ul className="max-h-60 overflow-y-auto">
        {list.map((i) => (
          <li key={i.id}>
            <button
              type="button"
              onClick={() => {
                onChange(i.id);
                setOpen(false);
                setQ("");
              }}
              className={`flex w-full items-center gap-3 rounded-xl px-2.5 py-2 text-left transition hover:bg-[var(--chip)] ${i.id === value ? "bg-[var(--brand-soft)]" : ""}`}
            >
              <span className="min-w-0 flex-1">
                <span className="block truncate font-semibold">{i.name}</span>
                <span className="block truncate text-xs text-[var(--muted)]">{[i.name_km, i.group].filter(Boolean).join(" · ")}</span>
              </span>
              <span className="text-sm text-[var(--muted)] tabular-nums">{i.quantity_text}</span>
              {i.id === value && <Check className="size-4 text-[var(--brand)]" aria-hidden />}
            </button>
          </li>
        ))}
        {list.length === 0 && <li className="px-2.5 py-3 text-sm text-[var(--muted)]">Nothing found. Add new items under Items.</li>}
      </ul>
    </div>
  );
}

/** Amount + unit side by side, with the base-unit result underneath. */
export function AmountUnit({
  item,
  amount,
  unitId,
  onAmount,
  onUnit,
  label = "Amount",
  autoFocus,
  onAddUnit,
}: {
  item: StockItem | undefined;
  amount: string;
  unitId: number | null;
  onAmount: (v: string) => void;
  onUnit: (id: number | null) => void;
  label?: string;
  autoFocus?: boolean;
  /** Shows a "+ Unit" chip after the units (a unit the item does not have yet). */
  onAddUnit?: () => void;
}) {
  const unit = item?.units.find((u) => u.id === unitId);
  const hint = item ? inBase(amount, unit, item.base_unit) : null;

  return (
    <div className="flex flex-col gap-1.5">
      <span className="text-sm font-semibold">{label}</span>
      <div className="flex gap-2">
        <input
          inputMode="decimal"
          autoFocus={autoFocus}
          value={amount}
          onChange={(e) => onAmount(e.target.value)}
          placeholder="0"
          className={`${inputClass} max-w-28 text-lg font-semibold tabular-nums`}
          aria-label={label}
        />
        {item && (
          <div className="flex min-w-0 flex-1 gap-1 overflow-x-auto rounded-2xl bg-[var(--chip)] p-1" role="radiogroup" aria-label="Unit">
            {item.units.map((u) => (
              <button
                key={u.id ?? 0}
                type="button"
                role="radio"
                aria-checked={u.id === unitId}
                onClick={() => onUnit(u.id)}
                className={`shrink-0 rounded-xl px-3 text-sm font-semibold transition ${u.id === unitId ? "bg-[var(--surface)] text-[var(--fg)] shadow-soft" : "text-[var(--muted)]"}`}
              >
                {u.name}
              </button>
            ))}
            {onAddUnit && (
              <button type="button" onClick={onAddUnit} className="ml-auto inline-flex shrink-0 items-center gap-1 rounded-xl px-3 text-sm font-semibold text-[var(--brand)] hover:bg-[var(--surface)]">
                <Plus className="size-4" aria-hidden /> Unit
              </button>
            )}
          </div>
        )}
      </div>
      {hint && <span className="text-xs text-[var(--muted)]">{hint}</span>}
    </div>
  );
}

/**
 * Add a unit the item does not have yet, right from a stock sheet: "1 gallon holds 3785 ml",
 * "1 carton holds 6 bottle".
 */
export function AddUnitForm({
  branchId,
  item,
  onAdded,
  onCancel,
}: {
  branchId: number;
  item: StockItem;
  onAdded: (units: StockUnit[], unitId: number | null) => void;
  onCancel: () => void;
}) {
  const [name, setName] = useState("");
  const [size, setSize] = useState("");
  const [of, setOf] = useState(item.base_unit);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const ready = name.trim() !== "" && (readNumber(size) ?? 0) > 0;
  const inner = item.units.find((u) => u.name === of);
  const hint = name.trim() ? inBase(size, inner, item.base_unit) : null; // only for "holds N bottle", not plain ml

  async function save() {
    setBusy(true);
    setError(null);
    try {
      const res = await staffApi<{ unit_id: number | null; units: StockUnit[] }>(`branches/${branchId}/stock/items/${item.id}/units`, {
        method: "POST",
        body: { name: name.trim(), size: cleanNumber(size), size_unit: of === item.base_unit ? null : of },
      });
      onAdded(res.units, res.unit_id);
    } catch (e) {
      setError(e instanceof Error ? e.message : "Could not add the unit.");
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="anim-fade-up flex flex-col gap-3 rounded-2xl border border-[var(--line)] bg-[var(--surface-2)] p-3">
      <p className="text-sm font-semibold">New unit for {item.name}</p>
      <div className="flex flex-wrap items-center gap-2 text-sm">
        <span>1</span>
        <input autoFocus value={name} onChange={(e) => setName(e.target.value)} placeholder="gallon, carton, sack..." maxLength={20} className={`${inputClass} h-11 w-40`} aria-label="Unit name" />
        <span>holds</span>
        <input inputMode="decimal" value={size} onChange={(e) => setSize(e.target.value)} placeholder="0" className={`${inputClass} h-11 w-24 tabular-nums`} aria-label="How much it holds" />
        <select value={of} onChange={(e) => setOf(e.target.value)} className={`${inputClass} h-11 w-auto`} aria-label="Of which unit">
          {item.units.map((u) => (
            <option key={u.id ?? 0} value={u.name}>
              {u.name}
            </option>
          ))}
        </select>
      </div>
      {hint && <span className="text-xs text-[var(--muted)]">1 {name.trim() || "unit"} {hint}</span>}
      {error && <Alert>{error}</Alert>}
      <div className="flex gap-2">
        <Button size="sm" icon={Plus} loading={busy} disabled={!ready} onClick={() => void save()}>
          Add unit
        </Button>
        <Button size="sm" tone="neutral" onClick={onCancel} disabled={busy}>
          Cancel
        </Button>
      </div>
    </div>
  );
}

/** The unit to start with: the "used when buying" one for deliveries, else the base unit. */
export function defaultUnit(item: StockItem | undefined, buying = false): number | null {
  if (!item) return null;
  return buying ? (item.units.find((u) => u.is_purchase)?.id ?? null) : null;
}

export function SheetTitle({ icon: Icon, title, text, tone = "brand" }: { icon: React.ComponentType<{ className?: string }>; title: string; text?: string; tone?: "brand" | "danger" | "neutral" }) {
  const tones = { brand: "bg-[var(--brand-soft)] text-[var(--brand)]", danger: "bg-[var(--danger-bg)] text-[var(--danger)]", neutral: "bg-[var(--chip)] text-[var(--fg)]" };
  return (
    <div className="flex items-center gap-3 sm:pr-10">
      <span className={`grid size-12 shrink-0 place-items-center rounded-2xl ${tones[tone]}`}>
        <Icon className="size-6" aria-hidden />
      </span>
      <div className="min-w-0">
        <h2 className="text-xl font-bold tracking-tight">{title}</h2>
        {text && <p className="text-sm text-[var(--muted)]">{text}</p>}
      </div>
    </div>
  );
}

/** A random key so a double tap or a retry never adds a delivery twice. */
export function newKey(): string {
  return typeof crypto !== "undefined" && "randomUUID" in crypto ? crypto.randomUUID() : `${Date.now()}-${Math.random().toString(36).slice(2)}`;
}

/** How each stock status looks on cards and badges. */
export const STATUS = {
  out: { label: "Out of stock", badge: "danger", bar: "bg-[var(--danger)]" },
  low: { label: "Below minimum", badge: "warn", bar: "bg-[var(--warn)]" },
  watch: { label: "Running low", badge: "accent", bar: "bg-[var(--accent)]" },
  ok: { label: "OK", badge: "brand", bar: "bg-[var(--brand)]" },
} as const;

/** Loading placeholder for a grid of cards. */
export function CardGridSkeleton({ count = 6, height = "h-36" }: { count?: number; height?: string }) {
  return (
    <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
      {Array.from({ length: count }, (_, i) => <div key={i} className={`skeleton rounded-3xl ${height}`} />)}
    </div>
  );
}
