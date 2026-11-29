"use client";

import { useMemo, useRef, useState } from "react";
import { ClipboardPen, Minus, Plus, SearchX, Send, ShoppingBasket, SlidersHorizontal, StickyNote } from "lucide-react";
import type { CartLine, Category, Lang, MenuItem } from "@/lib/types";
import { staffApi } from "@/lib/staff";
import { newKey } from "@/lib/table-api";
import { formatMoney } from "@/lib/money";
import { pick } from "@/lib/i18n";
import ItemSheet, { MAX_QUANTITY, canQuickAdd, defaultsFor, lineFor } from "../../item-sheet";
import { Alert, Badge } from "../../ui";
import { Pane, PaneEmpty, fit, matches, usePaged, useSize } from "./pane";
import { LogoSpinner } from "../../logo-loader";
import QuickPicks, { type QuickLine } from "../quick-picks";

/** Menu tiles: fixed height so the pane can work out how many fit. */
const TILE = { minW: 150, h: 88 };

/**
 * Left column: type in an order for the chosen table. Items without choices and the Quick order
 * buttons (best sellers with usual choices) are added in one tap.
 */
export default function NewOrderPane({
  branchId,
  table,
  categories,
  quick = [],
  currency,
  lang,
  cart,
  setCart,
  onSent,
  className,
}: {
  branchId: number;
  table: { id: number; name: string };
  categories: Category[];
  /** Quick order buttons, already matched to the menu (see quickLines). */
  quick?: QuickLine[];
  currency: "USD" | "KHR";
  lang: Lang;
  cart: CartLine[];
  setCart: (update: (current: CartLine[]) => CartLine[]) => void;
  onSent: (message: string) => void;
  className?: string;
}) {
  const [search, setSearch] = useState("");
  const [categoryId, setCategoryId] = useState<number | null>(null);
  const [openItem, setOpenItem] = useState<MenuItem | null>(null);
  const [note, setNote] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  // Checked when the menu loads; the menu reloads after each order.
  const [now] = useState(() => Date.now());
  // Same key until the order goes through, so a retry never doubles the order.
  const pendingKey = useRef<string | null>(null);

  const items = useMemo(
    () =>
      categories
        .filter((c) => categoryId === null || c.id === categoryId)
        .flatMap((c) => c.items.map((item) => ({ item, category: c })))
        .filter(({ item, category }) => matches(search, [item.name.en, item.name.km, category.name.en, category.name.km])),
    [categories, categoryId, search],
  );
  const [bodyRef, size] = useSize<HTMLDivElement>();
  const grid = fit(size, TILE);
  const paged = usePaged(items, grid.perPage);

  const money = (minor: number) => formatMoney(minor, currency);
  const total = cart.reduce((n, l) => n + l.unitPrice * l.quantity, 0);
  const count = cart.reduce((n, l) => n + l.quantity, 0);
  const isSoldOut = (item: MenuItem) => item.sold_out_until !== null && new Date(item.sold_out_until).getTime() > now;

  function addLine(line: CartLine) {
    pendingKey.current = null;
    setError(null);
    setCart((current) =>
      current.some((l) => l.key === line.key)
        ? current.map((l) => (l.key === line.key ? { ...l, quantity: Math.min(MAX_QUANTITY, l.quantity + line.quantity) } : l))
        : [...current, line],
    );
  }

  function changeQuantity(key: string, delta: number) {
    pendingKey.current = null;
    setCart((current) => current.map((l) => (l.key === key ? { ...l, quantity: Math.min(MAX_QUANTITY, l.quantity + delta) } : l)).filter((l) => l.quantity > 0));
  }

  function tap(item: MenuItem) {
    if (canQuickAdd(item)) addLine(lineFor(item, defaultsFor(item.option_groups), 1, ""));
    else setOpenItem(item);
  }

  async function send() {
    if (cart.length === 0) return;
    setBusy(true);
    setError(null);
    pendingKey.current ??= newKey();
    try {
      const order = await staffApi<{ number: number }>(`branches/${branchId}/tables/${table.id}/orders`, {
        method: "POST",
        body: {
          idempotency_key: pendingKey.current,
          note: note.trim() || undefined,
          items: cart.map((l) => ({ menu_item_id: l.itemId, quantity: l.quantity, option_ids: l.optionIds, parts: l.parts, note: l.note || undefined })),
        },
      });
      pendingKey.current = null;
      setCart(() => []);
      setNote("");
      onSent(`Order #${order.number} sent for ${table.name}`);
    } catch (e) {
      setError(e instanceof Error ? e.message : "Could not send the order.");
    } finally {
      setBusy(false);
    }
  }

  const chip = (active: boolean) =>
    `shrink-0 rounded-full px-3 py-1.5 text-sm font-semibold transition ${active ? "bg-[var(--fg)] text-[var(--surface)]" : "bg-[var(--chip)] text-[var(--muted)] hover:text-[var(--fg)]"}`;

  return (
    <Pane
      className={className}
      icon={ClipboardPen}
      tone="accent"
      title="New order"
      count={count > 0 ? <Badge tone="solid" className="tabular-nums">{count}</Badge> : undefined}
      search={search}
      onSearch={setSearch}
      placeholder="Search the menu"
      pager={paged}
      aside={
        <div className="flex h-full min-h-0 flex-col gap-2 rounded-2xl bg-[var(--surface-2)] p-2.5 ring-1 ring-[var(--line)]">
          <p className="flex shrink-0 items-center gap-1.5 text-sm font-bold">
            <ShoppingBasket className="size-4 text-[var(--brand)]" aria-hidden />
            Order for {table.name}
          </p>
          {cart.length === 0 ? (
            <p className="flex min-h-0 flex-1 items-center justify-center rounded-xl border border-dashed border-[var(--line)] p-3 text-center text-xs text-[var(--muted)]">
              Tap an item to add it. Items with choices open a small form.
            </p>
          ) : (
            <ul className="flex min-h-0 flex-1 flex-col gap-1.5 overflow-y-auto text-sm">
              {cart.map((line) => (
                <li key={line.key} className="anim-fade-in flex items-center gap-2">
                  <span className="flex shrink-0 items-center gap-0.5 rounded-full bg-[var(--chip)] p-0.5">
                    <button type="button" aria-label="Less" onClick={() => changeQuantity(line.key, -1)} className="grid size-6 place-items-center rounded-full bg-[var(--surface)] shadow-soft transition active:scale-90">
                      <Minus className="size-3" aria-hidden />
                    </button>
                    <span className="w-5 text-center text-xs font-semibold tabular-nums">{line.quantity}</span>
                    <button type="button" aria-label="More" onClick={() => changeQuantity(line.key, 1)} className="grid size-6 place-items-center rounded-full bg-[var(--surface)] shadow-soft transition active:scale-90">
                      <Plus className="size-3" aria-hidden />
                    </button>
                  </span>
                  <span className="min-w-0 flex-1">
                    <span className="block truncate font-medium">{pick(line.name, lang)}</span>
                    {(line.optionNames.length > 0 || line.note) && (
                      <span className="block truncate text-xs text-[var(--muted)]">
                        {[...line.optionNames.map((o) => pick(o, lang)), line.note].filter(Boolean).join(", ")}
                      </span>
                    )}
                  </span>
                  <span className="text-xs font-semibold tabular-nums">{money(line.unitPrice * line.quantity)}</span>
                </li>
              ))}
            </ul>
          )}
          {error && <Alert>{error}</Alert>}
          <label className="relative shrink-0">
            <span className="sr-only">Note for the kitchen</span>
            <StickyNote className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-[var(--muted)]" aria-hidden />
            <input
              placeholder="Note (optional)"
              value={note}
              maxLength={255}
              onChange={(e) => setNote(e.target.value)}
              className="h-10 w-full rounded-xl border border-[var(--line)] bg-[var(--surface)] pr-3 pl-9 text-sm outline-none focus:border-[var(--brand)] focus:ring-4 focus:ring-[var(--ring)]"
            />
          </label>
          <button
            type="button"
            disabled={busy || cart.length === 0}
            onClick={send}
            className="flex h-12 shrink-0 items-center justify-between gap-2 rounded-xl bg-[var(--brand)] px-4 font-semibold text-white shadow-soft transition hover:bg-[var(--brand-strong)] active:scale-[0.98] disabled:opacity-45 dark:text-[#06140f]"
          >
            <span className="flex items-center gap-2">
              {busy ? <LogoSpinner /> : <Send className="size-[18px]" aria-hidden />}
              {busy ? "Sending..." : "Send"}
            </span>
            <span className="tabular-nums">{money(total)}</span>
          </button>
        </div>
      }
      bodyRef={bodyRef}
      toolbar={
        <div className="flex flex-col gap-2.5">
          <div className="-mx-1 flex gap-1.5 overflow-x-auto px-1 [scrollbar-width:none]">
            <button type="button" onClick={() => { setCategoryId(null); paged.setPage(0); }} className={chip(categoryId === null)}>
              All
            </button>
            {categories.map((c) => (
              <button key={c.id} type="button" onClick={() => { setCategoryId(c.id); paged.setPage(0); }} className={chip(categoryId === c.id)}>
                {pick(c.name, lang)}
              </button>
            ))}
          </div>
          {/* Always shown, also while searching or on a category: best sellers stay one tap away. */}
          <QuickPicks compact picks={quick} cart={cart} lang={lang} currency={currency} isSoldOut={isSoldOut} onAdd={addLine} />
        </div>
      }
    >
      {paged.rows.length === 0 ? (
        <PaneEmpty icon={SearchX} text="No item matches your search." />
      ) : (
        <ul className="grid gap-2" style={{ gridTemplateColumns: `repeat(${grid.cols}, minmax(0, 1fr))` }}>
          {paged.rows.map(({ item }) => {
            const soldOut = isSoldOut(item);
            const inCart = cart.filter((l) => l.itemId === item.id).reduce((n, l) => n + l.quantity, 0);
            return (
              <li key={item.id}>
                <button
                  type="button"
                  disabled={soldOut}
                  onClick={() => tap(item)}
                  style={{ height: TILE.h }}
                  className={`relative flex w-full flex-col items-start justify-between gap-1 rounded-2xl border bg-[var(--surface-2)] p-3 text-left transition hover:shadow-soft active:scale-[0.97] disabled:opacity-45 ${
                    inCart > 0 ? "border-[var(--brand)]" : "border-[var(--line)]"
                  }`}
                >
                  <span className="line-clamp-2 pr-6 text-sm leading-snug font-semibold">{pick(item.name, lang)}</span>
                  <span className={`flex items-center gap-1 text-sm font-semibold tabular-nums ${soldOut ? "text-[var(--danger)]" : "text-[var(--brand)]"}`}>
                    {soldOut ? "Sold out" : money(item.price)}
                    {!soldOut && !canQuickAdd(item) && <SlidersHorizontal className="size-3.5 text-[var(--muted)]" aria-label="Has choices" />}
                  </span>
                  {inCart > 0 ? (
                    <span key={inCart} className="anim-pop absolute top-2 right-2 grid size-6 place-items-center rounded-full bg-[var(--brand)] text-xs font-bold text-white dark:text-[#06140f]">
                      {inCart}
                    </span>
                  ) : (
                    !soldOut && (
                      <span className="absolute top-2 right-2 grid size-6 place-items-center rounded-full bg-[var(--chip)] text-[var(--muted)]">
                        <Plus className="size-3.5" aria-hidden />
                      </span>
                    )
                  )}
                </button>
              </li>
            );
          })}
        </ul>
      )}

      {openItem && (
        <ItemSheet
          item={openItem}
          lang={lang}
          currency={currency}
          onClose={() => setOpenItem(null)}
          onAdd={(line) => {
            addLine(line);
            setOpenItem(null);
          }}
        />
      )}
    </Pane>
  );
}
