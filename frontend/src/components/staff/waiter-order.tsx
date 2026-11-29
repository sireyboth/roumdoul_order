"use client";

import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { ArrowLeftRight, CircleCheck, ClipboardPen, Languages, Minus, Plus, SearchX, Send, ShoppingBag, ShoppingBasket, SlidersHorizontal, StickyNote, Users, Wallet, X } from "lucide-react";
import { SignedOut, staffApi, type CashierTables, type ShiftState } from "@/lib/staff";
import type { CartLine, Category, Lang, MenuItem } from "@/lib/types";
import { newKey } from "@/lib/table-api";
import { formatMoney } from "@/lib/money";
import { pick } from "@/lib/i18n";
import ItemSheet, { MAX_QUANTITY, canQuickAdd, choicesValid, defaultsFor, lineFor } from "../item-sheet";
import QuickPicks, { quickLines, type QuickPick } from "./quick-picks";
import ItemOptionsPanel from "../item-options-panel";
import { Alert, Badge, Chip, EmptyState, SearchInput, inputClass } from "../ui";
import { matches } from "./manage/pane";
import { useMediaQuery } from "@/hooks/use-media-query";
import { BackLink, PAGE, SignedOutScreen } from "./chrome";
import BillSheet from "./bill-sheet";
import ShiftSheet from "./shift-sheet";
import { LogoSpinner } from "../logo-loader";

type StaffMenu = { currency: "USD" | "KHR"; khr_per_usd: number; menu_version: string; categories: Category[]; quick?: QuickPick[] };

/**
 * A waiter types in an order for a table: pick the table, add items, send to the kitchen.
 * Wide screens show three columns side by side so nothing pops up:
 *   1. search, category tabs, Quick order (best sellers with usual choices) and items
 *   2. choices for the tapped item  3. the order preview.
 * Items without choices, Quick order buttons and the + on a tile go in with one tap (usual choices).
 * The counter "Sale" table (walk-in / takeaway) stays selected after Send and offers
 * "Take payment" right here, so the cashier serves the next guest without picking a table. Phones keep the item sheet and a bottom order bar.
 */
export default function WaiterOrder({ branchId }: { branchId: number }) {
  const [tables, setTables] = useState<CashierTables | null>(null);
  const [menu, setMenu] = useState<StaffMenu | null>(null);
  const [tableId, setTableId] = useState<number | null>(null);
  const [lang, setLang] = useState<Lang>("en");
  const [cart, setCart] = useState<CartLine[]>([]);
  const [note, setNote] = useState("");
  const [openItem, setOpenItem] = useState<MenuItem | null>(null);
  const [search, setSearch] = useState("");
  const [categoryId, setCategoryId] = useState<number | null>(null);
  // Three columns from 1024 px; below that the choices open in a sheet.
  const wide = useMediaQuery("(min-width: 1024px)");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [sent, setSent] = useState<string | null>(null);
  const [signedOut, setSignedOut] = useState(false);
  // "Take payment" on the Sale table: the bill sheet, plus the cash drawer if no shift is open.
  // Kept until the sheet is closed: once paid the table is free, but the sheet still shows change and receipt.
  const [paying, setPaying] = useState<{ sessionId: number; tableName: string } | null>(null);
  const [shift, setShift] = useState<ShiftState | null>(null);
  const [shiftOpen, setShiftOpen] = useState(false);
  // Checked when the menu loads; sold-out times are short-lived and the screen reloads after each order.
  const [now, setNow] = useState(() => Date.now());
  // Same key until the order goes through, so a retry never doubles the order.
  const pendingKey = useRef<string | null>(null);

  const load = useCallback(async () => {
    try {
      const [t, m] = await Promise.all([
        staffApi<CashierTables>(`branches/${branchId}/tables`),
        staffApi<StaffMenu>(`branches/${branchId}/order-menu`),
      ]);
      setTables(t);
      setMenu(m);
      setNow(Date.now());
      setError(null);
    } catch (e) {
      if (e instanceof SignedOut) setSignedOut(true);
      else setError(e instanceof Error ? e.message : "Can't load the menu.");
    }
  }, [branchId]);

  const loadShift = useCallback(async () => {
    try {
      setShift(await staffApi<ShiftState>(`branches/${branchId}/shift`));
    } catch {
      /* the bill sheet says "Start a shift" until this works */
    }
  }, [branchId]);

  function openPayment() {
    if (!table?.session) return;
    setPaying({ sessionId: table.session.id, tableName: table.name });
    void loadShift();
  }

  useEffect(() => {
    const first = window.setTimeout(() => void load(), 0);
    return () => window.clearTimeout(first);
  }, [load]);

  // Search looks through every category; a tab narrows it to one.
  const items = useMemo(
    () =>
      (menu?.categories ?? [])
        .filter((c) => categoryId === null || c.id === categoryId)
        .flatMap((c) => c.items.map((item) => ({ item, category: c })))
        .filter(({ item, category }) => matches(search, [item.name.en, item.name.km, category.name.en, category.name.km])),
    [menu, categoryId, search],
  );
  const quick = useMemo(() => (menu ? quickLines(menu.quick ?? [], menu.categories) : []), [menu]);

  if (signedOut) return <SignedOutScreen />;

  const currency = menu?.currency ?? "USD";
  const money = (minor: number) => formatMoney(minor, currency);
  const table = tables?.tables.find((t) => t.id === tableId) ?? null;
  const counter = tables?.tables.find((t) => t.is_counter) ?? null;
  const seated = tables?.tables.filter((t) => !t.is_counter) ?? [];
  // What the Sale table still owes (its orders so far, minus payments).
  const unpaid = table?.is_counter && table.session ? table.session.total - table.session.paid_total : 0;
  const total = cart.reduce((n, l) => n + l.unitPrice * l.quantity, 0);
  const count = cart.reduce((n, l) => n + l.quantity, 0);

  function addLine(line: CartLine) {
    pendingKey.current = null;
    setCart((current) => {
      const existing = current.find((l) => l.key === line.key);
      return existing
        ? current.map((l) => (l.key === line.key ? { ...l, quantity: Math.min(MAX_QUANTITY, l.quantity + line.quantity) } : l))
        : [...current, line];
    });
  }

  /** One tap: plain items go straight in; items with choices open the options column (or sheet). */
  function tap(item: MenuItem) {
    if (canQuickAdd(item)) {
      addLine(lineFor(item, defaultsFor(item.option_groups), 1, ""));
      setOpenItem(null);
    } else {
      setOpenItem(item);
    }
  }

  /** The + on a tile: add with the usual (default) choices, no form. Null when choices must be picked. */
  function defaultLine(item: MenuItem): CartLine | null {
    const selected = defaultsFor(item.option_groups);
    return choicesValid(item, selected) ? lineFor(item, selected, 1, "") : null;
  }

  function isSoldOut(item: MenuItem) {
    return item.sold_out_until !== null && new Date(item.sold_out_until).getTime() > now;
  }

  function changeQuantity(key: string, delta: number) {
    pendingKey.current = null;
    setCart((current) => current.map((l) => (l.key === key ? { ...l, quantity: Math.min(MAX_QUANTITY, l.quantity + delta) } : l)).filter((l) => l.quantity > 0));
  }

  async function send() {
    if (!tableId || cart.length === 0) return;
    setBusy(true);
    setError(null);
    pendingKey.current ??= newKey();
    try {
      const order = await staffApi<{ number: number }>(`branches/${branchId}/tables/${tableId}/orders`, {
        method: "POST",
        body: {
          idempotency_key: pendingKey.current,
          note: note.trim() || undefined,
          items: cart.map((l) => ({ menu_item_id: l.itemId, quantity: l.quantity, option_ids: l.optionIds, parts: l.parts, note: l.note || undefined })),
        },
      });
      pendingKey.current = null;
      setCart([]);
      setNote("");
      setSearch("");
      setOpenItem(null);
      if (table?.is_counter) {
        // Counter sale: stay on Sale; "Take payment" is right there in the order panel.
        setSent(`Order #${order.number} sent · ${table.name}`);
        void load();
      } else {
        setSent(`Order #${order.number} sent for ${table?.name ?? "the table"}`);
        setTableId(null);
        void load();
      }
    } catch (e) {
      setError(e instanceof Error ? e.message : "Could not send the order.");
    } finally {
      setBusy(false);
    }
  }

  return (
    <main className="flex min-h-dvh flex-col pb-44 lg:pb-12">
      <header className="sticky top-0 z-20 border-b border-[var(--line)] bg-[var(--surface)]/85 backdrop-blur-md">
        <div className={`${PAGE} flex items-center gap-3 py-3`}>
          <BackLink />
          <span className="grid size-10 place-items-center rounded-2xl bg-[var(--accent-soft)] text-[var(--warn)]">
            <ClipboardPen className="size-5" aria-hidden />
          </span>
          <h1 className="text-xl font-bold tracking-tight">New order</h1>
          {table && (
            <Badge tone="solid" className="anim-pop text-sm">
              {table.name}
            </Badge>
          )}
          <button
            type="button"
            onClick={() => setLang(lang === "km" ? "en" : "km")}
            className="ml-auto flex h-10 items-center gap-1.5 rounded-2xl border border-[var(--line)] bg-[var(--surface)] px-3 text-sm font-semibold transition hover:bg-[var(--surface-2)] active:scale-95"
          >
            <Languages className="size-4" aria-hidden />
            {lang === "km" ? "EN" : "ខ្មែរ"}
          </button>
        </div>
      </header>

      <div className={`${PAGE} mt-6 flex flex-col gap-4`}>
        {sent && (
          <p role="status" className="anim-scale-in flex items-center gap-3 rounded-2xl bg-[var(--brand-soft)] px-4 py-3 font-semibold text-[var(--brand-strong)]">
            <CircleCheck className="size-5 shrink-0" aria-hidden />
            <span className="flex-1">{sent}</span>
            <button type="button" onClick={() => setSent(null)} aria-label="Dismiss" className="grid size-8 place-items-center rounded-full transition hover:bg-[var(--brand)]/10">
              <X className="size-4" aria-hidden />
            </button>
          </p>
        )}
        {error && <Alert>{error}</Alert>}

        {!tables || !menu ? (
          <div className="grid grid-cols-3 gap-3 sm:grid-cols-4 md:grid-cols-6 xl:grid-cols-8">
            {Array.from({ length: 12 }, (_, i) => (
              <div key={i} className="skeleton h-24 rounded-2xl" />
            ))}
          </div>
        ) : !table ? (
          <section className="flex flex-col gap-4">
            {/* Counter sale first: walk-in and takeaway guests, no table needed. */}
            {counter && (
              <button
                type="button"
                onClick={() => {
                  setTableId(counter.id);
                  setSent(null);
                }}
                className="anim-fade-up flex items-center gap-4 rounded-3xl border-2 border-[var(--warn)] bg-[var(--accent-soft)] px-5 py-4 text-left shadow-soft transition hover:-translate-y-0.5 hover:shadow-card active:scale-[0.99]"
              >
                <span className="grid size-12 shrink-0 place-items-center rounded-2xl bg-[var(--surface)] text-[var(--warn)]">
                  <ShoppingBag className="size-6" aria-hidden />
                </span>
                <span className="min-w-0 flex-1">
                  <span className="block text-xl font-bold">{counter.name}</span>
                  <span className="block text-sm text-[var(--muted)]">Walk-in and takeaway: order and take payment at the counter.</span>
                </span>
                {counter.session && (
                  <Badge tone="danger" className="shrink-0 tabular-nums">
                    Unpaid {money(counter.session.total - counter.session.paid_total)}
                  </Badge>
                )}
              </button>
            )}
            <div>
              <h2 className="text-2xl font-bold tracking-tight">Which table?</h2>
              <p className="text-[var(--muted)]">Tables with people already seated are green.</p>
            </div>
            <ul className="grid grid-cols-3 gap-3 sm:grid-cols-4 md:grid-cols-6 xl:grid-cols-8">
              {seated.map((t, i) => (
                <li key={t.id} className="anim-fade-up" style={{ "--i": Math.min(i, 16) } as React.CSSProperties}>
                  <button
                    type="button"
                    onClick={() => {
                      setTableId(t.id);
                      setSent(null);
                    }}
                    className={`flex w-full flex-col items-center gap-1 rounded-2xl border-2 px-2 py-5 text-center shadow-soft transition hover:-translate-y-0.5 hover:shadow-card active:scale-[0.97] ${
                      t.session ? "border-[var(--brand)] bg-[var(--brand-soft)]" : "border-transparent bg-[var(--surface)]"
                    }`}
                  >
                    <span className="block text-2xl font-bold">{t.name}</span>
                    <span className="flex items-center gap-1 text-xs text-[var(--muted)]">
                      {t.session && <Users className="size-3.5" aria-hidden />}
                      {t.session ? `${t.session.orders_count} order${t.session.orders_count === 1 ? "" : "s"}` : t.area ?? "Free"}
                    </span>
                  </button>
                </li>
              ))}
            </ul>
          </section>
        ) : (
          <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_300px_320px] xl:grid-cols-[minmax(0,1fr)_340px_360px] 2xl:grid-cols-[minmax(0,1fr)_380px_400px]">
            {/* 1. Search, category tabs, items */}
            <div className="flex min-w-0 flex-col gap-3">
              <div className="sticky top-[65px] z-10 -mx-1 flex flex-col gap-2.5 bg-[var(--bg)]/90 px-1 pt-1 pb-2 backdrop-blur-md">
                <div className="flex items-center gap-2">
                  <button
                    type="button"
                    onClick={() => {
                      setTableId(null);
                      setOpenItem(null);
                    }}
                    aria-label="Change table"
                    className="flex h-12 shrink-0 items-center gap-1.5 rounded-2xl bg-[var(--chip)] px-3.5 text-sm font-semibold transition hover:bg-[var(--line)]"
                  >
                    <ArrowLeftRight className="size-4" aria-hidden />
                    <span className="hidden sm:inline">Change table</span>
                  </button>
                  {/* Enter picks the first match, so "lat" + Enter adds a latte. */}
                  <form
                    className="flex-1"
                    onSubmit={(e) => {
                      e.preventDefault();
                      const first = items.find(({ item }) => !isSoldOut(item));
                      if (search.trim() && first) {
                        tap(first.item);
                        setSearch("");
                      }
                    }}
                  >
                    <SearchInput value={search} onChange={setSearch} placeholder="Search the menu" />
                  </form>
                </div>
                <div className="flex gap-1.5 overflow-x-auto [scrollbar-width:none]" role="tablist" aria-label="Categories">
                  <Chip active={categoryId === null} onClick={() => setCategoryId(null)}>
                    All
                  </Chip>
                  {menu.categories.map((c) => (
                    <Chip key={c.id} active={categoryId === c.id} onClick={() => setCategoryId(c.id)}>
                      {pick(c.name, lang)}
                    </Chip>
                  ))}
                </div>
                {/* Pinned with search and tabs, and shown while searching or on a category too (only two rows):
                    best sellers stay one tap away however far the menu scrolls. Same as Manage order. */}
                <QuickPicks compact narrow="scroll" picks={quick} cart={cart} lang={lang} currency={currency} isSoldOut={isSoldOut} onAdd={addLine} />
              </div>

              {quick.length > 0 && <h2 className="mt-1 text-sm font-bold">{search.trim() ? "Search results" : categoryId === null ? "All items" : pick(menu.categories.find((c) => c.id === categoryId)?.name ?? { km: "", en: "Items" }, lang)}</h2>}

              {items.length === 0 ? (
                <EmptyState icon={SearchX} title="No item found" text="Try another word or tap All." />
              ) : (
                <ul className="grid grid-cols-2 gap-2.5 sm:grid-cols-3 lg:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
                  {items.map(({ item }) => {
                    const soldOut = isSoldOut(item);
                    const inCart = cart.filter((l) => l.itemId === item.id).reduce((n, l) => n + l.quantity, 0);
                    const picked = openItem?.id === item.id;
                    const quick1 = soldOut ? null : defaultLine(item);
                    return (
                      <li key={item.id} className="relative">
                        <button
                          type="button"
                          disabled={soldOut}
                          onClick={() => tap(item)}
                          aria-pressed={picked}
                          className={`relative flex h-full min-h-22 w-full flex-col items-start justify-between gap-2 rounded-2xl border-2 bg-[var(--surface)] p-3 text-left shadow-soft transition hover:shadow-card active:scale-[0.97] disabled:opacity-45 disabled:shadow-none ${
                            picked ? "border-[var(--warn)] ring-4 ring-[var(--accent-soft)]" : inCart > 0 ? "border-[var(--brand)]" : "border-transparent"
                          }`}
                        >
                          <span className="line-clamp-2 pr-6 leading-snug font-semibold">{pick(item.name, lang)}</span>
                          <span className={`flex items-center gap-1 text-sm font-semibold tabular-nums ${soldOut ? "text-[var(--danger)]" : "text-[var(--brand)]"}`}>
                            {soldOut ? "Sold out" : money(item.price)}
                            {!soldOut && !canQuickAdd(item) && <SlidersHorizontal className="size-3.5 text-[var(--muted)]" aria-label="Has choices" />}
                          </span>
                        </button>
                        {/* Corner: count in the order, or + to add with the usual choices in one tap. */}
                        {!soldOut && (quick1 ? (
                          <button
                            type="button"
                            onClick={() => {
                              addLine(quick1);
                              if (openItem?.id === item.id) setOpenItem(null);
                            }}
                            aria-label={`Add ${pick(item.name, lang)} with usual choices`}
                            className={`absolute top-1.5 right-1.5 grid size-9 place-items-center rounded-full transition active:scale-90 ${
                              inCart > 0 ? "" : "hover:bg-[var(--chip)]"
                            }`}
                          >
                            {inCart > 0 ? (
                              <span key={inCart} className="anim-pop grid size-6 place-items-center rounded-full bg-[var(--brand)] text-xs font-bold text-white dark:text-[#06140f]">
                                {inCart}
                              </span>
                            ) : (
                              <span className="grid size-6 place-items-center rounded-full bg-[var(--chip)] text-[var(--muted)]">
                                <Plus className="size-3.5" aria-hidden />
                              </span>
                            )}
                          </button>
                        ) : (
                          inCart > 0 && (
                            <span key={inCart} className="anim-pop pointer-events-none absolute top-2.5 right-2.5 grid size-6 place-items-center rounded-full bg-[var(--brand)] text-xs font-bold text-white dark:text-[#06140f]">
                              {inCart}
                            </span>
                          )
                        ))}
                      </li>
                    );
                  })}
                </ul>
              )}
            </div>

            {/* 2. Choices for the tapped item (wide screens only; phones use the sheet below) */}
            {wide && (
              <ItemOptionsPanel
                key={openItem?.id ?? "none"}
                item={openItem}
                lang={lang}
                currency={currency}
                onClose={() => setOpenItem(null)}
                onAdd={(line) => {
                  addLine(line);
                  setOpenItem(null);
                }}
                className="sticky top-24 h-[calc(100dvh-7.5rem)]"
              />
            )}

            {/* 3. Preview. */}
            <aside
              className={`${cart.length === 0 && !(table.is_counter && table.session) ? "hidden lg:flex" : "anim-sheet-up flex lg:animate-none"} fixed inset-x-0 bottom-0 z-20 flex-col gap-3 rounded-t-3xl border-t border-[var(--line)] bg-[var(--surface)] px-4 pt-4 pb-[calc(env(safe-area-inset-bottom,0px)+14px)] shadow-float lg:sticky lg:inset-auto lg:top-24 lg:h-[calc(100dvh-7.5rem)] lg:rounded-3xl lg:border lg:p-5 lg:shadow-card`}
            >
              <div className="flex items-center gap-2">
                <ShoppingBasket className="size-5 text-[var(--brand)]" aria-hidden />
                <h2 className="font-bold">Order for {table.name}</h2>
                {count > 0 && <Badge tone="brand" className="ml-auto tabular-nums">{count} item{count === 1 ? "" : "s"}</Badge>}
              </div>

              {/* Sale table: what was sent but not paid yet, and the way to take payment. */}
              {table.is_counter && table.session && (
                <div className="anim-fade-in flex flex-col gap-2 rounded-2xl border-2 border-[var(--warn)] bg-[var(--accent-soft)] p-3">
                  <div className="flex items-center justify-between gap-2">
                    <span className="text-sm font-semibold">Sent, not paid yet</span>
                    <span className="text-lg font-bold tabular-nums">{money(unpaid)}</span>
                  </div>
                  {cart.length > 0 && <p className="text-xs text-[var(--warn)]">Items you send now join this bill. Take payment first for a new guest.</p>}
                  <button
                    type="button"
                    onClick={openPayment}
                    className="flex h-12 items-center justify-center gap-2 rounded-xl bg-[var(--warn)] font-semibold text-white shadow-soft transition hover:opacity-90 active:scale-[0.98] dark:text-[#06140f]"
                  >
                    <Wallet className="size-[18px]" aria-hidden />
                    Take payment
                  </button>
                </div>
              )}

              {cart.length === 0 ? (
                <div className="flex flex-col items-center justify-center gap-2 rounded-2xl border border-dashed border-[var(--line)] px-4 py-10 text-center text-sm text-[var(--muted)] lg:flex-1">
                  <ShoppingBasket className="size-7 opacity-50" aria-hidden />
                  Tap items to add them.
                </div>
              ) : (
                <ul className="flex max-h-40 flex-col gap-2 overflow-y-auto text-sm lg:max-h-none lg:min-h-0 lg:flex-1">
                  {cart.map((line) => (
                    <li key={line.key} className="anim-fade-in flex items-center gap-2">
                      <span className="flex shrink-0 items-center gap-1 rounded-full bg-[var(--chip)] p-0.5">
                        <button type="button" aria-label="Less" onClick={() => changeQuantity(line.key, -1)} className="grid size-7 place-items-center rounded-full bg-[var(--surface)] shadow-soft transition active:scale-90">
                          <Minus className="size-3.5" aria-hidden />
                        </button>
                        <span className="w-5 text-center font-semibold tabular-nums">{line.quantity}</span>
                        <button type="button" aria-label="More" onClick={() => changeQuantity(line.key, 1)} className="grid size-7 place-items-center rounded-full bg-[var(--surface)] shadow-soft transition active:scale-90">
                          <Plus className="size-3.5" aria-hidden />
                        </button>
                      </span>
                      <span className="min-w-0 flex-1">
                        <span className="block truncate font-medium">{pick(line.name, lang)}</span>
                        {(line.optionNames.length > 0 || line.note) && (
                          <span className="block truncate text-xs text-[var(--muted)]">{[...line.optionNames.map((o) => pick(o, lang)), line.note].filter(Boolean).join(", ")}</span>
                        )}
                      </span>
                      <span className="font-semibold tabular-nums">{money(line.unitPrice * line.quantity)}</span>
                    </li>
                  ))}
                </ul>
              )}

              <label className="relative">
                <StickyNote className="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-[var(--muted)]" aria-hidden />
                <input
                  placeholder="Note for the kitchen (optional)"
                  value={note}
                  maxLength={255}
                  onChange={(e) => setNote(e.target.value)}
                  className={`${inputClass} pl-10 text-sm`}
                />
              </label>
              <button
                type="button"
                disabled={busy || cart.length === 0}
                onClick={send}
                className="flex h-14 items-center justify-between gap-3 rounded-2xl bg-[var(--brand)] px-5 font-semibold text-white shadow-soft transition hover:bg-[var(--brand-strong)] active:scale-[0.98] disabled:opacity-45 dark:text-[#06140f]"
              >
                <span className="flex items-center gap-2">
                  {busy ? <LogoSpinner /> : <Send className="size-[18px]" aria-hidden />}
                  {busy ? "Sending..." : `Send to kitchen · ${table.name}`}
                </span>
                <span className="text-lg tabular-nums">{money(total)}</span>
              </button>
            </aside>
          </div>
        )}
      </div>

      {paying && (
        <BillSheet
          key={paying.sessionId}
          sessionId={paying.sessionId}
          tableName={paying.tableName}
          counter
          shiftOpen={Boolean(shift?.shift)}
          printing={tables?.printing !== false}
          onStartShift={() => setShiftOpen(true)}
          onChanged={async () => {
            await load();
            await loadShift();
          }}
          onClose={() => {
            setPaying(null);
            setSent(null);
            void load();
          }}
        />
      )}

      {shiftOpen && shift && (
        <ShiftSheet branchId={branchId} state={shift} currency={currency} onChanged={loadShift} onClose={() => setShiftOpen(false)} />
      )}

      {openItem && !wide && (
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
    </main>
  );
}
