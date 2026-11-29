"use client";

import Image from "next/image";
import Link from "next/link";
import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { ArrowLeftRight, Banknote, BellRing, Check, ChefHat, CircleCheck, ClipboardPen, CupSoda, History, Languages, LayoutDashboard, Search, SearchX, Receipt, Users, Wifi, WifiOff, X, type LucideIcon } from "lucide-react";
import { SignedOut, since, staffApi, type Board, type CashierTables, type ShiftState } from "@/lib/staff";
import type { CartLine, Category, Lang } from "@/lib/types";
import { formatMoney } from "@/lib/money";
import { useLive } from "@/lib/live";
import logo from "@/app/images/logo-roumdoul.png";
import { Alert, Badge, Button } from "../ui";
import Sheet from "../sheet";
import { BackLink, SignedOutScreen } from "./chrome";
import NewOrderPane from "./manage/new-order-pane";
import StationPane from "./manage/station-pane";
import CashierPane from "./manage/cashier-pane";
import { quickLines, type QuickPick } from "./quick-picks";
import { PaneEmpty, matches } from "./manage/pane";

type StaffMenu = { currency: "USD" | "KHR"; khr_per_usd: number; menu_version: string; categories: Category[]; quick?: QuickPick[] };
type Tab = "order" | "kitchen" | "bar" | "cashier";

/**
 * The leader's screen for busy times: pick a table, then see everything at once. Big screens:
 * New order fills the left column (with Quick order); on the right, Kitchen and Bar side by side
 * on top and Cashier below. On phones and small tablets the four parts become tabs.
 */
export default function ManageOrder({ branchId }: { branchId: number }) {
  const [tables, setTables] = useState<CashierTables | null>(null);
  const [board, setBoard] = useState<Board | null>(null);
  const [menu, setMenu] = useState<StaffMenu | null>(null);
  const [shift, setShift] = useState<ShiftState | null>(null);
  const [tableId, setTableId] = useState<number | null>(null);
  const [tab, setTab] = useState<Tab>("order");
  const [lang, setLang] = useState<Lang>("en");
  // One cart per table, so the leader can switch tables without losing a half-typed order.
  const [carts, setCarts] = useState<Record<number, CartLine[]>>({});
  const [tableSearch, setTableSearch] = useState("");
  const [sent, setSent] = useState<string | null>(null);
  // Customer calls ("Call waiter", "Bill please"): the leader sees and clears them here.
  const [callsOpen, setCallsOpen] = useState(false);
  const [clearing, setClearing] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [signedOut, setSignedOut] = useState(false);
  const [now, setNow] = useState(() => Date.now());
  const busy = useRef(false);
  const quick = useMemo(() => (menu ? quickLines(menu.quick ?? [], menu.categories) : []), [menu]);

  const fail = useCallback((e: unknown, fallback: string) => {
    if (e instanceof SignedOut) setSignedOut(true);
    else setError(e instanceof Error ? e.message : fallback);
  }, []);

  const refresh = useCallback(async () => {
    if (busy.current) return;
    busy.current = true;
    try {
      const [t, b, s] = await Promise.all([
        staffApi<CashierTables>(`branches/${branchId}/tables`),
        staffApi<Board>(`branches/${branchId}/board`),
        staffApi<ShiftState>(`branches/${branchId}/shift`),
      ]);
      setTables(t);
      setBoard(b);
      setShift(s);
      setError(null);
    } catch (e) {
      fail(e, "Can't load the tables.");
    } finally {
      busy.current = false;
    }
  }, [branchId, fail]);

  const loadMenu = useCallback(async () => {
    try {
      setMenu(await staffApi<StaffMenu>(`branches/${branchId}/order-menu`));
    } catch (e) {
      fail(e, "Can't load the menu.");
    }
  }, [branchId, fail]);

  const live = useLive(`branch.${branchId}`, true, () => void refresh());

  useEffect(() => {
    const first = window.setTimeout(() => {
      void refresh();
      void loadMenu();
    }, 0);
    const poll = window.setInterval(() => void refresh(), live ? 30_000 : 4000);
    const tick = window.setInterval(() => setNow(Date.now()), 15_000);
    return () => {
      window.clearTimeout(first);
      window.clearInterval(poll);
      window.clearInterval(tick);
    };
  }, [refresh, loadMenu, live]);

  if (signedOut) return <SignedOutScreen />;

  const table = tables?.tables.find((t) => t.id === tableId) ?? null;
  const currency = menu?.currency ?? tables?.currency ?? "USD";
  const cart = (tableId && carts[tableId]) || [];
  const cartCount = cart.reduce((n, l) => n + l.quantity, 0);
  const activeFor = (station: "kitchen" | "bar") =>
    (board?.orders ?? []).filter((o) => o.table_id === tableId && !["ready", "served"].includes(o.status) && o.items.some((i) => i.station === station)).length;
  const owed = table?.session ? table.session.total - table.session.paid_total : 0;

  const TABS: { key: Tab; label: string; icon: LucideIcon; badge: string | null }[] = [
    { key: "order", label: "New order", icon: ClipboardPen, badge: cartCount > 0 ? String(cartCount) : null },
    { key: "kitchen", label: "Kitchen", icon: ChefHat, badge: activeFor("kitchen") > 0 ? String(activeFor("kitchen")) : null },
    { key: "bar", label: "Bar", icon: CupSoda, badge: activeFor("bar") > 0 ? String(activeFor("bar")) : null },
    { key: "cashier", label: "Cashier", icon: Banknote, badge: owed > 0 ? formatMoney(owed, currency) : null },
  ];
  // Big screens (wide and tall, see `quad` in globals.css) show all four; smaller ones one at a time.
  // Grid of 4 columns × 2 rows: order = left half, full height; kitchen | bar top right; cashier bottom right.
  const AREA: Record<Tab, string> = {
    order: "quad:col-span-2 quad:row-span-2",
    kitchen: "quad:col-start-3 quad:row-start-1",
    bar: "quad:col-start-4 quad:row-start-1",
    cashier: "quad:col-span-2 quad:col-start-3 quad:row-start-2",
  };
  const paneClass = (key: Tab) => `${tab === key ? "flex" : "hidden"} quad:flex ${AREA[key]}`;

  const calls = board?.requests ?? [];
  const callsAt = (id: number) => calls.filter((c) => c.table_id === id);

  async function clearCall(id: number) {
    setClearing(id);
    try {
      await staffApi(`requests/${id}/done`, { method: "POST" });
      await refresh();
    } catch (e) {
      fail(e, "Could not clear the call.");
    } finally {
      setClearing(null);
    }
  }

  const visibleTables = (tables?.tables ?? []).filter((t) => matches(tableSearch, [t.name, t.area, t.session ? "busy" : "free"]));

  return (
    <main className="flex h-dvh flex-col overflow-hidden">
      <header className="shrink-0 border-b border-[var(--line)] bg-[var(--surface)]/85 backdrop-blur-md">
        <div className="flex flex-wrap items-center gap-3 px-3 py-3 sm:px-4 lg:px-6">
          <BackLink />
          <span className="grid size-10 place-items-center rounded-2xl bg-[var(--fg)] text-[var(--surface)]">
            <LayoutDashboard className="size-5" aria-hidden />
          </span>
          <div className="min-w-0">
            <h1 className="text-xl leading-tight font-bold tracking-tight">Manage order</h1>
            <p className="flex items-center gap-1.5 text-xs text-[var(--muted)]">
              {live ? <Wifi className="size-3.5 text-[var(--brand)]" aria-hidden /> : <WifiOff className="size-3.5" aria-hidden />}
              {live ? "Live" : "Checking every few seconds"}
            </p>
          </div>
          {table && (
            <>
              <Badge tone="solid" className="anim-pop px-3 py-1 text-base">
                {table.name}
              </Badge>
              <button
                type="button"
                onClick={() => setTableId(null)}
                className="flex items-center gap-1.5 rounded-full bg-[var(--chip)] px-3.5 py-1.5 text-sm font-semibold transition hover:bg-[var(--line)]"
              >
                <ArrowLeftRight className="size-4" aria-hidden />
                Change table
              </button>
            </>
          )}
          <button
            type="button"
            onClick={() => setCallsOpen(true)}
            className={`ml-auto flex h-10 items-center gap-1.5 rounded-2xl px-3 text-sm font-semibold transition active:scale-95 ${
              calls.length > 0 ? "anim-ring bg-[var(--accent)] text-[#2b1d06]" : "border border-[var(--line)] bg-[var(--surface)] hover:bg-[var(--surface-2)]"
            }`}
          >
            <BellRing className="size-4" aria-hidden />
            <span className="hidden sm:inline">Calls</span>
            {calls.length > 0 && <span className="rounded-full bg-[#2b1d06] px-1.5 text-xs text-white tabular-nums">{calls.length}</span>}
          </button>
          <Link
            href={`/staff/history?branch=${branchId}`}
            className="flex h-10 items-center gap-1.5 rounded-2xl border border-[var(--line)] bg-[var(--surface)] px-3 text-sm font-semibold transition hover:bg-[var(--surface-2)] active:scale-95"
          >
            <History className="size-4" aria-hidden />
            <span className="hidden sm:inline">History</span>
          </Link>
          <button
            type="button"
            onClick={() => setLang(lang === "km" ? "en" : "km")}
            className="flex h-10 items-center gap-1.5 rounded-2xl border border-[var(--line)] bg-[var(--surface)] px-3 text-sm font-semibold transition hover:bg-[var(--surface-2)] active:scale-95"
          >
            <Languages className="size-4" aria-hidden />
            {lang === "km" ? "EN" : "ខ្មែរ"}
          </button>
        </div>

        {table && (
          <nav className="flex gap-1 overflow-x-auto px-3 pb-2 quad:hidden" aria-label="Sections">
            {TABS.map(({ key, label, icon: Icon, badge }) => (
              <button
                key={key}
                type="button"
                aria-current={tab === key ? "page" : undefined}
                onClick={() => setTab(key)}
                className={`flex shrink-0 items-center gap-1.5 rounded-xl px-3 py-2 text-sm font-semibold transition ${
                  tab === key ? "bg-[var(--fg)] text-[var(--surface)]" : "text-[var(--muted)] hover:bg-[var(--chip)] hover:text-[var(--fg)]"
                }`}
              >
                <Icon className="size-4" aria-hidden />
                {label}
                {badge && <span className="rounded-full bg-[var(--accent)] px-1.5 text-xs font-bold text-[#2b1d06] tabular-nums">{badge}</span>}
              </button>
            ))}
          </nav>
        )}
      </header>

      {(sent || error) && (
        <div className="shrink-0 px-3 pt-3 sm:px-4 lg:px-6">
          {error && <Alert>{error}</Alert>}
          {sent && !error && (
            <p role="status" className="anim-scale-in flex items-center gap-3 rounded-2xl bg-[var(--brand-soft)] px-4 py-2.5 font-semibold text-[var(--brand-strong)]">
              <CircleCheck className="size-5 shrink-0" aria-hidden />
              <span className="flex-1">{sent}</span>
              <button type="button" onClick={() => setSent(null)} aria-label="Dismiss" className="grid size-8 place-items-center rounded-full transition hover:bg-[var(--brand)]/10">
                <X className="size-4" aria-hidden />
              </button>
            </p>
          )}
        </div>
      )}

      {!tables ? (
        <div className="grid grid-cols-3 gap-3 p-4 sm:grid-cols-4 md:grid-cols-6 xl:grid-cols-8">
          {Array.from({ length: 12 }, (_, i) => (
            <div key={i} className="skeleton h-24 rounded-2xl" />
          ))}
        </div>
      ) : !table ? (
        <section className="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto p-4 sm:p-6">
          <div className="flex flex-wrap items-end gap-3">
            <div className="min-w-0 flex-1">
              <h2 className="text-2xl font-bold tracking-tight">Which table?</h2>
              <p className="text-[var(--muted)]">Then order, follow the kitchen and bar, and take payment on one screen.</p>
            </div>
            <label className="relative w-full sm:w-72">
              <span className="sr-only">Search tables</span>
              <Search className="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-[var(--muted)]" aria-hidden />
              <input
                type="search"
                value={tableSearch}
                onChange={(e) => setTableSearch(e.target.value)}
                placeholder="Table, area, busy or free"
                className="h-11 w-full rounded-2xl border border-[var(--line)] bg-[var(--surface)] pr-3 pl-10 text-[15px] outline-none focus:border-[var(--brand)] focus:ring-4 focus:ring-[var(--ring)]"
              />
            </label>
          </div>
          {visibleTables.length === 0 ? (
            <PaneEmpty icon={SearchX} text="No table matches your search." />
          ) : (
            <ul className="grid grid-cols-3 gap-3 sm:grid-cols-4 md:grid-cols-6 xl:grid-cols-8">
              {visibleTables.map((t, i) => {
                const left = t.session ? t.session.total - t.session.paid_total : 0;
                return (
                  <li key={t.id} className="anim-fade-up" style={{ "--i": Math.min(i, 16) } as React.CSSProperties}>
                    <button
                      type="button"
                      onClick={() => {
                        setTableId(t.id);
                        setTab("order");
                        setSent(null);
                      }}
                      className={`relative flex w-full flex-col items-center gap-1 rounded-2xl border-2 px-2 py-5 text-center shadow-soft transition hover:-translate-y-0.5 hover:shadow-card active:scale-[0.97] ${
                        t.session?.status === "bill_requested"
                          ? "border-[var(--accent)] bg-[var(--accent-soft)]"
                          : t.session
                            ? "border-[var(--brand)] bg-[var(--brand-soft)]"
                            : "border-transparent bg-[var(--surface)]"
                      }`}
                    >
                      {callsAt(t.id).length > 0 && (
                        <span className="anim-ring absolute top-2 left-2 grid size-6 place-items-center rounded-full bg-[var(--accent)] text-[#2b1d06]" title="Calling" aria-label="Calling">
                          {callsAt(t.id).some((c) => c.type === "bill") ? <Receipt className="size-3.5" aria-hidden /> : <BellRing className="size-3.5" aria-hidden />}
                        </span>
                      )}
                      {(carts[t.id]?.length ?? 0) > 0 && (
                        <span className="absolute top-2 right-2 size-2.5 rounded-full bg-[var(--accent)]" title="Unsent items" aria-label="Unsent items" />
                      )}
                      <span className="block text-2xl font-bold">{t.name}</span>
                      <span className="flex items-center gap-1 text-xs text-[var(--muted)]">
                        {t.session && <Users className="size-3.5" aria-hidden />}
                        {t.session ? formatMoney(left, tables.currency) : (t.area ?? "Free")}
                      </span>
                    </button>
                  </li>
                );
              })}
            </ul>
          )}
        </section>
      ) : (
        <div className="grid min-h-0 flex-1 gap-3 p-3 sm:p-4 quad:grid-cols-4 quad:grid-rows-2 lg:px-6">
          {menu ? (
            <NewOrderPane
              key={`order-${table.id}`}
              className={paneClass("order")}
              branchId={branchId}
              table={table}
              categories={menu.categories}
              quick={quick}
              currency={menu.currency}
              lang={lang}
              cart={cart}
              setCart={(update) => setCarts((all) => ({ ...all, [table.id]: update(all[table.id] ?? []) }))}
              onSent={(message) => {
                setSent(message);
                void refresh();
                void loadMenu();
              }}
            />
          ) : (
            <div className={`${paneClass("order")} skeleton min-h-0 rounded-3xl`} />
          )}
          <StationPane key={`kitchen-${table.id}`} className={paneClass("kitchen")} station="kitchen" orders={board?.orders ?? null} table={table} now={now} lang={lang} onChanged={refresh} />
          <StationPane key={`bar-${table.id}`} className={paneClass("bar")} station="bar" orders={board?.orders ?? null} table={table} now={now} lang={lang} onChanged={refresh} />
          <CashierPane
            key={`cashier-${table.id}`}
            className={paneClass("cashier")}
            branchId={branchId}
            table={table}
            sessionId={table.session?.id ?? null}
            shiftOpen={shift ? Boolean(shift.shift) : null}
            printing={tables.printing !== false}
            lang={lang}
            reloadKey={`${board?.server_time ?? ""}|${table.session?.orders_count ?? 0}`}
            onChanged={refresh}
          />
        </div>
      )}

      {/* A one-line "Made by Roumdoul" instead of the full footer, so the screen still fits without scrolling. */}
      <footer className="flex shrink-0 items-center justify-center gap-2 border-t border-[var(--line)] py-1.5 text-xs text-[var(--muted)]">
        Made by
        <a href="https://roumdoul.com/" target="_blank" rel="noopener noreferrer" className="flex items-center gap-1.5 font-bold text-[var(--rose-strong)] hover:underline">
          <Image src={logo} alt="" className="h-4 w-auto" sizes="16px" />
          Roumdoul
        </a>
      </footer>
      {callsOpen && (
        <Sheet onClose={() => setCallsOpen(false)} label="Calls">
          <div className="flex items-center gap-3 sm:pr-10">
            <span className="grid size-11 place-items-center rounded-2xl bg-[var(--warn-bg)] text-[var(--warn)]">
              <BellRing className="size-5" aria-hidden />
            </span>
            <div className="min-w-0 flex-1">
              <h2 className="text-xl font-bold tracking-tight">Calls from tables</h2>
              <p className="text-sm text-[var(--muted)]">Go to the table, then tap Done. Bill calls also clear when the bill is paid.</p>
            </div>
          </div>
          {calls.length === 0 ? (
            <PaneEmpty icon={BellRing} text="No one is calling." />
          ) : (
            <ul className="flex flex-col gap-2">
              {calls.map((c) => (
                <li key={c.id} className="flex items-center gap-3 rounded-2xl border border-[var(--line)] bg-[var(--surface-2)] p-3">
                  <span className={`grid size-10 shrink-0 place-items-center rounded-xl ${c.type === "bill" ? "bg-[var(--brand-soft)] text-[var(--brand)]" : "bg-[var(--warn-bg)] text-[var(--warn)]"}`}>
                    {c.type === "bill" ? <Receipt className="size-5" aria-hidden /> : <BellRing className="size-5" aria-hidden />}
                  </span>
                  <div className="min-w-0 flex-1">
                    <p className="text-lg leading-tight font-bold">{c.table ?? "—"}</p>
                    <p className="text-sm text-[var(--muted)]">
                      {c.type === "bill" ? "Wants the bill" : "Calling waiter"} · {since(c.created_at, now).label} ago
                    </p>
                  </div>
                  {c.table_id && (
                    <Button
                      size="sm"
                      tone="neutral"
                      onClick={() => {
                        setTableId(c.table_id);
                        setTab(c.type === "bill" ? "cashier" : "order");
                        setCallsOpen(false);
                      }}
                    >
                      Open table
                    </Button>
                  )}
                  <Button size="sm" icon={Check} disabled={clearing === c.id} onClick={() => clearCall(c.id)}>
                    {clearing === c.id ? "..." : "Done"}
                  </Button>
                </li>
              ))}
            </ul>
          )}
        </Sheet>
      )}
    </main>
  );
}
