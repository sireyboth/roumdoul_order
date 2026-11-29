"use client";

import { useState } from "react";
import { ClipboardCheck, Layers } from "lucide-react";
import { shortDate, staffApi, type StockState } from "@/lib/staff";
import Sheet from "../../sheet";
import { Alert, Button, inputClass } from "../../ui";
import { ItemPicker, SheetTitle } from "./parts";
import { cleanNumber } from "@/lib/number";

/**
 * Count what is on the shelf. One box per unit ("2 box + 3 bottle + 120 ml"): they are
 * added up, so nobody converts. Items with several batches can be counted batch by batch.
 */
export default function CountSheet({
  branchId,
  state,
  startWith,
  onDone,
  onClose,
}: {
  branchId: number;
  state: StockState;
  startWith?: number | null;
  onDone: (message: string) => Promise<void>;
  onClose: () => void;
}) {
  const [itemId, setItemId] = useState<number | null>(startWith ?? null);
  const item = state.ingredients.find((i) => i.id === itemId);
  const [parts, setParts] = useState<Record<string, string>>({});
  const [byBatch, setByBatch] = useState(false);
  const [batches, setBatches] = useState<Record<number, string>>({});
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  // Biggest unit first: count boxes, then loose bottles, then what is left.
  const units = item ? [...item.units].sort((a, b) => b.factor - a.factor) : [];
  const anyTyped = byBatch ? item?.batches.some((b) => batches[b.id] !== undefined && batches[b.id] !== "") : Object.values(parts).some((v) => v !== "");

  async function save() {
    if (!item) return;
    setBusy(true);
    setError(null);
    try {
      const body = byBatch
        ? { ingredient_id: item.id, batches: item.batches.filter((b) => (batches[b.id] ?? "") !== "").map((b) => ({ id: b.id, quantity: cleanNumber(batches[b.id]), unit_id: null })) }
        : { ingredient_id: item.id, parts: units.filter((u) => (parts[String(u.id ?? 0)] ?? "") !== "").map((u) => ({ quantity: cleanNumber(parts[String(u.id ?? 0)]), unit_id: u.id })) };
      const result = await staffApi<{ difference: number; difference_text: string }>(`branches/${branchId}/stock/count`, { method: "POST", body });
      await onDone(result.difference === 0 ? `${item.name}: same as the system.` : result.difference > 0 ? `${item.name}: found ${result.difference_text.replace("+", "")} more.` : `${item.name}: ${result.difference_text.replace("-", "")} missing.`);
    } catch (e) {
      setError(e instanceof Error ? e.message : "Could not save.");
    } finally {
      setBusy(false);
    }
  }

  return (
    <Sheet onClose={onClose} label="Count" size="md" busy={busy} busyLabel="Saving the count...">
      <SheetTitle icon={ClipboardCheck} tone="neutral" title="Count" text="Type what is really on the shelf." />

      <ItemPicker items={state.ingredients} value={itemId} onChange={(id) => { setItemId(id); setParts({}); setBatches({}); setByBatch(false); }} autoFocus={!startWith} />

      {item && (
        <>
          <p className="text-sm text-[var(--muted)]">The system says <strong className="text-[var(--fg)]">{item.quantity_text}</strong></p>

          {item.batches.length > 1 && (
            <button type="button" onClick={() => setByBatch(!byBatch)} className="flex items-center gap-2 self-start rounded-full bg-[var(--chip)] px-3 py-1.5 text-sm font-semibold">
              <Layers className="size-4" aria-hidden />
              {byBatch ? "Count the total instead" : "Count each batch"}
            </button>
          )}

          {byBatch ? (
            <ul className="flex flex-col gap-2">
              {item.batches.map((b) => (
                <li key={b.id} className="flex items-center gap-3 rounded-2xl border border-[var(--line)] p-3">
                  <span className="min-w-0 flex-1">
                    <span className="block font-semibold">{b.code}</span>
                    <span className="block text-xs text-[var(--muted)]">System: {b.text}{b.expires_on ? ` · use by ${shortDate(b.expires_on)}` : ""}</span>
                  </span>
                  <input inputMode="decimal" value={batches[b.id] ?? ""} onChange={(e) => setBatches({ ...batches, [b.id]: e.target.value })} placeholder="0" className={`${inputClass} w-24 text-right`} />
                  <span className="w-10 text-sm text-[var(--muted)]">{item.base_unit}</span>
                </li>
              ))}
            </ul>
          ) : (
            <div className={`grid gap-2 ${units.length > 2 ? "grid-cols-3" : units.length === 2 ? "grid-cols-2" : "grid-cols-1"}`}>
              {units.map((u, i) => (
                <label key={u.id ?? 0} className="flex flex-col gap-1">
                  <span className="text-sm font-semibold">{u.name}</span>
                  <input
                    inputMode="decimal"
                    autoFocus={i === 0 && Boolean(startWith)}
                    value={parts[String(u.id ?? 0)] ?? ""}
                    onChange={(e) => setParts({ ...parts, [String(u.id ?? 0)]: e.target.value })}
                    placeholder="0"
                    className={`${inputClass} text-lg font-semibold tabular-nums`}
                  />
                </label>
              ))}
            </div>
          )}
        </>
      )}

      {error && <Alert>{error}</Alert>}

      <Button size="lg" icon={ClipboardCheck} loading={busy} disabled={!item || !anyTyped} onClick={() => void save()}>
        {busy ? "Saving..." : "Save count"}
      </Button>
    </Sheet>
  );
}
