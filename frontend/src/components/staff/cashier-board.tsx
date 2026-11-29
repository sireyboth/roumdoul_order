"use client";

import Link from "next/link";
import { useCallback, useEffect, useRef, useState } from "react";
import {
  Armchair,
  Banknote,
  ChefHat,
  Clock,
  History,
  LayoutGrid,
  Map as MapIcon,
  Receipt,
  Users,
  Wallet,
  type LucideIcon,
} from "lucide-react";
import { SignedOut, since, staffApi, type CashierTable, type CashierTables, type ShiftState } from "@/lib/staff";
import { formatMoney } from "@/lib/money";
import ShiftSheet from "./shift-sheet";
import BillSheet from "./bill-sheet";
import FloorView from "./floor-view";
import { useLive } from "@/lib/live";
import { Alert, Badge, Button, EmptyState } from "../ui";
import { BackLink, PAGE, SignedOutScreen } from "./chrome";

type View = "tables" | "floor";
const VIEW_KEY = "ro-cashier-view";

/** Tables with what they owe; tap one to open its bill and take payment. */
export default function CashierBoard({ branchId }: { branchId: number }) {
  const [data, setData] = useState<CashierTables | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [signedOut, setSignedOut] = useState(false);
  const [now, setNow] = useState(() => Date.now());
  const [selected, setSelected] = useState<CashierTable | null>(null);
  const [shift, setShift] = useState<ShiftState | null>(null);
  const [shiftOpen, setShiftOpen] = useState(false);
  const [view, setView] = useState<View>("tables");
  const busy = useRef(false);

  useEffect(() => {
    let saved: string | null = null;
    try {
      saved = window.localStorage.getItem(VIEW_KEY);
    } catch {
      /* storage blocked: keep the default */
    }
    // eslint-disable-next-line react-hooks/set-state-in-effect -- storage is only readable after mount
    if (saved === "floor" || saved === "tables") setView(saved);
  }, []);

  function changeView(next: View) {
    setView(next);
    try {
      window.localStorage.setItem(VIEW_KEY, next);
    } catch {
      /* storage blocked: the choice lasts for this visit only */
    }
  }

  const refreshShift = useCallback(async () => {
    try {
      setShift(await staffApi<ShiftState>(`branches/${branchId}/shift`));
    } catch (e) {
      if (e instanceof SignedOut) setSignedOut(true);
    }
  }, [branchId]);

  const refresh = useCallback(async () => {
    if (busy.current) return;
    busy.current = true;
    try {
      setData(await staffApi<CashierTables>(`branches/${branchId}/tables`));
      setError(null);
    } catch (e) {
      if (e instanceof SignedOut) setSignedOut(true);
      else setError(e instanceof Error ? e.message : "Can't load tables.");
    } finally {
      busy.current = false;
    }
  }, [branchId]);

  const live = useLive(`branch.${branchId}`, true, () => {
    void refresh();
    void refreshShift();
  });

  useEffect(() => {
    const first = window.setTimeout(() => {
      void refresh();
      void refreshShift();
    }, 0);
    const poll = window.setInterval(() => void refresh(), live ? 30_000 : 4000);
    const shiftPoll = window.setInterval(() => void refreshShift(), 20_000);
    const tick = window.setInterval(() => setNow(Date.now()), 30_000);
    return () => {
      window.clearTimeout(first);
      window.clearInterval(poll);
      window.clearInterval(shiftPoll);
      window.clearInterval(tick);
    };
  }, [refresh, refreshShift, live]);

  if (signedOut) return <SignedOutScreen />;

  const tables = data?.tables ?? [];
  const busyTables = tables.filter((t) => t.session);
  const billRequested = busyTables.filter((t) => t.session?.status === "bill_requested").length;
  const openTotal = busyTables.reduce((n, t) => n + (t.session ? t.session.total - t.session.paid_total : 0), 0);
  const money = (minor: number) => formatMoney(minor, data?.currency ?? "USD");
  const openedAt = shift?.shift ? new Date(shift.shift.opened_at).toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" }) : null;

  return (
    <main className="flex min-h-dvh flex-col pb-12">
      <header className="sticky top-0 z-20 border-b border-[var(--line)] bg-[var(--surface)]/85 backdrop-blur-md">
        <div className={`${PAGE} flex flex-wrap items-center gap-3 py-3`}>
          <BackLink />
          <span className="grid size-10 place-items-center rounded-2xl bg-[var(--brand)] text-white shadow-soft dark:text-[#06140f]">
            <Banknote className="size-5" aria-hidden />
          </span>
          <h1 className="text-xl font-bold tracking-tight">Cashier</h1>
          <div className="hidden items-center gap-1.5 sm:flex">
            <Badge tone="brand" icon={Users}>{busyTables.length} busy</Badge>
            {billRequested > 0 && (
              <Badge tone="accent" icon={Receipt} className="anim-pop">
                {billRequested} want the bill
              </Badge>
            )}
          </div>

          <div className="ml-auto flex flex-wrap items-center gap-2">
            <Link
              href={`/staff/history?branch=${branchId}`}
              className="flex h-10 items-center gap-1.5 rounded-2xl border border-[var(--line)] bg-[var(--surface)] px-3 text-sm font-semibold transition hover:bg-[var(--surface-2)] active:scale-95"
            >
              <History className="size-4" aria-hidden />
              <span className="hidden md:inline">History</span>
            </Link>
            <div className="flex gap-1 rounded-2xl bg-[var(--chip)] p-1 text-sm font-semibold" role="tablist" aria-label="View">
              <ViewButton active={view === "tables"} onClick={() => changeView("tables")} icon={LayoutGrid} label="Tables" />
              <ViewButton active={view === "floor"} onClick={() => changeView("floor")} icon={MapIcon} label="Floor plan" />
            </div>
            {shift && (
              <Button
                tone={shift.shift ? "neutral" : "danger"}
                icon={Wallet}
                onClick={() => setShiftOpen(true)}
                className={`h-10 rounded-2xl text-sm ${shift.shift ? "" : "anim-ring"}`}
              >
                {shift.shift ? (
                  <>
                    <span className="hidden md:inline">Shift open since</span>
                    <span className="md:hidden">Shift</span> {openedAt}
                  </>
                ) : (
                  "Start shift"
                )}
              </Button>
            )}
          </div>
        </div>
      </header>

      <div className={`${PAGE} mt-6 flex flex-col gap-6`}>
        {shift && !shift.shift && (
          <Alert>
            No shift is open. Count the cash drawer and tap <strong>Start shift</strong> before taking payments.
          </Alert>
        )}
        {error && <Alert>{error}</Alert>}

        <ul className="grid grid-cols-2 gap-3 lg:grid-cols-4 lg:gap-4">
          <Stat index={0} icon={Users} tone="brand" label="Busy tables" value={data ? `${busyTables.length} / ${tables.length}` : null} />
          <Stat index={1} icon={Receipt} tone="accent" label="Want the bill" value={data ? String(billRequested) : null} pulse={billRequested > 0} />
          <Stat index={2} icon={Wallet} tone="dark" label="Open total" value={data ? money(openTotal) : null} />
          <Stat index={3} icon={Armchair} tone="neutral" label="Free tables" value={data ? String(tables.length - busyTables.length) : null} />
        </ul>

        {!data ? (
          <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4 lg:gap-4 xl:grid-cols-5 2xl:grid-cols-6">
            {Array.from({ length: 12 }, (_, i) => (
              <li key={i} className="skeleton h-36 rounded-3xl" />
            ))}
          </ul>
        ) : tables.length === 0 ? (
          <EmptyState icon={Armchair} title="No tables yet" text="This branch has no tables yet. Add them in the back office." />
        ) : view === "floor" ? (
          <div className="anim-fade-in">
            <FloorView branchId={branchId} tables={tables} money={money} onSelect={(t) => t.session && setSelected(t)} />
          </div>
        ) : (
          <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4 lg:gap-4 xl:grid-cols-5 2xl:grid-cols-6">
            {tables.map((table, i) => (
              <li key={table.id} className="anim-fade-up" style={{ "--i": Math.min(i, 18) } as React.CSSProperties}>
                <TableCard table={table} now={now} money={money} onOpen={() => setSelected(table)} />
              </li>
            ))}
          </ul>
        )}
      </div>

      {selected?.session && (
        <BillSheet
          key={selected.session.id}
          sessionId={selected.session.id}
          tableName={selected.name}
          counter={selected.is_counter}
          shiftOpen={Boolean(shift?.shift)}
          printing={data?.printing !== false}
          onStartShift={() => setShiftOpen(true)}
          onChanged={async () => {
            await refresh();
            await refreshShift();
          }}
          onClose={() => {
            setSelected(null);
            void refresh();
          }}
        />
      )}
      {shiftOpen && shift && (
        <ShiftSheet
          branchId={branchId}
          state={shift}
          currency={data?.currency ?? "USD"}
          onChanged={refreshShift}
          onClose={() => setShiftOpen(false)}
        />
      )}
    </main>
  );
}

function ViewButton({ active, onClick, icon: Icon, label }: { active: boolean; onClick: () => void; icon: LucideIcon; label: string }) {
  return (
    <button
      type="button"
      role="tab"
      aria-selected={active}
      onClick={onClick}
      className={`flex items-center gap-1.5 rounded-xl px-3 py-1.5 transition ${active ? "bg-[var(--surface)] text-[var(--fg)] shadow-soft" : "text-[var(--muted)] hover:text-[var(--fg)]"}`}
    >
      <Icon className="size-4" aria-hidden />
      <span className="hidden sm:inline">{label}</span>
    </button>
  );
}

const STAT_TONES = {
  brand: "bg-[var(--brand-soft)] text-[var(--brand)]",
  accent: "bg-[var(--accent-soft)] text-[var(--warn)]",
  dark: "bg-[var(--fg)] text-[var(--surface)]",
  neutral: "bg-[var(--chip)] text-[var(--muted)]",
} as const;

function Stat({ icon: Icon, tone, label, value, pulse, index }: { icon: LucideIcon; tone: keyof typeof STAT_TONES; label: string; value: string | null; pulse?: boolean; index: number }) {
  return (
    <li className="anim-fade-up flex items-center gap-3 rounded-3xl bg-[var(--surface)] p-4 shadow-soft lg:p-5" style={{ "--i": index } as React.CSSProperties}>
      <span className={`grid size-11 shrink-0 place-items-center rounded-2xl lg:size-12 ${STAT_TONES[tone]} ${pulse ? "anim-ring" : ""}`}>
        <Icon className="size-5" aria-hidden />
      </span>
      <span className="min-w-0">
        <span className="block truncate text-xs font-semibold tracking-wide text-[var(--muted)] uppercase">{label}</span>
        {value === null ? (
          <span className="skeleton mt-1 block h-7 w-20 rounded-lg" />
        ) : (
          <span className="block truncate text-xl font-bold tabular-nums lg:text-2xl">{value}</span>
        )}
      </span>
    </li>
  );
}

function TableCard({ table, now, money, onOpen }: { table: CashierTable; now: number; money: (minor: number) => string; onOpen: () => void }) {
  const s = table.session;
  const wantsBill = s?.status === "bill_requested";
  return (
    <button
      type="button"
      disabled={!s}
      onClick={onOpen}
      className={`group relative flex h-full min-h-36 w-full flex-col items-start gap-2 rounded-3xl border-2 p-4 text-left transition duration-200 disabled:cursor-default ${
        wantsBill
          ? "anim-ring border-[var(--accent)] bg-[var(--accent-soft)] shadow-card hover:-translate-y-1"
          : s
            ? "border-[var(--brand)]/40 bg-[var(--surface)] shadow-soft hover:-translate-y-1 hover:border-[var(--brand)] hover:shadow-card"
            : "border-dashed border-[var(--line)] bg-transparent"
      }`}
    >
      <span className="flex w-full items-start justify-between gap-2">
        <span className={`text-2xl leading-tight font-bold tracking-tight ${s ? "" : "text-[var(--muted)]"}`}>{table.name}</span>
        {wantsBill ? (
          <Badge tone="accent" icon={Receipt}>Bill</Badge>
        ) : s ? (
          <Badge tone="brand">Busy</Badge>
        ) : (
          <Badge tone="neutral">Free</Badge>
        )}
      </span>
      {table.area && <span className="-mt-1.5 truncate text-xs text-[var(--muted)]">{table.area}</span>}
      {s ? (
        <>
          <span className="mt-auto text-xl font-bold tabular-nums">{money(s.total - s.paid_total)}</span>
          <span className="flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs text-[var(--muted)]">
            <span className="flex items-center gap-1">
              <Receipt className="size-3.5" aria-hidden />
              {s.orders_count} order{s.orders_count === 1 ? "" : "s"}
            </span>
            <span className="flex items-center gap-1">
              <Clock className="size-3.5" aria-hidden />
              {since(s.opened_at, now).label}
            </span>
            {s.active_orders_count > 0 && (
              <span className="flex items-center gap-1 font-semibold text-[var(--warn)]">
                <ChefHat className="size-3.5" aria-hidden />
                {s.active_orders_count} cooking
              </span>
            )}
          </span>
          {s.bill && !wantsBill && <span className="text-xs font-semibold text-[var(--brand)]">Bill #{s.bill.number}</span>}
        </>
      ) : (
        <span className="mt-auto flex items-center gap-1.5 text-sm text-[var(--muted)]">
          <Armchair className="size-4" aria-hidden />
          Free
        </span>
      )}
    </button>
  );
}
