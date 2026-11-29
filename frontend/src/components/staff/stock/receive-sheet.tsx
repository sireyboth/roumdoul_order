"use client";

import { useState } from "react";
import { PackagePlus, Plus, Printer, Trash2, Truck, UserPlus } from "lucide-react";
import { labelsUrl, staffApi, type StockReceipt, type StockState, type StockSupplier, type StockUnit } from "@/lib/staff";
import { formatMoney, parseAmount } from "@/lib/money";
import Sheet from "../../sheet";
import { Alert, Button, SuccessMark, inputClass } from "../../ui";
import { AddUnitForm, AmountUnit, ItemPicker, SheetTitle, chipClass, defaultUnit, newKey } from "./parts";
import { cleanNumber, readNumber } from "@/lib/number";

type Line = { key: string; ingredient_id: number | null; quantity: string; unit_id: number | null; cost: string; expires_on: string };

const addDays = (today: string, days: number) => {
  const d = new Date(`${today}T00:00:00`);
  d.setDate(d.getDate() + days);
  return d.toISOString().slice(0, 10);
};

/**
 * Stock in (a delivery). Tap a supplier: their last delivery fills in, change only what is
 * different. Use-by dates fill in from each item's shelf life. After saving: print labels.
 */
export default function ReceiveSheet({
  branchId,
  state,
  startWith,
  onDone,
  onClose,
}: {
  branchId: number;
  state: StockState;
  startWith?: number | null;
  onDone: () => Promise<unknown>;
  onClose: () => void;
}) {
  // Units added from this sheet show at once (the next poll brings them too).
  const [addedUnits, setAddedUnits] = useState<Record<number, StockUnit[]>>({});
  const [unitFor, setUnitFor] = useState<string | null>(null);
  const items = state.ingredients.map((i) => (addedUnits[i.id] ? { ...i, units: addedUnits[i.id] } : i));
  const find = (id: number | null) => items.find((i) => i.id === id);
  const blank = (ingredientId: number | null = null): Line => {
    const item = find(ingredientId);
    return {
      key: newKey(),
      ingredient_id: ingredientId,
      quantity: "",
      unit_id: defaultUnit(item, true),
      cost: "",
      expires_on: item?.shelf_life_days ? addDays(state.today, item.shelf_life_days) : "",
    };
  };

  const [suppliers, setSuppliers] = useState<StockSupplier[]>(state.suppliers);
  const [supplierId, setSupplierId] = useState<number | null>(null);
  const [lines, setLines] = useState<Line[]>([blank(startWith ?? null)]);
  const [reference, setReference] = useState("");
  const [adding, setAdding] = useState(false);
  const [newName, setNewName] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [key] = useState(newKey);
  const [done, setDone] = useState<StockReceipt | null>(null);
  const currency = state.currency;

  function pickSupplier(s: StockSupplier) {
    setSupplierId(s.id === supplierId ? null : s.id);
    if (s.id === supplierId || s.usual.length === 0) return;
    setLines(
      s.usual.map((u) => {
        const item = find(u.ingredient_id);
        return {
          key: newKey(),
          ingredient_id: u.ingredient_id,
          quantity: u.quantity,
          unit_id: u.unit_id,
          cost: u.cost ? String(u.cost / (currency === "KHR" ? 1 : 100)) : "",
          expires_on: item?.shelf_life_days ? addDays(state.today, item.shelf_life_days) : "",
        };
      }),
    );
  }

  async function addSupplier() {
    if (!newName.trim()) return;
    try {
      const s = await staffApi<StockSupplier>(`branches/${branchId}/stock/suppliers`, { method: "POST", body: { name: newName.trim() } });
      setSuppliers((list) => [...list.filter((x) => x.id !== s.id), s].sort((a, b) => a.name.localeCompare(b.name)));
      setSupplierId(s.id);
      setAdding(false);
      setNewName("");
    } catch (e) {
      setError(e instanceof Error ? e.message : "Could not add the supplier.");
    }
  }

  const update = (key: string, patch: Partial<Line>) => setLines((ls) => ls.map((l) => (l.key === key ? { ...l, ...patch } : l)));
  const filled = lines.filter((l) => l.ingredient_id && (readNumber(l.quantity) ?? 0) > 0);
  // A line with something typed that is not a good amount or cost blocks saving with a reason,
  // instead of being left out (or saved at $0) without a word.
  const problem = lines.reduce<string | null>((found, l, i) => {
    if (found || !l.ingredient_id) return found;
    if (l.quantity.trim() !== "" && (readNumber(l.quantity) ?? 0) <= 0) return `Line ${i + 1}: type how much came in, like 2 or 2.5.`;
    if (l.cost.trim() !== "" && parseAmount(l.cost, currency) === null) return `Line ${i + 1}: the cost must be a number above 0, or leave it empty.`;
    return null;
  }, null);
  const total = filled.reduce((sum, l) => sum + (parseAmount(l.cost, currency) ?? 0), 0);

  async function save() {
    setBusy(true);
    setError(null);
    try {
      const receipt = await staffApi<StockReceipt>(`branches/${branchId}/stock/receive`, {
        method: "POST",
        body: {
          idempotency_key: key,
          supplier_id: supplierId,
          reference: reference.trim() || null,
          lines: filled.map((l) => ({
            ingredient_id: l.ingredient_id,
            quantity: cleanNumber(l.quantity),
            unit_id: l.unit_id,
            cost: parseAmount(l.cost, currency) ?? 0,
            expires_on: l.expires_on || null,
          })),
        },
      });
      await onDone();
      setDone(receipt);
    } catch (e) {
      setError(e instanceof Error ? e.message : "Could not save.");
    } finally {
      setBusy(false);
    }
  }

  if (done) {
    const dated = done.batches.filter((b) => b.expires_on);
    return (
      <Sheet onClose={onClose} label="Stock in saved" size="md">
        <div className="flex flex-col items-center gap-3 py-4 text-center">
          <SuccessMark />
          <h2 className="text-xl font-bold">Added to stock</h2>
          <p className="text-[var(--muted)]">
            {done.batches.length} {done.batches.length === 1 ? "item" : "items"}
            {done.total_cost > 0 ? ` · ${formatMoney(done.total_cost, done.currency)}` : ""}
            {done.supplier ? ` · ${done.supplier}` : ""}
          </p>
          {dated.length > 0 && (
            <p className="max-w-sm text-sm text-[var(--muted)]">Stick a &quot;Use by&quot; label on each one, so the team takes the oldest first.</p>
          )}
        </div>
        <div className="flex flex-col gap-2 sm:flex-row">
          {state.printing && (
            <a href={labelsUrl(done.id)} target="_blank" rel="noreferrer" className="inline-flex h-14 flex-1 items-center justify-center gap-2 rounded-2xl bg-[var(--brand)] px-5 font-semibold text-white dark:text-[#06140f]">
              <Printer className="size-5" aria-hidden /> Print labels
            </a>
          )}
          <Button tone="neutral" size="lg" className="flex-1" onClick={onClose}>
            Done
          </Button>
        </div>
      </Sheet>
    );
  }

  return (
    <Sheet onClose={onClose} label="Stock in" size="xl" busy={busy} busyLabel="Adding to stock...">
      <SheetTitle icon={PackagePlus} title="Stock in" text="A delivery or a purchase from the market." />

      <section className="flex flex-col gap-2">
        <span className="text-sm font-semibold">From</span>
        <div className="flex flex-wrap gap-2">
          {suppliers.map((s) => (
            <button key={s.id} type="button" onClick={() => pickSupplier(s)} className={chipClass(s.id === supplierId)}>
              <Truck className="mr-1 inline size-3.5" aria-hidden />
              {s.name}
            </button>
          ))}
          {adding ? (
            <span className="flex gap-1">
              <input autoFocus value={newName} onChange={(e) => setNewName(e.target.value)} onKeyDown={(e) => e.key === "Enter" && void addSupplier()} placeholder="Supplier name" className={`${inputClass} h-9 w-44`} />
              <Button size="sm" onClick={() => void addSupplier()}>Add</Button>
            </span>
          ) : (
            <button type="button" onClick={() => setAdding(true)} className={chipClass(false)}>
              <UserPlus className="mr-1 inline size-3.5" aria-hidden /> New supplier
            </button>
          )}
        </div>
        {supplierId && <p className="text-xs text-[var(--muted)]">Their last delivery is filled in below. Change only what is different.</p>}
      </section>

      <ul className="flex flex-col gap-3">
        {lines.map((l, index) => {
          const item = find(l.ingredient_id);
          return (
            <li key={l.key} className="anim-fade-up flex flex-col gap-3 rounded-3xl border border-[var(--line)] p-3 sm:p-4">
              <div className="flex items-start gap-2">
                <div className="min-w-0 flex-1">
                  <ItemPicker
                    items={items}
                    value={l.ingredient_id}
                    autoFocus={!l.ingredient_id && index === lines.length - 1 && index > 0}
                    onChange={(id) => {
                      const it = find(id);
                      update(l.key, { ingredient_id: id, unit_id: defaultUnit(it, true), expires_on: it?.shelf_life_days ? addDays(state.today, it.shelf_life_days) : "" });
                    }}
                  />
                </div>
                {lines.length > 1 && (
                  <button type="button" aria-label="Remove line" onClick={() => setLines((ls) => ls.filter((x) => x.key !== l.key))} className="grid size-11 place-items-center rounded-2xl text-[var(--muted)] hover:bg-[var(--danger-bg)] hover:text-[var(--danger)]">
                    <Trash2 className="size-4" aria-hidden />
                  </button>
                )}
              </div>
              {item && (
                <div className="grid gap-3 sm:grid-cols-[1.4fr_1fr_1fr]">
                  <AmountUnit item={item} amount={l.quantity} unitId={l.unit_id} onAmount={(v) => update(l.key, { quantity: v })} onUnit={(u) => update(l.key, { unit_id: u })} onAddUnit={() => setUnitFor(l.key)} />
                  <label className="flex flex-col gap-1.5">
                    <span className="text-sm font-semibold">Cost (total)</span>
                    <input inputMode="decimal" value={l.cost} onChange={(e) => update(l.key, { cost: e.target.value })} placeholder={currency === "KHR" ? "៛" : "$"} className={inputClass} />
                  </label>
                  <label className="flex flex-col gap-1.5">
                    <span className="text-sm font-semibold">Use by {item.track_expiry ? "" : "(optional)"}</span>
                    <input type="date" value={l.expires_on} min={state.today} onChange={(e) => update(l.key, { expires_on: e.target.value })} className={inputClass} />
                  </label>
                </div>
              )}
              {item && unitFor === l.key && (
                <AddUnitForm
                  branchId={branchId}
                  item={item}
                  onCancel={() => setUnitFor(null)}
                  onAdded={(units, unitId) => {
                    setAddedUnits((m) => ({ ...m, [item.id]: units }));
                    update(l.key, { unit_id: unitId });
                    setUnitFor(null);
                  }}
                />
              )}
            </li>
          );
        })}
      </ul>

      <Button tone="neutral" icon={Plus} onClick={() => setLines((ls) => [...ls, blank()])} className="self-start">
        Add item
      </Button>

      <label className="flex flex-col gap-1.5">
        <span className="text-sm font-semibold">Invoice no. (optional)</span>
        <input value={reference} onChange={(e) => setReference(e.target.value)} className={inputClass} maxLength={60} />
      </label>

      {problem && <Alert>{problem}</Alert>}
      {error && <Alert>{error}</Alert>}

      <div className="sticky bottom-0 -mx-5 flex items-center gap-3 border-t border-[var(--line)] bg-[var(--surface)] px-5 pt-3 sm:-mx-7 sm:px-7">
        <p className="flex-1 text-sm text-[var(--muted)]">
          {filled.length} {filled.length === 1 ? "item" : "items"}
          {total > 0 ? ` · ${formatMoney(total, currency)}` : ""}
        </p>
        <Button size="lg" icon={PackagePlus} loading={busy} disabled={filled.length === 0 || problem !== null} onClick={() => void save()}>
          {busy ? "Saving..." : "Add to stock"}
        </Button>
      </div>
    </Sheet>
  );
}
