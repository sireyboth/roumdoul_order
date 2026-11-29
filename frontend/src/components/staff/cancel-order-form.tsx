"use client";

import { useState } from "react";
import { Ban } from "lucide-react";
import { CANCEL_REASONS, staffApi } from "@/lib/staff";
import { useSave } from "@/hooks/use-save";
import { Alert, Button, inputClass } from "../ui";

/**
 * Cancel one order from the bill: a reason, then "Was it already made?" (Not yet = ingredients
 * back in stock, Already made = waste). Used for orders that skipped the Kitchen/Bar screens
 * (made at the counter), which can be cancelled while the bill has no payment.
 */
export default function CancelOrderForm({
  orderId,
  orderNumber,
  onCancel,
  onDone,
}: {
  orderId: number;
  orderNumber: number;
  onCancel: () => void;
  onDone: () => Promise<void>;
}) {
  const [reason, setReason] = useState("");
  const [made, setMade] = useState<boolean | null>(null);
  const { busy, error, run } = useSave("Could not cancel the order.");
  const ready = reason.trim() !== "" && made !== null;

  return (
    <form
      className="anim-fade-in flex flex-col gap-3 rounded-2xl border-2 border-[var(--danger)] bg-[var(--danger-bg)] p-3.5"
      onSubmit={(e) => {
        e.preventDefault();
        if (!ready) return;
        void run(async () => {
          await staffApi(`orders/${orderId}/status`, { method: "POST", body: { status: "cancelled", reason: reason.trim(), made } });
          await onDone();
        });
      }}
    >
      <p className="font-bold text-[var(--danger)]">Cancel order #{orderNumber}?</p>

      <div className="flex flex-col gap-1.5">
        <span className="text-sm font-semibold">Reason</span>
        <div className="flex flex-wrap gap-1.5">
          {CANCEL_REASONS.map((r) => (
            <button
              key={r}
              type="button"
              onClick={() => setReason(r)}
              className={`rounded-full px-2.5 py-1 text-xs font-semibold transition ${reason === r ? "bg-[var(--danger)] text-white" : "bg-[var(--surface)] text-[var(--fg)] hover:bg-[var(--chip)]"}`}
            >
              {r}
            </button>
          ))}
        </div>
        <input value={reason} maxLength={255} onChange={(e) => setReason(e.target.value)} placeholder="Or type a reason" className={`${inputClass} text-sm`} />
      </div>

      <div className="flex flex-col gap-1.5" role="radiogroup" aria-label="Was it already made?">
        <span className="text-sm font-semibold">Was it already made?</span>
        <div className="grid grid-cols-2 gap-2">
          {[
            { value: false, label: "Not yet", hint: "Back in stock" },
            { value: true, label: "Already made", hint: "Counts as waste" },
          ].map((o) => (
            <button
              key={o.label}
              type="button"
              role="radio"
              aria-checked={made === o.value}
              onClick={() => setMade(o.value)}
              className={`flex flex-col rounded-xl px-3 py-2 text-left text-sm font-semibold transition ${
                made === o.value ? "bg-[var(--danger)] text-white" : "bg-[var(--surface)] text-[var(--fg)] hover:bg-[var(--chip)]"
              }`}
            >
              {o.label}
              <span className={`text-xs font-normal ${made === o.value ? "text-white/85" : "text-[var(--muted)]"}`}>{o.hint}</span>
            </button>
          ))}
        </div>
      </div>

      {error && <Alert>{error}</Alert>}

      <div className="grid grid-cols-2 gap-2">
        <Button tone="neutral" onClick={onCancel} disabled={busy}>
          Keep order
        </Button>
        <Button type="submit" tone="danger" icon={Ban} loading={busy} disabled={!ready}>
          Cancel order
        </Button>
      </div>
    </form>
  );
}
