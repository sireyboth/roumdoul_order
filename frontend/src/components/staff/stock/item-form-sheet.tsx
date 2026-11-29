"use client";

import { useState } from "react";
import { useSave } from "@/hooks/use-save";
import { ArrowDown, Lock, PackagePlus, Pencil, Plus, Trash2 } from "lucide-react";
import { staffApi, type StockEditItem, type StockEditUnit, type StockItemsData } from "@/lib/staff";
import Sheet from "../../sheet";
import { Alert, Button, Chip, Field, inputClass } from "../../ui";
import { SheetTitle, newKey } from "./parts";
import { cleanNumber, readNumber } from "@/lib/number";

type Row = StockEditUnit & { key: string };

/**
 * Add or edit one stock item: names, group, usual supplier, smallest unit, bigger units
 * (smallest first: "1 bottle holds 1000 ml", "1 box holds 12 bottle"), minimum and use-by
 * days. The smallest unit is fixed once stock has moved. Nothing is deleted: "Not in use"
 * hides the item everywhere.
 */
export default function ItemFormSheet({
  branchId,
  data,
  item,
  onSaved,
  onClose,
}: {
  branchId: number;
  data: StockItemsData;
  item: StockEditItem | null;
  onSaved: (saved: StockEditItem, isNew: boolean) => Promise<void>;
  onClose: () => void;
}) {
  const [name, setName] = useState(item?.name ?? "");
  const [nameKm, setNameKm] = useState(item?.name_km ?? "");
  const [group, setGroup] = useState(item?.group ?? "");
  const [sku, setSku] = useState(item?.sku ?? "");
  const [supplierId, setSupplierId] = useState<number | null>(item?.default_supplier_id ?? null);
  const [base, setBase] = useState(item?.base_unit ?? "");
  const [min, setMin] = useState(item?.min_level ?? "");
  const [units, setUnits] = useState<Row[]>((item?.units ?? []).map((u) => ({ ...u, key: newKey() })));
  const [expiry, setExpiry] = useState(item?.track_expiry ?? false);
  const [days, setDays] = useState(item?.shelf_life_days ? String(item.shelf_life_days) : "");
  const [active, setActive] = useState(item?.is_active ?? true);
  const { busy, error, run } = useSave();

  const baseName = base.trim();
  const ready = name.trim() !== "" && baseName !== "" && units.every((u) => u.name.trim() !== "" && (readNumber(u.size) ?? 0) > 0);

  const update = (key: string, patch: Partial<Row>) => setUnits((list) => list.map((u) => (u.key === key ? { ...u, ...patch } : u)));

  /** A known size fills in by itself: L on ml = 1000, kg on g = 1000, dozen on pcs = 12. */
  function rename(row: Row, value: string) {
    const known = data.known_sizes[baseName]?.[value.trim()];
    update(row.key, { name: value, ...(known && !row.size ? { size: known, size_unit: null } : {}) });
  }

  const save = () =>
    run(async () => {
      const body = {
        name: name.trim(),
        name_km: nameKm.trim() || null,
        group: group.trim() || null,
        sku: sku.trim() || null,
        default_supplier_id: supplierId,
        base_unit: baseName,
        min_level: min.trim() ? cleanNumber(min) : null,
        track_expiry: expiry,
        shelf_life_days: expiry && days ? Number(days) : null,
        is_active: active,
        units: units.map((u) => ({ id: u.id, name: u.name.trim(), size: cleanNumber(u.size), size_unit: u.size_unit, is_purchase: u.is_purchase })),
      };
      const saved = item
        ? await staffApi<StockEditItem>(`branches/${branchId}/stock/items/${item.id}`, { method: "PUT", body })
        : await staffApi<StockEditItem>(`branches/${branchId}/stock/items`, { method: "POST", body });
      await onSaved(saved, !item);
    });

  return (
    <Sheet onClose={onClose} label={item ? `Edit ${item.name}` : "New stock item"} size="lg" busy={busy} busyLabel="Saving the item...">
      <SheetTitle icon={item ? Pencil : PackagePlus} title={item ? "Edit item" : "New stock item"} text="Shared by every branch. Each branch keeps its own amounts." />

      <section className="grid gap-3 sm:grid-cols-2">
        <Field label="Name (English)">
          <input autoFocus={!item} value={name} onChange={(e) => setName(e.target.value)} placeholder="Fresh milk" maxLength={120} className={inputClass} />
        </Field>
        <Field label="Name (Khmer)">
          <input value={nameKm} onChange={(e) => setNameKm(e.target.value)} placeholder="ទឹកដោះគោស្រស់" maxLength={120} className={inputClass} />
        </Field>
        <Field label="Group">
          <input value={group} onChange={(e) => setGroup(e.target.value)} list="stock-groups" placeholder="Dairy" maxLength={60} className={inputClass} />
        </Field>
        <Field label="Usual supplier">
          <select value={supplierId ?? ""} onChange={(e) => setSupplierId(e.target.value ? Number(e.target.value) : null)} className={inputClass}>
            <option value="">None</option>
            {data.suppliers.map((s) => (
              <option key={s.id} value={s.id}>{s.name}</option>
            ))}
          </select>
        </Field>
        <datalist id="stock-groups">
          {data.groups.map((g) => <option key={g} value={g} />)}
        </datalist>
      </section>

      <section className="flex flex-col gap-3 rounded-3xl border border-[var(--line)] p-4">
        <div>
          <h3 className="font-bold">Units</h3>
          <p className="text-sm text-[var(--muted)]">Count in the smallest unit your recipes use. Add bigger units for buying and counting, smallest first.</p>
        </div>

        <div className="grid gap-3 sm:grid-cols-2">
          <Field label="Smallest unit" hint={item?.base_locked ? "Fixed once stock has moved, so history stays right." : "g, ml or pcs, or type your own (slice, ស្លឹក...)."}>
            <div className="relative">
              <input
                value={base}
                onChange={(e) => setBase(e.target.value)}
                list="stock-base-units"
                placeholder="g, ml, pcs..."
                maxLength={20}
                disabled={item?.base_locked}
                className={`${inputClass} ${item?.base_locked ? "pr-10 opacity-70" : ""}`}
              />
              {item?.base_locked && <Lock className="absolute top-1/2 right-3.5 size-4 -translate-y-1/2 text-[var(--muted)]" aria-hidden />}
            </div>
          </Field>
          <Field label="Minimum to keep" hint="Below this = Medium alert, below twice = Low.">
            <div className="flex items-center gap-2">
              <input inputMode="decimal" value={min} onChange={(e) => setMin(e.target.value)} placeholder="0" className={`${inputClass} tabular-nums`} />
              <span className="w-12 shrink-0 text-sm text-[var(--muted)]">{baseName}</span>
            </div>
          </Field>
          <datalist id="stock-base-units">
            {data.unit_suggestions.base.map((u) => <option key={u} value={u} />)}
          </datalist>
          <datalist id="stock-pack-units">
            {data.unit_suggestions.pack.map((u) => <option key={u} value={u} />)}
          </datalist>
        </div>

        {units.length > 0 && (
          <ul className="flex flex-col gap-2">
            {units.map((u, i) => {
              // A unit is made of the smallest unit or a unit above it.
              const inner = [baseName, ...units.slice(0, i).map((x) => x.name.trim())].filter(Boolean);
              return (
                <li key={u.key} className="anim-fade-up flex flex-col gap-2 rounded-2xl bg-[var(--surface-2)] p-3">
                  <div className="flex flex-wrap items-center gap-2 text-sm">
                    <span>1</span>
                    <input value={u.name} onChange={(e) => rename(u, e.target.value)} list="stock-pack-units" placeholder="bottle" maxLength={20} className={`${inputClass} h-11 w-36`} aria-label="Unit name" />
                    <span>holds</span>
                    <input inputMode="decimal" value={u.size} onChange={(e) => update(u.key, { size: e.target.value })} placeholder="0" className={`${inputClass} h-11 w-24 tabular-nums`} aria-label="How much it holds" />
                    <select
                      value={u.size_unit ?? baseName}
                      onChange={(e) => update(u.key, { size_unit: e.target.value === baseName ? null : e.target.value })}
                      className={`${inputClass} h-11 w-auto`}
                      aria-label="Of which unit"
                    >
                      {inner.map((n) => <option key={n} value={n}>{n}</option>)}
                    </select>
                    <button
                      type="button"
                      aria-label={`Remove ${u.name || "unit"}`}
                      onClick={() => setUnits((list) => list.filter((x) => x.key !== u.key))}
                      className="ml-auto grid size-10 place-items-center rounded-2xl text-[var(--muted)] hover:bg-[var(--danger-bg)] hover:text-[var(--danger)]"
                    >
                      <Trash2 className="size-4" aria-hidden />
                    </button>
                  </div>
                  <label className="flex items-center gap-2 text-sm">
                    <input type="checkbox" checked={u.is_purchase} onChange={(e) => setUnits((list) => list.map((x) => (x.key === u.key ? { ...x, is_purchase: e.target.checked } : e.target.checked ? { ...x, is_purchase: false } : x)))} className="size-4 accent-[var(--brand)]" />
                    Used when buying (picked first at stock in)
                  </label>
                </li>
              );
            })}
          </ul>
        )}
        <Button
          tone="neutral"
          size="sm"
          icon={units.length ? ArrowDown : Plus}
          className="self-start"
          onClick={() => setUnits((list) => [...list, { key: newKey(), id: null, name: "", size: "", size_unit: list.length ? list[list.length - 1].name.trim() || null : null, is_purchase: list.length === 0 }])}
        >
          {units.length ? "Add a bigger unit" : "Add a unit (bottle, box...)"}
        </Button>
      </section>

      <section className="flex flex-col gap-3">
        <div className="flex flex-wrap gap-2">
          <Chip active={expiry} onClick={() => setExpiry(!expiry)}>Has a use-by date</Chip>
          <Chip active={!active} onClick={() => setActive(!active)}>Not in use (hide)</Chip>
        </div>
        {expiry && (
          <Field label="Usually keeps (days)" hint="Fills in the use-by date at stock in.">
            <input inputMode="numeric" value={days} onChange={(e) => setDays(e.target.value.replace(/\D/g, ""))} placeholder="7" className={`${inputClass} max-w-32`} />
          </Field>
        )}
        <Field label="SKU / barcode (optional)">
          <input value={sku} onChange={(e) => setSku(e.target.value)} maxLength={60} className={`${inputClass} max-w-xs`} />
        </Field>
      </section>

      {error && <Alert>{error}</Alert>}

      <Button size="lg" icon={item ? Pencil : PackagePlus} loading={busy} disabled={!ready} onClick={() => void save()}>
        {busy ? "Saving..." : item ? "Save changes" : "Add item"}
      </Button>
    </Sheet>
  );
}
