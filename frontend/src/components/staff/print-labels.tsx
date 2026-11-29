"use client";

import type { StockReceipt } from "@/lib/staff";
import { usePrint } from "./use-print";
import { PrintLoading, PrintToolbar } from "./chrome";

const day = (iso: string) => new Date(`${iso}T00:00:00`).toLocaleDateString("en-GB", { day: "2-digit", month: "short", year: "numeric" });

/**
 * "Use by" labels for a delivery, 80 mm, one per item, cut between them. The batch code
 * matches the Stock screen, so staff take the oldest first and waste/counts name the batch.
 */
export default function PrintLabels({ receiptId, auto }: { receiptId: number; auto: boolean }) {
  const { data, error } = usePrint<StockReceipt>(`stock-receipts/${receiptId}/labels`, auto);

  if (error) return <p className="p-6 text-[var(--danger)]">{error}</p>;
  if (!data) return <PrintLoading />;

  return (
    <>
      <PrintToolbar />
      <div className="paper">
        {data.batches.map((b, i) => (
          <section key={b.id} className={i > 0 ? "mt-3 border-t-2 border-dashed border-black pt-3" : ""}>
            <p className="text-lg leading-tight font-black">{b.ingredient_km || b.ingredient}</p>
            {b.ingredient_km && <p className="text-sm">{b.ingredient}</p>}
            <p className="mt-1 text-2xl font-black">{b.expires_on ? `USE BY ${day(b.expires_on)}` : "NO USE-BY DATE"}</p>
            <p className="flex justify-between text-sm">
              <span>Batch {b.code}</span>
              <span>{b.quantity_text}</span>
            </p>
            <p className="text-xs">In {day(b.received_on)}{data.supplier ? ` · ${data.supplier}` : ""} · {data.branch}</p>
          </section>
        ))}
      </div>
    </>
  );
}
