"use client";

import { useState } from "react";
import { Trash2 } from "lucide-react";
import { shortDate, staffApi, type StockState } from "@/lib/staff";
import Sheet from "../../sheet";
import { Alert, Button } from "../../ui";
import { AmountUnit, ItemPicker, SheetTitle, chipClass } from "./parts";
import { cleanNumber, readNumber } from "@/lib/number";

/** Thrown away, spilled, staff drink. Pick the batch (e.g. the expired one) or leave it to "oldest first". */
export default function WasteSheet({
  branchId,
  state,
  startWith,
  startBatch,
  onDone,
  onClose,
}: {
  branchId: number;
  state: StockState;
  startWith?: number | null;
  startBatch?: number | null;
  onDone: (message: string) => Promise<void>;
  onClose: () => void;
}) {
  const [itemId, setItemId] = useState<number | null>(startWith ?? null);
  const item = state.ingredients.find((i) => i.id === itemId);
  const [amount, setAmount] = useState("");
  const [unitId, setUnitId] = useState<number | null>(null);
  const [batchId, setBatchId] = useState<number | null>(startBatch ?? null);
  const [reason, setReason] = useState(startBatch ? "Expired" : "");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const ready = item && (readNumber(amount) ?? 0) > 0 && reason;

  async function save() {
    if (!item) return;
    setBusy(true);
    setError(null);
    try {
      await staffApi(`branches/${branchId}/stock/waste`, {
        method: "POST",
        body: { ingredient_id: item.id, quantity: cleanNumber(amount), unit_id: unitId, batch_id: batchId, reason },
      });
      const unit = item.units.find((u) => u.id === unitId)?.name ?? item.base_unit;
      await onDone(`${amount} ${unit} ${item.name} taken out of stock.`);
    } catch (e) {
      setError(e instanceof Error ? e.message : "Could not save.");
    } finally {
      setBusy(false);
    }
  }

  return (
    <Sheet onClose={onClose} label="Waste" size="md" busy={busy} busyLabel="Taking out of stock...">
      <SheetTitle icon={Trash2} tone="danger" title="Waste" text="Thrown away, spilled, broken or a staff drink." />

      <ItemPicker items={state.ingredients} value={itemId} onChange={(id) => { setItemId(id); setUnitId(null); setBatchId(null); }} autoFocus={!startWith} />

      {item && (
        <>
          <p className="text-sm text-[var(--muted)]">In stock: <strong className="text-[var(--fg)]">{item.quantity_text}</strong></p>
          <AmountUnit item={item} amount={amount} unitId={unitId} onAmount={setAmount} onUnit={setUnitId} autoFocus={Boolean(startWith)} />

          {item.batches.length > 1 && (
            <div className="flex flex-col gap-1.5">
              <span className="text-sm font-semibold">From which batch?</span>
              <div className="flex flex-wrap gap-2">
                <button type="button" onClick={() => setBatchId(null)} className={chipClass(batchId === null)}>Oldest first</button>
                {item.batches.map((b) => (
                  <button key={b.id} type="button" onClick={() => setBatchId(b.id)} className={chipClass(batchId === b.id)}>
                    {b.code} · {b.text}{b.expires_on ? ` · ${shortDate(b.expires_on)}` : ""}
                  </button>
                ))}
              </div>
            </div>
          )}

          <div className="flex flex-col gap-1.5">
            <span className="text-sm font-semibold">Why?</span>
            <div className="flex flex-wrap gap-2">
              {state.waste_reasons.map((r) => (
                <button key={r} type="button" onClick={() => setReason(r)} className={chipClass(reason === r)}>{r}</button>
              ))}
            </div>
          </div>

        </>
      )}

      {error && <Alert>{error}</Alert>}

      <Button tone="danger" size="lg" icon={Trash2} loading={busy} disabled={!ready} onClick={() => void save()}>
        {busy ? "Saving..." : "Take out of stock"}
      </Button>
    </Sheet>
  );
}
