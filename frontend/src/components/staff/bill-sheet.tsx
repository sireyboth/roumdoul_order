"use client";

import { useCallback, useEffect, useState } from "react";
import {
  Ban,
  Banknote,
  ChefHat,
  CreditCard,
  Percent,
  Play,
  Printer,
  QrCode,
  Receipt,
  StickyNote,
  Undo2,
  Wallet,
  X,
  type LucideIcon,
} from "lucide-react";
import { receiptUrl, staffApi, unfinishedOrders, unfinishedText, type BillDetail } from "@/lib/staff";
import { newKey } from "@/lib/table-api";
import { formatMoney } from "@/lib/money";
import Sheet from "../sheet";
import PayPanel from "./pay-panel";
import PinForm from "./pin-form";
import CancelOrderForm from "./cancel-order-form";
import { Alert, Badge, Button, SuccessMark } from "../ui";

type Panel = "pay" | "discount" | "void" | { refund: number } | { removeDiscount: number } | { cancelOrder: number };

const METHOD_ICONS: Record<string, LucideIcon> = { cash: Banknote, khqr: QrCode, card: CreditCard };

/**
 * One table's bill: orders, totals, discounts, payments, print, void and refund.
 * Used by the Cashier screen and by "Take payment" on New order (counter sales).
 */
export default function BillSheet({
  sessionId,
  tableName,
  counter = false,
  shiftOpen,
  printing,
  onStartShift,
  onChanged,
  onClose,
}: {
  sessionId: number;
  tableName: string;
  /** The counter "Sale" table: titled "Sale", not "Table Sale". */
  counter?: boolean;
  shiftOpen: boolean;
  /** The plan includes printing. */
  printing: boolean;
  onStartShift: () => void;
  onChanged: () => Promise<void>;
  onClose: () => void;
}) {
  const [bill, setBill] = useState<BillDetail | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [panel, setPanel] = useState<Panel>("pay");
  const [lastChange, setLastChange] = useState<{ amount: number; currency: "USD" | "KHR" } | null>(null);

  // Opening the bill is safe to repeat: the server returns the same bill with fresh totals.
  const load = useCallback(async () => {
    try {
      setBill(await staffApi<BillDetail>(`sessions/${sessionId}/bill`, { method: "POST" }));
      setError(null);
    } catch (e) {
      setError(e instanceof Error ? e.message : "Can't open the bill.");
    }
  }, [sessionId]);

  const reload = useCallback(async () => {
    if (!bill) return;
    try {
      setBill(await staffApi<BillDetail>(`bills/${bill.id}`));
    } catch {
      /* keep what is on screen; the next refresh tries again */
    }
  }, [bill]);

  useEffect(() => {
    const first = window.setTimeout(() => void load(), 0);
    return () => window.clearTimeout(first);
  }, [load]);

  // New orders can still arrive while the bill is open.
  useEffect(() => {
    if (!bill || bill.status !== "open") return;
    const id = window.setInterval(() => void reload(), 5000);
    return () => window.clearInterval(id);
  }, [bill, reload]);

  async function send(path: string, body: unknown): Promise<void> {
    const next = await staffApi<BillDetail | { bill: BillDetail }>(path, { method: "POST", body });
    setBill("bill" in next ? next.bill : next);
    setPanel("pay");
    await onChanged();
  }

  const money = (minor: number) => formatMoney(minor, bill?.currency ?? "USD");
  const riel = (khr: number) => formatMoney(khr, "KHR");

  return (
    <Sheet onClose={onClose} label={`Bill for ${tableName}`} size="lg">
      <div className="flex items-center gap-3 sm:pr-10">
        <span className="grid size-12 shrink-0 place-items-center rounded-2xl bg-[var(--brand-soft)] text-[var(--brand)]">
          <Receipt className="size-6" aria-hidden />
        </span>
        <div className="min-w-0 flex-1">
          <h2 className="text-xl font-bold tracking-tight">{counter ? tableName : `Table ${tableName}`}</h2>
          {bill ? (
            <p className="flex flex-wrap items-center gap-2 text-sm text-[var(--muted)]">
              Bill #{bill.number}
              {bill.area ? ` · ${bill.area}` : ""}
              {bill.status === "paid" && <Badge tone="solid">Paid</Badge>}
              {bill.status === "void" && <Badge tone="danger">Void</Badge>}
            </p>
          ) : (
            !error && <span className="skeleton mt-1 block h-4 w-28 rounded" />
          )}
        </div>
        <button type="button" onClick={onClose} aria-label="Close" className="grid size-9 place-items-center rounded-full bg-[var(--chip)] text-[var(--muted)] sm:hidden">
          <X className="size-4" aria-hidden />
        </button>
      </div>

      {error && <Alert>{error}</Alert>}
      {!bill && !error && (
        <div className="grid gap-4 md:grid-cols-2">
          <div className="flex flex-col gap-2">
            <div className="skeleton h-24 rounded-2xl" />
            <div className="skeleton h-24 rounded-2xl" />
          </div>
          <div className="flex flex-col gap-2">
            <div className="skeleton h-32 rounded-2xl" />
            <div className="skeleton h-14 rounded-2xl" />
          </div>
        </div>
      )}

      {bill && (
        <div className="grid items-start gap-5 md:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
          {/* Left: what was ordered and what was paid. */}
          <div className="flex min-w-0 flex-col gap-4">
            <section className="flex flex-col gap-2">
              <h3 className="text-xs font-bold tracking-wide text-[var(--muted)] uppercase">Orders</h3>
              {bill.orders.map((order, i) => (
                <div
                  key={order.id}
                  style={{ "--i": i } as React.CSSProperties}
                  className={`anim-fade-up rounded-2xl border border-[var(--line)] bg-[var(--surface-2)] p-3.5 ${order.counts ? "" : "opacity-55"}`}
                >
                  <p className="flex items-center justify-between gap-2 text-sm font-semibold">
                    <span>
                      Order #{order.number}
                      {order.source === "waiter" ? <span className="font-normal text-[var(--muted)]"> · by {order.placed_by ?? "staff"}</span> : ""}
                    </span>
                    {order.counts ? (
                      <span className="flex items-center gap-1.5">
                        {/* Made at the counter (skipped the screens): can still be cancelled until money is taken. */}
                        {order.can_cancel && bill.status === "open" && bill.paid_total === 0 && (
                          <button
                            type="button"
                            onClick={() => setPanel({ cancelOrder: order.id })}
                            className="rounded-full px-2 py-0.5 text-xs font-semibold text-[var(--danger)] transition hover:bg-[var(--danger-bg)]"
                          >
                            Cancel
                          </button>
                        )}
                        <Badge tone="neutral" className="capitalize">{order.skips_screens && order.status === "served" ? "At counter" : order.status}</Badge>
                      </span>
                    ) : (
                      <span className="text-xs text-[var(--danger)]">Cancelled: {order.cancel_reason ?? ""}</span>
                    )}
                  </p>
                  <ul className="mt-2 flex flex-col gap-1 text-sm">
                    {order.items.map((item, j) =>
                      item.kind === "part" ? (
                        // A part of the set above: its price is in the set.
                        <li key={j} className={`pl-6 text-[var(--muted)] ${order.counts ? "" : "line-through"}`}>
                          ↳ {item.name.en}
                          {item.options.length > 0 && <span> · {item.options.map((o) => o.en).join(", ")}</span>}
                        </li>
                      ) : (
                      <li key={j} className={`flex justify-between gap-3 ${order.counts ? "" : "line-through"}`}>
                        <span className="min-w-0">
                          <span className="font-semibold tabular-nums">{item.quantity}×</span> {item.name.en}
                          {item.options.length > 0 && <span className="text-[var(--muted)]"> · {item.options.map((o) => o.en).join(", ")}</span>}
                          {item.note && (
                            <span className="ml-1 inline-flex items-center gap-1 text-[var(--muted)]">
                              <StickyNote className="size-3" aria-hidden />
                              {item.note}
                            </span>
                          )}
                        </span>
                        <span className="shrink-0 tabular-nums">{money(item.line_total ?? 0)}</span>
                      </li>
                      ),
                    )}
                  </ul>
                </div>
              ))}
            </section>

            {bill.payments.length > 0 && (
              <section className="flex flex-col gap-2">
                <h3 className="text-xs font-bold tracking-wide text-[var(--muted)] uppercase">Payments</h3>
                {bill.payments.map((p) => {
                  const Icon = METHOD_ICONS[p.method] ?? Wallet;
                  return (
                    <div key={p.id} className={`anim-fade-in flex items-center gap-3 rounded-2xl border border-[var(--line)] px-3.5 py-2.5 text-sm ${p.status === "refunded" ? "opacity-60" : ""}`}>
                      <span className="grid size-9 shrink-0 place-items-center rounded-xl bg-[var(--chip)] text-[var(--muted)]">
                        <Icon className="size-4" aria-hidden />
                      </span>
                      <span className="min-w-0 flex-1">
                        <strong className="uppercase">{p.method}</strong> <span className="font-semibold tabular-nums">{money(p.amount)}</span>
                        {p.tendered_amount !== null && p.tendered_currency && (
                          <span className="text-[var(--muted)]"> · given {formatMoney(p.tendered_amount, p.tendered_currency)}</span>
                        )}
                        {p.change_amount > 0 && p.change_currency && <span className="text-[var(--muted)]"> · change {formatMoney(p.change_amount, p.change_currency)}</span>}
                        {p.reference && <span className="text-[var(--muted)]"> · ref {p.reference}</span>}
                        {p.status === "refunded" && <span className="text-[var(--danger)]"> · refunded: {p.refund_reason}</span>}
                      </span>
                      {p.status === "confirmed" && bill.status !== "void" && (
                        <Button size="sm" tone="ghost" icon={Undo2} onClick={() => setPanel({ refund: p.id })} className="text-[var(--danger)]">
                          Refund
                        </Button>
                      )}
                    </div>
                  );
                })}
              </section>
            )}
          </div>

          {/* Right: totals and taking payment. */}
          <div className="flex min-w-0 flex-col gap-4 md:sticky md:top-0">
            {bill.status === "paid" && (
              <div className="anim-scale-in flex flex-col items-center gap-2 rounded-3xl bg-[var(--brand-soft)] p-5 text-center">
                <SuccessMark className="size-16" />
                <p className="text-2xl font-bold text-[var(--brand-strong)]">Paid</p>
                {lastChange && lastChange.amount > 0 && (
                  <p className="text-lg">
                    Give change: <strong className="tabular-nums">{formatMoney(lastChange.amount, lastChange.currency)}</strong>
                  </p>
                )}
              </div>
            )}
            {bill.status === "void" && (
              <p className="flex items-center gap-2 rounded-2xl bg-[var(--danger-bg)] px-4 py-3 font-medium text-[var(--danger)]">
                <Ban className="size-5 shrink-0" aria-hidden />
                Void: {bill.void_reason}
              </p>
            )}

            <dl className="flex flex-col gap-1.5 rounded-3xl bg-[var(--surface-2)] p-4 tabular-nums ring-1 ring-[var(--line)]">
              <Line label="Subtotal" value={money(bill.subtotal)} />
              {bill.adjustments.map((a) => (
                <Line
                  key={a.id}
                  label={`Discount ${a.type === "percent" ? `${a.value / 100}%` : ""} · ${a.reason}`}
                  value={`−${money(a.amount)}`}
                  action={bill.status === "open" ? { label: "Remove", onClick: () => setPanel({ removeDiscount: a.id }) } : undefined}
                />
              ))}
              {bill.service_charge > 0 && <Line label={`Service charge ${bill.service_charge_bp / 100}%`} value={money(bill.service_charge)} />}
              {bill.vat > 0 && <Line label={`VAT ${bill.vat_bp / 100}%`} value={money(bill.vat)} />}
              <div className="my-1 border-t border-dashed border-[var(--line)]" />
              <Line label="Total" value={money(bill.total)} strong />
              {bill.currency === "USD" && <Line label="Total in riel" value={riel(bill.total_khr)} muted />}
              {bill.prices_include_vat && bill.vat_included > 0 && <Line label={`Includes VAT ${bill.vat_bp / 100}%`} value={money(bill.vat_included)} muted />}
              {bill.paid_total > 0 && <Line label="Paid" value={money(bill.paid_total)} />}
              {bill.status === "open" && (
                <div className="mt-2 flex items-center justify-between gap-3 rounded-2xl bg-[var(--fg)] px-4 py-3 text-[var(--surface)]">
                  <span className="font-semibold">Left to pay</span>
                  <span className="text-right">
                    <span key={bill.remaining} className="anim-fade-in block text-3xl font-bold">{money(bill.remaining)}</span>
                    {bill.currency === "USD" && <span className="text-sm opacity-70">{riel(bill.remaining_khr)}</span>}
                  </span>
                </div>
              )}
            </dl>

            {printing && bill.status !== "void" && (
              <Button
                tone={bill.status === "paid" ? "dark" : "neutral"}
                icon={Printer}
                onClick={() => window.open(receiptUrl(bill.id), "_blank", "width=420,height=700")}
              >
                {bill.status === "paid" ? "Print receipt" : "Print bill for the table"}
              </Button>
            )}

            {bill.status === "open" && (
              <>
                {bill.remaining > 0 && unfinishedOrders(bill).length > 0 && (
                  <p role="alert" className="flex items-start gap-2 rounded-2xl bg-[var(--warn-bg)] px-4 py-3 text-sm font-semibold text-[var(--warn)]">
                    <ChefHat className="mt-0.5 size-4 shrink-0" aria-hidden />
                    <span>{unfinishedText(unfinishedOrders(bill))} You can still take payment.</span>
                  </p>
                )}
                {panel === "pay" && bill.remaining > 0 && !shiftOpen && (
                  <Button
                    tone="danger"
                    size="lg"
                    icon={Play}
                    onClick={() => {
                      onClose();
                      onStartShift();
                    }}
                  >
                    Start a shift to take payment
                  </Button>
                )}

                {panel === "pay" && bill.remaining > 0 && shiftOpen && (
                  <PayPanel
                    bill={bill}
                    onPay={async (body) => {
                      const res = await staffApi<{ payment: { change_amount: number; change_currency: "USD" | "KHR" | null }; bill: BillDetail }>(
                        `bills/${bill.id}/payments`,
                        { method: "POST", body: { ...body, idempotency_key: body.idempotency_key ?? newKey() } },
                      );
                      setLastChange(res.payment.change_currency ? { amount: res.payment.change_amount, currency: res.payment.change_currency } : null);
                      setBill(res.bill);
                      await onChanged();
                    }}
                  />
                )}

                {panel === "discount" && (
                  <PinForm
                    title="Add a discount"
                    submitLabel="Apply discount"
                    withDiscount
                    currency={bill.currency}
                    onCancel={() => setPanel("pay")}
                    onSubmit={(f) => send(`bills/${bill.id}/discounts`, { type: f.type, value: f.value, reason: f.reason, pin: f.pin })}
                  />
                )}

                {panel === "void" && (
                  <PinForm
                    title="Void this bill"
                    note="Use this when nothing will be paid (customer left, opened by mistake). The table becomes free."
                    submitLabel="Void bill"
                    danger
                    onCancel={() => setPanel("pay")}
                    onSubmit={(f) => send(`bills/${bill.id}/void`, { reason: f.reason, pin: f.pin })}
                  />
                )}

                {typeof panel === "object" && "cancelOrder" in panel && (
                  <CancelOrderForm
                    orderId={panel.cancelOrder}
                    orderNumber={bill.orders.find((o) => o.id === panel.cancelOrder)?.number ?? 0}
                    onCancel={() => setPanel("pay")}
                    onDone={async () => {
                      setPanel("pay");
                      await load();
                      await onChanged();
                    }}
                  />
                )}

                {typeof panel === "object" && "removeDiscount" in panel && (
                  <PinForm
                    title="Remove this discount"
                    submitLabel="Remove discount"
                    noReason
                    onCancel={() => setPanel("pay")}
                    onSubmit={(f) => send(`bills/${bill.id}/discounts/${panel.removeDiscount}/remove`, { pin: f.pin })}
                  />
                )}

                {panel === "pay" && (
                  <div className="grid grid-cols-2 gap-2">
                    <Button tone="neutral" icon={Percent} onClick={() => setPanel("discount")}>
                      Discount
                    </Button>
                    <Button tone="neutral" icon={Ban} onClick={() => setPanel("void")} className="text-[var(--danger)]">
                      Void bill
                    </Button>
                  </div>
                )}
              </>
            )}

            {typeof panel === "object" && "refund" in panel && (
              <PinForm
                title="Refund this payment"
                note="The money goes back to the customer. A manager must approve."
                submitLabel="Refund"
                danger
                onCancel={() => setPanel("pay")}
                onSubmit={(f) => send(`payments/${panel.refund}/refund`, { reason: f.reason, pin: f.pin })}
              />
            )}
          </div>
        </div>
      )}
    </Sheet>
  );
}

function Line({ label, value, strong, muted, action }: { label: string; value: string; strong?: boolean; muted?: boolean; action?: { label: string; onClick: () => void } }) {
  return (
    <div className={`flex items-baseline justify-between gap-3 ${strong ? "text-lg font-bold" : muted ? "text-sm text-[var(--muted)]" : ""}`}>
      <dt className="min-w-0 truncate">
        {label}
        {action && (
          <button type="button" onClick={action.onClick} className="ml-2 rounded-full px-2 py-0.5 text-xs font-semibold text-[var(--danger)] transition hover:bg-[var(--danger-bg)]">
            {action.label}
          </button>
        )}
      </dt>
      <dd className="shrink-0">{value}</dd>
    </div>
  );
}
