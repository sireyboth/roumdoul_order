"use client";

import { Plus, Trash2 } from "lucide-react";
import { useEffect, useState } from "react";
import { Button } from "@/components/ui";
import { money } from "@/lib/office";
import { useOffice } from "./context";
import { SelectField, TextField, type Errors } from "./form";
import type { Lookups } from "./menu-shared";

export type RecipeLine = { id?: number; ingredient_id: number | ""; quantity: string; unit_id: number; menu_item_id?: number | null; replaces_ingredient_id?: number | null };

/**
 * "Uses from stock": one row per ingredient with the amount in any of its units (30 ml,
 * 1 bottle). On an option it can be "only on" one item and "instead of" another ingredient.
 */
export function RecipeEditor({ lines, onChange, lookups, forOption = false, errors, field = "recipe", price, disabled }: { lines: RecipeLine[]; onChange: (l: RecipeLine[]) => void; lookups: Lookups; forOption?: boolean; errors?: Errors; field?: string; price?: number | null; disabled?: boolean }) {
  const set = (i: number, patch: Partial<RecipeLine>) => onChange(lines.map((l, j) => (j === i ? { ...l, ...patch } : l)));
  const ingredientOptions = lookups.ingredients.map((g) => ({ value: g.id, label: g.name }));

  if (!lookups.ingredients.length) {
    return <p className="rounded-2xl bg-[var(--surface-2)] px-4 py-3 text-sm text-[var(--muted)]">No stock items yet. Staff add them on the staff Stock screen (Items tab); then you can pick them here.</p>;
  }

  return (
    <div className="flex flex-col gap-3">
      {lines.map((line, i) => {
        const units = lookups.ingredients.find((g) => g.id === line.ingredient_id)?.units ?? [];
        return (
          <div key={line.id ?? `n${i}`} className={`grid items-start gap-2 rounded-2xl border border-[var(--line)] p-3 ${forOption ? "sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1.3fr]" : "sm:grid-cols-[2fr_1fr_1.3fr_auto]"}`}>
            <SelectField label="Item from stock" value={line.ingredient_id} onChange={(v) => set(i, { ingredient_id: v ? Number(v) : "", unit_id: 0 })} placeholder="Pick..." options={ingredientOptions} error={errors?.[`${field}.${i}.ingredient_id`]} disabled={disabled} />
            <TextField label="Amount" inputMode="decimal" value={line.quantity} onChange={(v) => set(i, { quantity: v })} error={errors?.[`${field}.${i}.quantity`]} disabled={disabled} />
            <SelectField label="Unit" value={line.unit_id} onChange={(v) => set(i, { unit_id: Number(v) || 0 })} options={units.length ? units.map((u) => ({ value: u.id, label: u.label })) : [{ value: 0, label: "—" }]} disabled={disabled} />
            {forOption && (
              <>
                <SelectField label="Only on" value={line.menu_item_id ?? ""} onChange={(v) => set(i, { menu_item_id: v ? Number(v) : null })} placeholder="Any item" options={lookups.all_items.map((m) => ({ value: m.id, label: m.label }))} disabled={disabled} />
                <SelectField label="Instead of" value={line.replaces_ingredient_id ?? ""} onChange={(v) => set(i, { replaces_ingredient_id: v ? Number(v) : null })} placeholder="Nothing (it is extra)" options={ingredientOptions} disabled={disabled} />
              </>
            )}
            {!disabled && (
              <button type="button" onClick={() => onChange(lines.filter((_, j) => j !== i))} className="grid size-11 place-items-center self-end rounded-2xl text-[var(--muted)] hover:bg-[var(--danger-bg)] hover:text-[var(--danger)]" aria-label="Remove this line">
                <Trash2 className="size-4" />
              </button>
            )}
          </div>
        );
      })}
      {!disabled && (
        <Button tone="neutral" size="sm" icon={Plus} className="self-start" onClick={() => onChange([...lines, { ingredient_id: "", quantity: "", unit_id: 0 }])}>
          {forOption ? "Add stock used by this choice" : "Add ingredient"}
        </Button>
      )}
      {!forOption && <RecipeCost lines={lines} price={price ?? null} />}
    </div>
  );
}

/** "Cost of one: $0.42 · 19% of the price", at the last purchase price. */
function RecipeCost({ lines, price }: { lines: RecipeLine[]; price: number | null }) {
  const { api, ctx } = useOffice();
  const [cost, setCost] = useState<{ cost: number; percent: number | null } | null>(null);
  const key = JSON.stringify([lines.map((l) => [l.ingredient_id, l.quantity, l.unit_id]), price]);

  useEffect(() => {
    const ready = lines.filter((l) => l.ingredient_id && Number(l.quantity) > 0);
    if (!ready.length) {
      const id = window.setTimeout(() => setCost(null), 0);
      return () => window.clearTimeout(id);
    }
    const id = window.setTimeout(() => {
      api<{ cost: number; percent: number | null }>("menu/recipe-cost", { method: "POST", body: { lines: ready, price } })
        .then(setCost)
        .catch(() => setCost(null));
    }, 400);
    return () => window.clearTimeout(id);
    // eslint-disable-next-line react-hooks/exhaustive-deps -- `key` sums up lines and price
  }, [key, api]);

  return (
    <p className="rounded-2xl bg-[var(--surface-2)] px-4 py-3 text-sm">
      <span className="font-semibold">Cost of one (at the last purchase price): </span>
      {cost ? `${money(cost.cost, ctx.company.currency)}${cost.percent !== null ? ` · ${cost.percent}% of the price` : ""} (sizes and extras not included)` : "—"}
    </p>
  );
}
