"use client";

import Image from "next/image";
import { useCallback, useEffect, useState } from "react";
import { Ban, Banknote, CalendarDays, ClipboardList, History as HistoryIcon, Printer, Receipt, SearchX, StickyNote, Undo2, Wallet, X, type LucideIcon } from "lucide-react";
import {
  CASHIER_ROLES,
  SignedOut,
  loadSession,
  receiptUrl,
  staffApi,
  type BillDetail,
  type HistoryBill,
  type HistoryBills,
  type HistoryOrder,
  type HistoryOrders,
} from "@/lib/staff";
import { formatMoney } from "@/lib/money";
import logo from "@/app/images/logo-roumdoul.png";
import Sheet from "../sheet";
import { Alert, Badge, Button } from "../ui";
import { BackLink, SignedOutScreen } from "./chrome";
import { Pane, PaneEmpty, fit, useSize } from "./manage/pane";

type Tab = "bills" | "orders";

const BILL_FILTERS = [
  { value: "", label: "All" },
  { value: "paid", label: "Paid" },
  { value: "open", label: "Open" },
  { value: "void", label: "Void" },
];

const ORDER_FILTERS = [
  { value: "", label: "All" },
  { value: "active", label: "In progress" },
  { value: "done", label: "Done" },
  { value: "cancelled", label: "Cancelled" },
];

/** Rows have a fixed height so a page holds exactly what fits (no scrolling). */
const ROW = { minW: 9999, h: 62 };

const time = (iso: string | null) => (iso ? new Date(iso).toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" }) : "");

/** A business day of bills and orders, for cashiers, waiters and kitchen staff. */
export default function StaffHistory({ branchId }: { branchId: number }) {
  const [role, setRole] = useState<string | null>(null);
  const [tab, setTab] = useState<Tab | null>(null);
  const [date, setDate] = useState<string | null>(null);
  const [status, setStatus] = useState("");
  const [search, setSearch] = useState("");
  const [query, setQuery] = useState("");
  const [page, setPage] = useState(0);
  const [bills, setBills] = useState<HistoryBills | null>(null);
  const [orders, setOrders] = useState<HistoryOrders | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [signedOut, setSignedOut] = useState(false);
  const [openBill, setOpenBill] = useState<HistoryBill | null>(null);
  const [openOrder, setOpenOrder] = useState<HistoryOrder | null>(null);
  const [bodyRef, size] = useSize<HTMLDivElement>();
  const perPage = fit(size, ROW, 0).perPage;

  useEffect(() => {
    const r = loadSession()?.branches.find((b) => b.id === branchId)?.role ?? null;
    // eslint-disable-next-line react-hooks/set-state-in-effect -- storage is only readable after mount
    setRole(r);
    setTab(r && CASHIER_ROLES.includes(r) ? "bills" : "orders");
  }, [branchId]);

  // Search as you type, without a request per key.
  useEffect(() => {
    const id = window.setTimeout(() => setQuery(search.trim()), 300);
    return () => window.clearTimeout(id);
  }, [search]);

  const load = useCallback(async () => {
    if (!tab || size.h === 0) return;
    const params = new URLSearchParams({ page: String(page + 1), per_page: String(perPage) });
    if (date) params.set("date", date);
    if (status) params.set("status", status);
    if (query) params.set("q", query);
    try {
      if (tab === "bills") setBills(await staffApi<HistoryBills>(`branches/${branchId}/history/bills?${params}`));
      else setOrders(await staffApi<HistoryOrders>(`branches/${branchId}/history/orders?${params}`));
      setError(null);
    } catch (e) {
      if (e instanceof SignedOut) setSignedOut(true);
      else setError(e instanceof Error ? e.message : "Can't load the history.");
    }
  }, [tab, size.h, page, perPage, date, status, query, branchId]);

  useEffect(() => {
    const first = window.setTimeout(() => void load(), 0);
    // Today keeps changing: refresh now and then.
    const poll = window.setInterval(() => void load(), 30_000);
    return () => {
      window.clearTimeout(first);
      window.clearInterval(poll);
    };
  }, [load]);

  if (signedOut) return <SignedOutScreen />;

  const data = tab === "bills" ? bills : orders;
  const today = data?.today ?? null;
  const shownDate = date ?? today;
  // Cashiers and others: today and yesterday. Owners and managers: any day.
  const minDate = data && !data.any_day && today ? shift(today, -1) : undefined;
  const money = (minor: number) => formatMoney(minor, data?.currency ?? "USD");
  const pager = { page, pages: data?.pages ?? 1, setPage };
  const filters = tab === "bills" ? BILL_FILTERS : ORDER_FILTERS;

  function switchTab(next: Tab) {
    setTab(next);
    setStatus("");
    setSearch("");
    setQuery("");
    setPage(0);
  }

  const chip = (active: boolean) =>
    `shrink-0 rounded-full px-3 py-1.5 text-sm font-semibold transition ${active ? "bg-[var(--fg)] text-[var(--surface)]" : "bg-[var(--chip)] text-[var(--muted)] hover:text-[var(--fg)]"}`;

  return (
    <main className="flex h-dvh flex-col overflow-hidden">
      <header className="shrink-0 border-b border-[var(--line)] bg-[var(--surface)]/85 backdrop-blur-md">
        <div className="flex flex-wrap items-center gap-3 px-3 py-3 sm:px-4 lg:px-6">
          <BackLink />
          <span className="grid size-10 place-items-center rounded-2xl bg-[var(--chip)] text-[var(--fg)]">
            <HistoryIcon className="size-5" aria-hidden />
          </span>
          <h1 className="text-xl font-bold tracking-tight">History</h1>

          {role && CASHIER_ROLES.includes(role) && (
            <div className="flex gap-1 rounded-2xl bg-[var(--chip)] p-1 text-sm font-semibold" role="tablist" aria-label="What to show">
              <TabButton active={tab === "bills"} onClick={() => switchTab("bills")} icon={Receipt} label="Bills" />
              <TabButton active={tab === "orders"} onClick={() => switchTab("orders")} icon={ClipboardList} label="Orders" />
            </div>
          )}

          <label className="ml-auto flex h-10 items-center gap-2 rounded-2xl border border-[var(--line)] bg-[var(--surface)] px-3 text-sm font-semibold">
            <CalendarDays className="size-4 text-[var(--muted)]" aria-hidden />
            <span className="sr-only">Day</span>
            <input
              type="date"
              value={shownDate ?? ""}
              min={minDate}
              max={today ?? undefined}
              onChange={(e) => {
                setDate(e.target.value || null);
                setPage(0);
              }}
              className="bg-transparent outline-none [color-scheme:light] dark:[color-scheme:dark]"
            />
          </label>
        </div>
      </header>

      <div className="flex min-h-0 flex-1 flex-col gap-3 p-3 sm:p-4 lg:px-6">
        {error && <Alert>{error}</Alert>}

        {tab === "bills" && (
          <ul className="grid shrink-0 grid-cols-2 gap-2 md:grid-cols-4">
            <Stat icon={Wallet} label="Paid" value={bills ? money(bills.summary.paid_total) : null} />
            <Stat icon={Receipt} label="Paid bills" value={bills ? String(bills.summary.paid_count) : null} />
            <Stat icon={Banknote} label="Still open" value={bills ? String(bills.summary.open_count) : null} />
            <Stat icon={Ban} label="Void" value={bills ? String(bills.summary.void_count) : null} />
          </ul>
        )}
        {tab === "orders" && (
          <ul className="grid shrink-0 grid-cols-2 gap-2 md:grid-cols-4">
            <Stat icon={ClipboardList} label="Orders" value={orders ? String(sum(orders.summary)) : null} />
            <Stat icon={Receipt} label="Done" value={orders ? String((orders.summary.served ?? 0) + (orders.summary.completed ?? 0)) : null} />
            <Stat
              icon={Banknote}
              label="In progress"
              value={orders ? String((orders.summary.placed ?? 0) + (orders.summary.accepted ?? 0) + (orders.summary.preparing ?? 0) + (orders.summary.ready ?? 0)) : null}
            />
            <Stat icon={Ban} label="Cancelled" value={orders ? String(orders.summary.cancelled ?? 0) : null} />
          </ul>
        )}

        <Pane
          className="flex flex-1"
          icon={tab === "bills" ? Receipt : ClipboardList}
          tone="neutral"
          title={tab === "bills" ? "Bills" : "Orders"}
          count={data ? <Badge tone="neutral" className="tabular-nums">{data.total}</Badge> : undefined}
          search={search}
          onSearch={setSearch}
          placeholder={tab === "bills" ? "Search bill no., table or item" : "Search order no., table, item or reason"}
          toolbar={
            <div className="-mx-1 flex gap-1.5 overflow-x-auto px-1 [scrollbar-width:none]">
              {filters.map((f) => (
                <button
                  key={f.value}
                  type="button"
                  onClick={() => {
                    setStatus(f.value);
                    setPage(0);
                  }}
                  className={chip(status === f.value)}
                >
                  {f.label}
                </button>
              ))}
            </div>
          }
          bodyRef={bodyRef}
          pager={pager}
        >
          {!data ? (
            <div className="flex flex-col gap-1">
              {[0, 1, 2, 3].map((i) => (
                <div key={i} className="skeleton h-12 rounded-xl" />
              ))}
            </div>
          ) : data.rows.length === 0 ? (
            <PaneEmpty icon={query || status ? SearchX : HistoryIcon} text={query || status ? "Nothing matches." : "Nothing on this day yet."} />
          ) : tab === "bills" ? (
            <ul className="flex flex-col">
              {(data as HistoryBills).rows.map((b) => (
                <li key={b.id}>
                  <button
                    type="button"
                    onClick={() => setOpenBill(b)}
                    style={{ height: ROW.h }}
                    className="flex w-full items-center gap-3 rounded-xl border-b border-[var(--line)] px-2 text-left transition hover:bg-[var(--surface-2)]"
                  >
                    <span className="w-14 shrink-0 font-bold tabular-nums">#{b.number}</span>
                    <span className="min-w-0 flex-1">
                      <span className="block truncate font-semibold">
                        {b.table ?? "—"}
                        {b.area && <span className="font-normal text-[var(--muted)]"> · {b.area}</span>}
                      </span>
                      <span className="block truncate text-xs text-[var(--muted)]">
                        {time(b.paid_at ?? b.opened_at)}
                        {b.methods.length > 0 && <> · {b.methods.map((m) => m.toUpperCase()).join(" + ")}</>}
                        {b.refunded && <> · refund</>}
                        {b.void_reason && <> · {b.void_reason}</>}
                      </span>
                    </span>
                    <BillBadge status={b.status} />
                    <span className={`w-20 shrink-0 text-right font-bold tabular-nums ${b.status === "void" ? "text-[var(--muted)] line-through" : ""}`}>{money(b.total)}</span>
                  </button>
                </li>
              ))}
            </ul>
          ) : (
            <ul className="flex flex-col">
              {(data as HistoryOrders).rows.map((o) => (
                <li key={o.id}>
                  <button
                    type="button"
                    onClick={() => setOpenOrder(o)}
                    style={{ height: ROW.h }}
                    className="flex w-full items-center gap-3 rounded-xl border-b border-[var(--line)] px-2 text-left transition hover:bg-[var(--surface-2)]"
                  >
                    <span className="w-14 shrink-0 font-bold tabular-nums">#{o.number}</span>
                    <span className="min-w-0 flex-1">
                      <span className="block truncate font-semibold">
                        {o.table ?? "—"} <span className="font-normal text-[var(--muted)]">· {o.items.map((i) => `${i.quantity}× ${i.name.en}`).join(", ")}</span>
                      </span>
                      <span className="block truncate text-xs text-[var(--muted)]">
                        {time(o.placed_at)}
                        {o.source === "waiter" ? ` · by ${o.placed_by ?? "staff"}` : " · QR"}
                        {o.status === "cancelled" && (
                          <span className="text-[var(--danger)]">
                            {" "}
                            · {o.cancel_reason}
                            {o.cancelled_by ? ` (${o.cancelled_by})` : ""}
                          </span>
                        )}
                      </span>
                    </span>
                    <OrderBadge status={o.status} />
                    <span className={`w-20 shrink-0 text-right font-bold tabular-nums ${o.status === "cancelled" ? "text-[var(--muted)] line-through" : ""}`}>{money(o.subtotal)}</span>
                  </button>
                </li>
              ))}
            </ul>
          )}
        </Pane>
      </div>

      <footer className="flex shrink-0 items-center justify-center gap-2 border-t border-[var(--line)] py-1.5 text-xs text-[var(--muted)]">
        Made by
        <a href="https://roumdoul.com/" target="_blank" rel="noopener noreferrer" className="flex items-center gap-1.5 font-bold text-[var(--rose-strong)] hover:underline">
          <Image src={logo} alt="" className="h-4 w-auto" sizes="16px" />
          Roumdoul
        </a>
      </footer>

      {openBill && <BillHistorySheet billId={openBill.id} printing={bills?.printing !== false} onClose={() => setOpenBill(null)} />}
      {openOrder && <OrderSheet order={openOrder} money={money} onClose={() => setOpenOrder(null)} />}
    </main>
  );
}

function shift(day: string, days: number): string {
  const d = new Date(`${day}T12:00:00`);
  d.setDate(d.getDate() + days);
  return d.toISOString().slice(0, 10);
}

function sum(summary: Record<string, number | undefined>): number {
  return Object.values(summary).reduce<number>((n, v) => n + (v ?? 0), 0);
}

function TabButton({ active, onClick, icon: Icon, label }: { active: boolean; onClick: () => void; icon: LucideIcon; label: string }) {
  return (
    <button
      type="button"
      role="tab"
      aria-selected={active}
      onClick={onClick}
      className={`flex items-center gap-1.5 rounded-xl px-3 py-1.5 transition ${active ? "bg-[var(--surface)] text-[var(--fg)] shadow-soft" : "text-[var(--muted)] hover:text-[var(--fg)]"}`}
    >
      <Icon className="size-4" aria-hidden />
      {label}
    </button>
  );
}

function Stat({ icon: Icon, label, value }: { icon: LucideIcon; label: string; value: string | null }) {
  return (
    <li className="flex items-center gap-3 rounded-2xl bg-[var(--surface)] p-3 shadow-soft ring-1 ring-[var(--line)]">
      <span className="grid size-9 shrink-0 place-items-center rounded-xl bg-[var(--chip)] text-[var(--muted)]">
        <Icon className="size-4" aria-hidden />
      </span>
      <span className="min-w-0">
        <span className="block truncate text-xs font-semibold tracking-wide text-[var(--muted)] uppercase">{label}</span>
        {value === null ? <span className="skeleton mt-1 block h-6 w-16 rounded" /> : <span className="block truncate text-lg font-bold tabular-nums">{value}</span>}
      </span>
    </li>
  );
}

function BillBadge({ status }: { status: HistoryBill["status"] }) {
  return status === "paid" ? <Badge tone="solid">Paid</Badge> : status === "void" ? <Badge tone="danger">Void</Badge> : <Badge tone="warn">Open</Badge>;
}

function OrderBadge({ status }: { status: HistoryOrder["status"] }) {
  if (status === "cancelled") return <Badge tone="danger">Cancelled</Badge>;
  if (status === "served" || status === "completed") return <Badge tone="brand">Done</Badge>;
  if (status === "preparing") return <Badge tone="warn">Preparing</Badge>;
  return <Badge tone="neutral">New</Badge>;
}

/** Read-only bill: orders, discounts, payments, and a reprint. Changes stay on the Cashier screen. */
function BillHistorySheet({ billId, printing, onClose }: { billId: number; printing: boolean; onClose: () => void }) {
  const [bill, setBill] = useState<BillDetail | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    let alive = true;
    staffApi<BillDetail>(`bills/${billId}`)
      .then((b) => alive && setBill(b))
      .catch((e) => alive && setError(e instanceof Error ? e.message : "Can't open the bill."));
    return () => {
      alive = false;
    };
  }, [billId]);

  const money = (minor: number) => formatMoney(minor, bill?.currency ?? "USD");

  return (
    <Sheet onClose={onClose} label="Bill" size="lg">
      <div className="flex items-center gap-3 sm:pr-10">
        <span className="grid size-11 shrink-0 place-items-center rounded-2xl bg-[var(--brand-soft)] text-[var(--brand)]">
          <Receipt className="size-5" aria-hidden />
        </span>
        <div className="min-w-0 flex-1">
          <h2 className="text-xl font-bold tracking-tight">{bill ? `Bill #${bill.number} · ${bill.table ?? "—"}` : "Bill"}</h2>
          {bill && (
            <p className="flex flex-wrap items-center gap-2 text-sm text-[var(--muted)]">
              {time(bill.opened_at)}
              {bill.paid_at && ` → paid ${time(bill.paid_at)}`}
              <BillBadge status={bill.status} />
            </p>
          )}
        </div>
        <button type="button" onClick={onClose} aria-label="Close" className="grid size-9 place-items-center rounded-full bg-[var(--chip)] text-[var(--muted)] sm:hidden">
          <X className="size-4" aria-hidden />
        </button>
      </div>

      {error && <Alert>{error}</Alert>}
      {!bill && !error && <div className="skeleton h-48 rounded-2xl" />}

      {bill && (
        <div className="grid items-start gap-4 md:grid-cols-2">
          <section className="flex min-w-0 flex-col gap-2">
            <h3 className="text-xs font-bold tracking-wide text-[var(--muted)] uppercase">Orders</h3>
            {bill.orders.map((o) => (
              <div key={o.id} className={`rounded-2xl border border-[var(--line)] bg-[var(--surface-2)] p-3 text-sm ${o.counts ? "" : "opacity-60"}`}>
                <p className="flex justify-between gap-2 font-semibold">
                  <span>
                    Order #{o.number} · {time(o.placed_at)}
                  </span>
                  {o.counts ? <span className="text-[var(--muted)] capitalize">{o.status}</span> : <span className="text-[var(--danger)]">Cancelled: {o.cancel_reason}</span>}
                </p>
                <ul className="mt-1.5 flex flex-col gap-0.5">
                  {o.items.map((i, k) => (
                    <li key={k} className={`flex justify-between gap-3 ${o.counts ? "" : "line-through"}`}>
                      <span className="min-w-0">
                        {i.kind === "part" ? <span className="pl-4 text-[var(--muted)]">↳ </span> : `${i.quantity}× `}
                        {i.name.en}
                        {i.options.length > 0 && <span className="text-[var(--muted)]"> · {i.options.map((x) => x.en).join(", ")}</span>}
                      </span>
                      <span className="shrink-0 tabular-nums">{i.kind === "part" ? "" : money(i.line_total)}</span>
                    </li>
                  ))}
                </ul>
              </div>
            ))}
          </section>

          <section className="flex min-w-0 flex-col gap-3">
            <dl className="flex flex-col gap-1 rounded-2xl bg-[var(--surface-2)] p-3.5 text-sm tabular-nums ring-1 ring-[var(--line)]">
              <Line label="Subtotal" value={money(bill.subtotal)} />
              {bill.adjustments.map((a) => (
                <Line key={a.id} label={`Discount · ${a.reason}${a.approved_by ? ` (${a.approved_by})` : ""}`} value={`−${money(a.amount)}`} />
              ))}
              {bill.service_charge > 0 && <Line label={`Service ${bill.service_charge_bp / 100}%`} value={money(bill.service_charge)} />}
              {bill.vat > 0 && <Line label={`VAT ${bill.vat_bp / 100}%`} value={money(bill.vat)} />}
              <Line label="Total" value={money(bill.total)} strong />
              {bill.paid_total > 0 && <Line label="Paid" value={money(bill.paid_total)} />}
              {bill.status === "open" && bill.remaining > 0 && <Line label="Left to pay" value={money(bill.remaining)} strong />}
            </dl>

            {bill.void_reason && (
              <p className="flex items-center gap-2 rounded-2xl bg-[var(--danger-bg)] px-3.5 py-2.5 text-sm font-medium text-[var(--danger)]">
                <Ban className="size-4 shrink-0" aria-hidden />
                Void: {bill.void_reason}
              </p>
            )}

            {bill.payments.length > 0 && (
              <ul className="flex flex-col gap-1.5 text-sm">
                {bill.payments.map((p) => (
                  <li key={p.id} className={`flex items-center gap-2 rounded-xl border border-[var(--line)] px-3 py-2 ${p.status === "refunded" ? "opacity-70" : ""}`}>
                    {p.status === "refunded" ? <Undo2 className="size-4 text-[var(--danger)]" aria-hidden /> : <Wallet className="size-4 text-[var(--muted)]" aria-hidden />}
                    <span className="min-w-0 flex-1 truncate">
                      <strong className="uppercase">{p.method}</strong> {money(p.amount)} · {time(p.paid_at)}
                      {p.received_by && <span className="text-[var(--muted)]"> · {p.received_by}</span>}
                      {p.status === "refunded" && <span className="text-[var(--danger)]"> · refunded: {p.refund_reason}</span>}
                    </span>
                  </li>
                ))}
              </ul>
            )}

            {printing && bill.status !== "void" && (
              <Button tone="dark" icon={Printer} onClick={() => window.open(receiptUrl(bill.id), "_blank", "width=420,height=700")}>
                {bill.status === "paid" ? "Print receipt again" : "Print bill"}
              </Button>
            )}
          </section>
        </div>
      )}
    </Sheet>
  );
}

function OrderSheet({ order, money, onClose }: { order: HistoryOrder; money: (minor: number) => string; onClose: () => void }) {
  return (
    <Sheet onClose={onClose} label={`Order ${order.number}`}>
      <div className="flex items-center gap-3 sm:pr-10">
        <div className="min-w-0 flex-1">
          <h2 className="text-xl font-bold tracking-tight">
            Order #{order.number} · {order.table ?? "—"}
          </h2>
          <p className="flex flex-wrap items-center gap-2 text-sm text-[var(--muted)]">
            {time(order.placed_at)} · {order.source === "waiter" ? `by ${order.placed_by ?? "staff"}` : "from the QR menu"}
            <OrderBadge status={order.status} />
          </p>
        </div>
        <button type="button" onClick={onClose} aria-label="Close" className="grid size-9 place-items-center rounded-full bg-[var(--chip)] text-[var(--muted)] sm:hidden">
          <X className="size-4" aria-hidden />
        </button>
      </div>

      {order.status === "cancelled" && (
        <p className="flex items-start gap-2 rounded-2xl bg-[var(--danger-bg)] px-3.5 py-2.5 text-sm font-medium text-[var(--danger)]">
          <Ban className="mt-0.5 size-4 shrink-0" aria-hidden />
          <span>
            Cancelled {time(order.cancelled_at)}
            {order.cancelled_by && ` by ${order.cancelled_by}`}: {order.cancel_reason}
          </span>
        </p>
      )}

      <ul className="flex flex-col divide-y divide-[var(--line)] text-sm">
        {order.items.map((i, k) => (
          <li key={k} className="flex justify-between gap-3 py-2">
            <span className="min-w-0">
              <span className="font-semibold">
                {i.kind === "part" ? <span className="pl-4 font-normal text-[var(--muted)]">↳ </span> : `${i.quantity}× `}
                {i.name.en}
              </span>
              {i.name.km && <span className="text-[var(--muted)]"> · {i.name.km}</span>}
              {i.options.length > 0 && <span className="block text-[var(--muted)]">{i.options.map((x) => x.en).join(", ")}</span>}
              {i.note && (
                <span className="flex items-center gap-1 text-[var(--warn)]">
                  <StickyNote className="size-3.5" aria-hidden />
                  {i.note}
                </span>
              )}
            </span>
            <span className="shrink-0 tabular-nums">{i.kind === "part" ? "" : money(i.line_total)}</span>
          </li>
        ))}
      </ul>
      {order.note && (
        <p className="flex items-start gap-2 rounded-xl bg-[var(--warn-bg)] px-3 py-2 text-sm text-[var(--warn)]">
          <StickyNote className="mt-0.5 size-4 shrink-0" aria-hidden />
          {order.note}
        </p>
      )}
      <p className="flex justify-between text-base font-bold">
        <span>Total</span>
        <span className="tabular-nums">{money(order.subtotal)}</span>
      </p>
    </Sheet>
  );
}

function Line({ label, value, strong }: { label: string; value: string; strong?: boolean }) {
  return (
    <div className={`flex justify-between gap-3 ${strong ? "text-base font-bold" : ""}`}>
      <dt className="min-w-0 truncate text-[var(--muted)]">{label}</dt>
      <dd className="shrink-0 font-semibold">{value}</dd>
    </div>
  );
}
