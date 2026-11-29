"use client";

import { SlidersHorizontal, StickyNote, X } from "lucide-react";
import type { CartLine, Lang, MenuItem } from "@/lib/types";
import { formatMoney } from "@/lib/money";
import { pick, t } from "@/lib/i18n";
import { OptionGroupFields, QuantityStepper, useItemChoices } from "./item-sheet";
import { inputClass } from "./ui";
import { cutText } from "@/lib/text";

/**
 * The item sheet's choices as a fixed side panel (staff New order on wide screens), so a waiter
 * can pick options without a pop-up covering the menu. Empty until an item with choices is tapped.
 * Give it `key={item.id}` so the choices reset for each item.
 */
export default function ItemOptionsPanel({
  item,
  lang,
  currency,
  onAdd,
  onClose,
  className = "",
}: {
  item: MenuItem | null;
  lang: Lang;
  currency: "USD" | "KHR";
  onAdd: (line: CartLine) => void;
  onClose: () => void;
  className?: string;
}) {
  const box = `flex flex-col rounded-3xl border border-[var(--line)] bg-[var(--surface)] shadow-card ${className}`;

  if (!item) {
    return (
      <section className={box} aria-label="Options">
        <div className="m-5 flex flex-1 flex-col items-center justify-center gap-2 rounded-2xl border border-dashed border-[var(--line)] px-4 py-10 text-center text-sm text-[var(--muted)]">
          <SlidersHorizontal className="size-7 opacity-50" aria-hidden />
          <p>Items without choices go straight into the order.</p>
          <p>Tap an item with choices to pick them here.</p>
        </div>
      </section>
    );
  }

  return <Choices item={item} lang={lang} currency={currency} onAdd={onAdd} onClose={onClose} box={box} />;
}

function Choices({
  item,
  lang,
  currency,
  onAdd,
  onClose,
  box,
}: {
  item: MenuItem;
  lang: Lang;
  currency: "USD" | "KHR";
  onAdd: (line: CartLine) => void;
  onClose: () => void;
  box: string;
}) {
  const { selected, toggle, quantity, setQuantity, note, setNote, line, valid } = useItemChoices(item);

  return (
    <section className={`${box} anim-fade-in min-h-0 overflow-hidden`} aria-label={`Options for ${pick(item.name, lang)}`}>
      <div className="flex items-start gap-2 border-b border-[var(--line)] px-5 pt-4 pb-3">
        <div className="min-w-0 flex-1">
          <h2 className="text-lg leading-snug font-bold">{pick(item.name, lang)}</h2>
          <p className="font-semibold text-[var(--brand)] tabular-nums">{formatMoney(item.price, currency)}</p>
        </div>
        <button type="button" onClick={onClose} aria-label="Close" className="grid size-9 shrink-0 place-items-center rounded-full bg-[var(--chip)] transition hover:bg-[var(--line)] active:scale-90">
          <X className="size-4" aria-hidden />
        </button>
      </div>

      <div className="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto px-5 py-4">
        <OptionGroupFields item={item} lang={lang} currency={currency} selected={selected} onToggle={toggle} compact />
        <label className="flex flex-col gap-1.5">
          <span className="flex items-center gap-1.5 text-sm font-semibold">
            <StickyNote className="size-4 text-[var(--muted)]" aria-hidden /> {t("note", lang)}
          </span>
          <input value={note} onChange={(e) => setNote(cutText(e.target.value, 120))} className={`${inputClass} text-sm`} />
        </label>
      </div>

      <div className="flex items-center gap-2 border-t border-[var(--line)] px-4 py-3">
        <QuantityStepper value={quantity} onChange={setQuantity} />
        <button
          type="button"
          disabled={!valid}
          onClick={() => onAdd(line)}
          className="flex h-12 flex-1 items-center justify-between gap-2 rounded-2xl bg-[var(--brand)] px-4 font-semibold text-white shadow-soft transition hover:bg-[var(--brand-strong)] active:scale-[0.98] disabled:opacity-40 dark:text-[#06140f]"
        >
          <span>Add</span>
          <span className="tabular-nums">{formatMoney(line.unitPrice * quantity, currency)}</span>
        </button>
      </div>
    </section>
  );
}
