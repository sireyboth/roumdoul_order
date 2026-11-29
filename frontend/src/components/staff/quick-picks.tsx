"use client";

import { Zap } from "lucide-react";
import type { CartLine, Category, Lang, MenuItem } from "@/lib/types";
import { formatMoney } from "@/lib/money";
import { pick } from "@/lib/i18n";
import { choicesValid, defaultsFor, lineFor } from "../item-sheet";
import { useSize } from "./manage/pane";

/** Which time window a quick pick won (see backend QuickPicks::TIERS); "menu" = filler. */
export type QuickTier = "90d" | "30d" | "14d" | "7d" | "today" | "menu";

/** One best seller from the server: an item with the choices guests usually pick. */
export type QuickPick = { menu_item_id: number; option_ids: number[]; sold: number; tier: Exclude<QuickTier, "menu"> };

export type QuickLine = { item: MenuItem; line: CartLine; tier: QuickTier };

/** Two rows of up to five. */
const PER_ROW = 5;
const MAX = PER_ROW * 2;
/** Narrowest a button may get before a column is dropped (px). */
const MIN_W = { normal: 140, compact: 120 };
const GAP = 8;

/** Small tag on each button so staff see why it is there. */
const TIER_LABEL: Record<QuickTier, string | null> = {
  "90d": "3 months",
  "30d": "30 days",
  "14d": "14 days",
  "7d": "7 days",
  today: "Today",
  menu: null,
};

/**
 * Turns the server's best sellers into ready cart lines for the current menu, keeping the server's
 * order (row 1: 3 months + 30 days, row 2: 14 days, 7 days, yesterday + today). Picks whose item
 * or choices no longer exist (or are no longer enough) are dropped. Empty slots (a new café) are
 * filled with menu items that can go in with their default choices.
 */
export function quickLines(quick: QuickPick[], categories: Category[]): QuickLine[] {
  const byId = new Map(categories.flatMap((c) => c.items).map((item) => [item.id, item]));
  const out: QuickLine[] = [];
  const seen = new Set<string>();

  const push = (item: MenuItem, selected: Record<number, number[]>, tier: QuickTier) => {
    if (!choicesValid(item, selected)) return;
    const line = lineFor(item, selected, 1, "");
    if (seen.has(line.key) || out.length >= MAX) return;
    seen.add(line.key);
    out.push({ item, line, tier });
  };

  for (const q of quick) {
    const item = byId.get(q.menu_item_id);
    if (!item) continue;
    const selected: Record<number, number[]> = {};
    let allFound = true;
    for (const id of q.option_ids) {
      const group = item.option_groups.find((g) => g.options.some((o) => o.id === id));
      if (!group) allFound = false;
      else selected[group.id] = [...(selected[group.id] ?? []), id];
    }
    // Too many picks in a group means the menu changed (e.g. now "pick 1"): skip it.
    if (allFound && item.option_groups.every((g) => (selected[g.id] ?? []).length <= g.max)) push(item, selected, q.tier);
  }

  for (const item of byId.values()) {
    if (out.length >= MAX) break;
    push(item, defaultsFor(item.option_groups), "menu");
  }
  return out;
}

/**
 * "Quick order" on the staff New order screen: two rows of five best sellers with their usual
 * choices. One tap puts the line straight into the order, no form.
 */
export default function QuickPicks({
  picks,
  cart,
  lang,
  currency,
  isSoldOut,
  onAdd,
  compact = false,
  narrow = "fit",
}: {
  picks: QuickLine[];
  cart: CartLine[];
  lang: Lang;
  currency: "USD" | "KHR";
  isSoldOut: (item: MenuItem) => boolean;
  onAdd: (line: CartLine) => void;
  /** Smaller buttons and no subtitle (pinned bar on New order, Manage order). */
  compact?: boolean;
  /**
   * Room for fewer than 3 buttons across: "fit" shows two rows of what fits (Manage order, paged);
   * "scroll" shows one row of all of them that scrolls sideways (phones, pinned bar stays short).
   */
  narrow?: "fit" | "scroll";
}) {
  // As many whole buttons per row as the box fits (max 5), always two rows: nothing is cut off.
  // A narrower box shows fewer buttons, keeping the most important ones (the list is in order).
  const [boxRef, size] = useSize<HTMLElement>();
  const minW = compact ? MIN_W.compact : MIN_W.normal;
  const cols = Math.min(PER_ROW, Math.max(1, Math.floor((size.w + GAP) / (minW + GAP))));
  const scroll = narrow === "scroll" && cols < 3;

  if (picks.length === 0) return null;
  const rows = scroll ? [picks] : [picks.slice(0, cols), picks.slice(cols, cols * 2)].filter((row) => row.length > 0);

  return (
    <section ref={boxRef} aria-label="Quick order" className="flex min-w-0 flex-col gap-2">
      <h2 className="flex items-center gap-1.5 text-sm font-bold">
        <Zap className="size-4 fill-current text-[var(--warn)]" aria-hidden />
        Quick order
        {!compact && <span className="font-normal text-[var(--muted)]">· one tap, usual choices</span>}
      </h2>
      {rows.map((row, r) => (
        <ul
          key={r}
          className={scroll ? "-mx-1 flex gap-2 overflow-x-auto px-1 pb-0.5 [scrollbar-width:none]" : "grid gap-2"}
          style={scroll ? undefined : { gridTemplateColumns: `repeat(${cols}, minmax(0, 1fr))` }}
        >
          {row.map(({ item, line, tier }) => {
            const soldOut = isSoldOut(item);
            const inCart = cart.find((l) => l.key === line.key)?.quantity ?? 0;
            const choices = line.optionNames.map((o) => pick(o, lang)).join(", ");
            const label = TIER_LABEL[tier];
            return (
              <li key={line.key} className={scroll ? "w-40 shrink-0" : "min-w-0"}>
                <button
                  type="button"
                  disabled={soldOut}
                  onClick={() => onAdd(line)}
                  title={choices ? `${pick(item.name, lang)} · ${choices}` : pick(item.name, lang)}
                  className={`flex ${compact ? "h-[76px]" : "h-[92px]"} w-full flex-col justify-between rounded-2xl border-2 bg-[var(--accent-soft)] px-2.5 py-2 text-left transition hover:shadow-soft active:scale-[0.96] disabled:opacity-45 ${
                    inCart > 0 ? "border-[var(--warn)]" : "border-transparent"
                  }`}
                >
                  <span className="block min-w-0">
                    <span className={`${compact ? "block truncate" : "line-clamp-2"} text-[13px] leading-tight font-semibold`}>{pick(item.name, lang)}</span>
                    {choices && <span className="mt-0.5 block truncate text-[11px] leading-tight text-[var(--muted)]">{choices}</span>}
                  </span>
                  <span className="flex items-center justify-between gap-1">
                    <span className={`text-xs font-semibold tabular-nums ${soldOut ? "text-[var(--danger)]" : "text-[var(--warn)]"}`}>
                      {soldOut ? "Sold out" : formatMoney(line.unitPrice, currency)}
                    </span>
                    {/* Count in the order once added; before that, why it is here. */}
                    {inCart > 0 ? (
                      <span key={inCart} className="anim-pop grid size-5 place-items-center rounded-full bg-[var(--warn)] text-[11px] font-bold text-white dark:text-[#06140f]">
                        {inCart}
                      </span>
                    ) : (
                      label && <span className="truncate rounded-full bg-[var(--surface)]/70 px-1.5 text-[10px] font-semibold text-[var(--muted)]">{label}</span>
                    )}
                  </span>
                </button>
              </li>
            );
          })}
        </ul>
      ))}
    </section>
  );
}
