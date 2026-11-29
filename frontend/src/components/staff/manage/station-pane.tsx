"use client";

import { useEffect, useMemo, useRef, useState } from "react";
import { Ban, Check, ChefHat, Clock, CupSoda, Play, SearchX, StickyNote, Timer, Undo2, X } from "lucide-react";
import { since, staffApi, type BoardOrder, CANCEL_REASONS } from "@/lib/staff";
import type { Lang } from "@/lib/types";
import { pick } from "@/lib/i18n";
import { Alert, Badge } from "../../ui";
import { Pane, PaneEmpty, fit, matches, usePackedPages, useSize } from "./pane";
import { LogoSpinner } from "../../logo-loader";

/**
 * Compact tickets: one header row (table, status, time, buttons) and one line per item, so a card is
 * only as tall as its order. Long orders stop at `maxLines` and show "+N more". Sizes in px match the classes below.
 */
const CARD = { minW: 270, pad: 20, head: 36, gap: 6, line: 20, maxLines: 6 };

/** Which items a ticket shows and how many lines it needs, given the lines that fit. */
function layout(order: BoardOrder, maxLines: number) {
  const noteLines = order.note ? 1 : 0;
  const total = order.items.length + noteLines;
  if (total <= maxLines) return { shown: order.items.length, lines: total };
  const shown = Math.max(1, maxLines - 1 - noteLines);
  return { shown, lines: shown + noteLines + 1 };
}

const cardHeight = (lines: number) => CARD.pad + CARD.head + CARD.gap + lines * CARD.line;

const NEXT: Partial<Record<BoardOrder["status"], { status: string; label: string }>> = {
  placed: { status: "preparing", label: "Start" },
  accepted: { status: "preparing", label: "Start" },
  preparing: { status: "ready", label: "Ready" },
  // Orders made ready before "ready = served": let the leader close them.
  ready: { status: "served", label: "Done" },
};


const STATUS: Record<BoardOrder["status"], { label: string; tone: "neutral" | "warn" | "brand" | "solid"; rank: number }> = {
  placed: { label: "New", tone: "neutral", rank: 0 },
  accepted: { label: "New", tone: "neutral", rank: 0 },
  preparing: { label: "Preparing", tone: "warn", rank: 1 },
  ready: { label: "Ready", tone: "solid", rank: 2 },
  served: { label: "Served", tone: "brand", rank: 3 },
};

/** Quarters 2 and 3: kitchen or bar tickets for the chosen table (or every table), with Start / Ready. Served orders are left out. */
export default function StationPane({
  station,
  orders,
  table,
  now,
  lang,
  onChanged,
  className,
}: {
  station: "kitchen" | "bar";
  /** Every active order of the branch (all stations). */
  orders: BoardOrder[] | null;
  table: { id: number; name: string };
  now: number;
  lang: Lang;
  onChanged: () => Promise<void>;
  className?: string;
}) {
  const [search, setSearch] = useState("");
  const [allTables, setAllTables] = useState(false);
  const [moving, setMoving] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);
  // Ready is the last tap and the order leaves the list, so offer Undo for a short while.
  const [undo, setUndo] = useState<{ order: BoardOrder } | null>(null);
  const undoTimer = useRef<number | null>(null);
  // The order whose "Cancel order" form is open, and the reason typed so far.
  const [cancelling, setCancelling] = useState<number | null>(null);
  const [reason, setReason] = useState("");
  // Cancelling an order being prepared: was it already made? (yes = waste, no = back to stock)
  const [made, setMade] = useState<boolean | null>(null);
  useEffect(() => () => {
    if (undoTimer.current) window.clearTimeout(undoTimer.current);
  }, []);

  const list = useMemo(
    () =>
      (orders ?? [])
        .filter((o) => o.status !== "served" && (allTables || o.table_id === table.id))
        .map((o) => ({ ...o, items: o.items.filter((i) => i.station === station) }))
        .filter((o) => o.items.length > 0)
        .filter((o) =>
          matches(search, [o.table, o.area, `#${o.number}`, o.number, o.note, STATUS[o.status].label, ...o.items.flatMap((i) => [i.name.en, i.name.km, i.note])]),
        )
        .sort((a, b) => STATUS[a.status].rank - STATUS[b.status].rank || a.id - b.id),
    [orders, allTables, table.id, station, search],
  );
  const [bodyRef, size] = useSize<HTMLDivElement>();
  const cols = fit(size, { minW: CARD.minW, h: 1 }).cols;
  // Short pane: fewer item lines per ticket, so at least one ticket always fits.
  const maxLines = size.h > 0 ? Math.max(1, Math.min(CARD.maxLines, Math.floor((size.h - cardHeight(0)) / CARD.line))) : CARD.maxLines;
  const layouts = useMemo(() => list.map((o) => layout(o, maxLines)), [list, maxLines]);
  const heights = layouts.map((l) => cardHeight(l.lines));
  const paged = usePackedPages(list, heights, cols, size.h);
  const pageStart = list.indexOf(paged.rows[0]);
  const waiting = list.filter((o) => o.status !== "ready").length;

  async function move(order: BoardOrder, status: string, why?: string, wasMade?: boolean | null) {
    setMoving(order.id);
    setError(null);
    try {
      await staffApi(`orders/${order.id}/status`, { method: "POST", body: { status, reason: why, made: wasMade ?? undefined } });
      if (status === "cancelled") {
        setCancelling(null);
        setReason("");
        setMade(null);
      }
      if (undoTimer.current) window.clearTimeout(undoTimer.current);
      if (status === "ready") {
        setUndo({ order });
        undoTimer.current = window.setTimeout(() => setUndo(null), 15_000);
      } else {
        setUndo(null);
      }
      await onChanged();
    } catch (e) {
      setError(e instanceof Error ? e.message : "Could not update the order.");
    } finally {
      setMoving(null);
    }
  }

  const Icon = station === "bar" ? CupSoda : ChefHat;
  const title = station === "bar" ? "Bar" : "Kitchen";
  const scope = (active: boolean) =>
    `rounded-lg px-2.5 py-1 text-xs font-semibold transition ${active ? "bg-[var(--surface)] text-[var(--fg)] shadow-soft" : "text-[var(--muted)] hover:text-[var(--fg)]"}`;

  return (
    <Pane
      className={className}
      icon={Icon}
      tone="neutral"
      title={title}
      count={waiting > 0 ? <Badge tone="warn" className="tabular-nums">{waiting} waiting</Badge> : undefined}
      tools={
        <div className="flex gap-0.5 rounded-xl bg-[var(--chip)] p-0.5" role="group" aria-label="Which tables">
          <button type="button" aria-pressed={!allTables} onClick={() => { setAllTables(false); paged.setPage(0); }} className={scope(!allTables)}>
            {table.name}
          </button>
          <button type="button" aria-pressed={allTables} onClick={() => { setAllTables(true); paged.setPage(0); }} className={scope(allTables)}>
            All tables
          </button>
        </div>
      }
      search={search}
      onSearch={setSearch}
      placeholder="Search table, order no., item"
      pager={paged}
      bodyRef={bodyRef}
      toolbar={
        error || undo ? (
          <div className="flex flex-col gap-2">
            {error && <Alert>{error}</Alert>}
            {undo && (
              <p role="status" className="anim-scale-in flex items-center gap-2 rounded-2xl bg-[var(--brand-soft)] px-3 py-1.5 text-sm font-semibold text-[var(--brand-strong)]">
                <Check className="size-4 shrink-0" aria-hidden />
                <span className="min-w-0 flex-1 truncate">
                  {undo.order.table ?? "—"} #{undo.order.number} is ready
                </span>
                <button
                  type="button"
                  disabled={moving === undo.order.id}
                  onClick={() => move(undo.order, "preparing")}
                  className="flex h-8 shrink-0 items-center gap-1.5 rounded-xl bg-[var(--surface)] px-3 text-[var(--fg)] shadow-soft transition active:scale-95 disabled:opacity-50"
                >
                  {moving === undo.order.id ? <LogoSpinner /> : <Undo2 className="size-4" aria-hidden />}
                  {moving === undo.order.id ? "Saving..." : "Undo"}
                </button>
              </p>
            )}
          </div>
        ) : undefined
      }
    >
      {orders === null ? (
        <div className="skeleton rounded-2xl" style={{ height: cardHeight(2) }} />
      ) : paged.rows.length === 0 ? (
        <PaneEmpty
          icon={search ? SearchX : Icon}
          text={search ? "Nothing matches your search." : allTables ? `No ${title.toLowerCase()} orders right now.` : `No ${title.toLowerCase()} orders for ${table.name}.`}
        />
      ) : (
        <div className="grid items-start gap-2" style={{ gridTemplateColumns: `repeat(${cols}, minmax(0, 1fr))` }}>
          {paged.rows.map((order, index) => {
            const age = since(order.placed_at, now);
            // Cancel form: only once the kitchen or bar has started does it matter whether it was made.
            const askMade = order.status === "preparing";
            const ready = reason.trim() !== "" && (!askMade || made !== null);
            const late = order.status !== "ready" && age.minutes >= 15;
            const warn = order.status !== "ready" && age.minutes >= 10;
            const next = NEXT[order.status];
            const status = STATUS[order.status];
            const fitted = layouts[pageStart + index] ?? layout(order, maxLines);
            const shown = order.items.slice(0, fitted.shown);
            const more = order.items.length - shown.length;
            const isCancelling = cancelling === order.id;
            return (
              <article
                key={order.id}
                // While the cancel form is open the card grows (the list can scroll for that moment).
                style={{ "--i": index, ...(isCancelling ? {} : { height: cardHeight(fitted.lines) }) } as unknown as React.CSSProperties}
                className={`anim-fade-up flex flex-col gap-1.5 ${isCancelling ? "" : "overflow-hidden"} rounded-2xl border-l-4 bg-[var(--surface-2)] p-2.5 ring-1 ring-[var(--line)] ${
                  late ? "border-[var(--danger)]" : warn ? "border-[var(--warn)]" : "border-[var(--line)]"
                }`}
              >
                {/* Header: who and how long on the left, the next step on the right (h-9 = CARD.head). */}
                <div className="flex h-9 shrink-0 items-center gap-1.5">
                  <div className="flex min-w-0 flex-1 items-center gap-1.5">
                    <p className="min-w-0 shrink truncate font-bold" title={order.source === "waiter" ? `by ${order.placed_by ?? "staff"}` : "QR order"}>
                      {order.table ?? "—"} <span className="font-semibold text-[var(--muted)]">#{order.number}</span>
                    </p>
                    <Badge tone={status.tone} className="shrink-0">{status.label}</Badge>
                    <span
                      className={`flex shrink-0 items-center gap-1 text-sm font-bold tabular-nums ${late ? "animate-pulse text-[var(--danger)]" : warn ? "text-[var(--warn)]" : "text-[var(--muted)]"}`}
                    >
                      {late ? <Timer className="size-3.5" aria-hidden /> : <Clock className="size-3.5" aria-hidden />}
                      {age.label}
                    </span>
                  </div>
                  {next && !isCancelling && (
                    <>
                      {order.status !== "ready" && (
                        <button
                          type="button"
                          aria-label="Cancel order"
                          title="Cancel order"
                          disabled={moving === order.id}
                          onClick={() => {
                            setCancelling(order.id);
                            setReason("");
                            setMade(null);
                            setError(null);
                          }}
                          className="grid size-9 shrink-0 place-items-center rounded-xl border border-[var(--line)] bg-[var(--surface)] text-[var(--danger)] transition hover:bg-[var(--danger-bg)] active:scale-95 disabled:opacity-50"
                        >
                          <Ban className="size-4" aria-hidden />
                        </button>
                      )}
                      <button
                        type="button"
                        disabled={moving === order.id}
                        onClick={() => move(order, next.status)}
                        className={`flex h-9 shrink-0 items-center justify-center gap-1.5 rounded-xl px-3 text-sm font-bold transition active:scale-[0.98] disabled:opacity-50 ${
                          next.status !== "preparing" ? "bg-[var(--brand)] text-white hover:bg-[var(--brand-strong)] dark:text-[#06140f]" : "bg-[var(--accent)] text-[#2b1d06] hover:brightness-105"
                        }`}
                      >
                        {moving === order.id ? <LogoSpinner /> : next.status !== "preparing" ? <Check className="size-4" strokeWidth={3} aria-hidden /> : <Play className="size-4" aria-hidden />}
                        {moving === order.id ? "Saving..." : next.label}
                      </button>
                    </>
                  )}
                </div>

                {isCancelling ? (
                  <form
                    className="anim-fade-in flex min-h-0 flex-1 flex-col gap-1.5"
                    onSubmit={(e) => {
                      e.preventDefault();
                      if (ready) void move(order, "cancelled", reason.trim(), askMade ? made : null);
                    }}
                  >
                    <p className="truncate text-xs font-semibold text-[var(--danger)]">Cancel the whole order (kitchen and bar)? Reason:</p>
                    <div className="flex gap-1 overflow-x-auto [scrollbar-width:none]">
                      {CANCEL_REASONS.map((r) => (
                        <button
                          key={r}
                          type="button"
                          onClick={() => setReason(r)}
                          className={`shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold transition ${reason === r ? "bg-[var(--danger)] text-white" : "bg-[var(--chip)] text-[var(--fg)] hover:bg-[var(--line)]"}`}
                        >
                          {r}
                        </button>
                      ))}
                    </div>
                    <input
                      autoFocus
                      value={reason}
                      maxLength={255}
                      onChange={(e) => setReason(e.target.value)}
                      placeholder="Or type a reason"
                      aria-label="Reason for cancelling"
                      className="h-9 w-full shrink-0 rounded-xl border border-[var(--line)] bg-[var(--surface)] px-3 text-sm outline-none focus:border-[var(--danger)]"
                    />
                    {askMade && (
                      <div className="shrink-0" role="radiogroup" aria-label="Was it already made?">
                        <p className="mb-1 truncate text-xs font-semibold text-[var(--fg)]">Was it already made?</p>
                        <div className="grid grid-cols-2 gap-1.5">
                          {[
                            { value: false, label: "Not yet", hint: "Back to stock" },
                            { value: true, label: "Already made", hint: "Counts as waste" },
                          ].map((o) => (
                            <button
                              key={o.label}
                              type="button"
                              role="radio"
                              aria-checked={made === o.value}
                              onClick={() => setMade(o.value)}
                              className={`flex flex-col items-start rounded-xl px-2.5 py-1 text-left transition ${
                                made === o.value ? "bg-[var(--danger)] text-white" : "bg-[var(--chip)] text-[var(--fg)] hover:bg-[var(--line)]"
                              }`}
                            >
                              <span className="text-xs font-bold">{o.label}</span>
                              <span className={`text-[11px] ${made === o.value ? "text-white/85" : "text-[var(--muted)]"}`}>{o.hint}</span>
                            </button>
                          ))}
                        </div>
                      </div>
                    )}
                    <div className="mt-auto flex shrink-0 gap-2">
                      <button
                        type="button"
                        onClick={() => setCancelling(null)}
                        className="flex h-9 flex-1 items-center justify-center gap-1.5 rounded-xl border border-[var(--line)] bg-[var(--surface)] text-sm font-semibold transition hover:bg-[var(--surface-2)]"
                      >
                        <X className="size-4" aria-hidden />
                        Keep
                      </button>
                      <button
                        type="submit"
                        disabled={!ready || moving === order.id}
                        className="flex h-9 flex-1 items-center justify-center gap-1.5 rounded-xl bg-[var(--danger)] text-sm font-bold text-white transition hover:opacity-90 disabled:opacity-45"
                      >
                        <Ban className="size-4" aria-hidden />
                        {moving === order.id ? "Cancelling..." : "Cancel order"}
                      </button>
                    </div>
                  </form>
                ) : (
                  <ul className="flex min-h-0 flex-1 flex-col overflow-hidden text-sm leading-5">
                    {shown.map((item, i) => (
                      <li key={i} className="truncate">
                        <span className="font-bold tabular-nums">{item.quantity}×</span> <span className="font-semibold">{pick(item.name, lang)}</span>
                        {item.options.length > 0 && <span className="text-[var(--muted)]"> · {item.options.map((o) => pick(o, lang)).join(", ")}</span>}
                        {item.note && <span className="font-semibold text-[var(--warn)]"> · {item.note}</span>}
                      </li>
                    ))}
                    {order.note && (
                      <li className="flex items-center gap-1 truncate font-medium text-[var(--warn)]">
                        <StickyNote className="size-3.5 shrink-0" aria-hidden />
                        <span className="truncate">{order.note}</span>
                      </li>
                    )}
                    {more > 0 && (
                      <li className="truncate text-xs font-semibold text-[var(--muted)]" title={order.items.slice(shown.length).map((i) => `${i.quantity}× ${pick(i.name, lang)}`).join(", ")}>
                        +{more} more item{more === 1 ? "" : "s"}
                      </li>
                    )}
                  </ul>
                )}
              </article>
            );
          })}
        </div>
      )}
    </Pane>
  );
}
