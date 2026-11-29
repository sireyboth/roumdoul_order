"use client";

import Link from "next/link";
import { useCallback, useEffect, useMemo, useState } from "react";
import { Armchair, Banknote, ChefHat, CreditCard, Percent, Printer, QrCode, Receipt, SearchX, StickyNote, X } from "lucide-react";
import { receiptUrl, staffApi, unfinishedOrders, unfinishedText, type BillDetail } from "@/lib/staff";
import type { Lang } from "@/lib/types";
import { newKey } from "@/lib/table-api";
import { formatMoney } from "@/lib/money";
import { pick, t } from "@/lib/i18n";
import Sheet from "../../sheet";
import PayPanel, { type Method } from "../pay-panel";
import PinForm from "../pin-form";
import CancelOrderForm from "../cancel-order-form";
import { Alert, Badge, Button, SuccessMark } from "../../ui";
import { Pane, PaneEmpty, fit, matches, usePaged, useSize } from "./pane";

/** One bill line: fixed height so the pane can page exactly what fits. */
const LINE = { minW: 9999, h: 46 };

const METHODS: { value: Method; label: string; icon: typeof Banknote }[] = [
  { value: "cash", label: "Cash", icon: Banknote },
  { value: "khqr", label: "KHQR", icon: QrCode },
  { value: "card", label: "Card", icon: CreditCard },
];

/**
 * Quarter 4: the bill of the chosen table and taking payment. The pay form opens in a pop-up,
 * so the quarter itself never needs scrolling.
 * Voids and refunds stay on the Cashier screen. Orders made at the counter (they skipped the
 * Kitchen/Bar screens) can be cancelled here while nothing is paid.
 */
export default function CashierPane({
  branchId,
  table,
  sessionId,
  shiftOpen,
  printing,
  lang,
  reloadKey,
  onChanged,
  className,
}: {
  branchId: number;
  table: { id: number; name: string };
  /** The table's open visit, or null when nobody is seated. */
  sessionId: number | null;
  shiftOpen: boolean | null;
  printing: boolean;
  lang: Lang;
  /** Changes whenever the board or tables reload, so the bill follows new orders. */
  reloadKey: string;
  onChanged: () => Promise<void>;
  className?: string;
}) {
  // Keep the last visit after payment closes it, so "Paid · give change" stays on screen.
  const [shownSession, setShownSession] = useState(sessionId);
  if (sessionId !== null && sessionId !== shownSession) setShownSession(sessionId);

  const [bill, setBill] = useState<BillDetail | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [search, setSearch] = useState("");
  const [paying, setPaying] = useState<Method | null>(null);
  // Discount pop-up: add one, or remove one (by id). Both need a manager PIN.
  const [discount, setDiscount] = useState<"add" | number | null>(null);
  const [change, setChange] = useState<{ amount: number; currency: "USD" | "KHR" } | null>(null);
  // Counter order whose "Cancel order" pop-up is open.
  const [cancelling, setCancelling] = useState<{ id: number; number: number } | null>(null);

  // Opening is safe to repeat: the server returns the same bill with fresh totals.
  const load = useCallback(async () => {
    if (shownSession === null) return;
    try {
      setBill(await staffApi<BillDetail>(`sessions/${shownSession}/bill`, { method: "POST" }));
      setError(null);
    } catch (e) {
      setError(e instanceof Error ? e.message : "Can't open the bill.");
    }
  }, [shownSession]);

  const open = bill?.status === "open";
  useEffect(() => {
    if (shownSession === null || (bill && !open && bill.session_id === shownSession)) return;
    const id = window.setTimeout(() => void load(), 0);
    return () => window.clearTimeout(id);
    // reloadKey: follow new orders and status changes from the board.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [load, reloadKey, shownSession]);

  const lines = useMemo(
    () =>
      (bill?.orders ?? [])
        .flatMap((order) => order.items.map((item, i) => ({ key: `${order.id}-${i}`, order, item, first: i === 0 })))
        .filter(({ order, item }) => matches(search, [`#${order.number}`, order.number, item.name.en, item.name.km, item.note, order.status])),
    [bill, search],
  );
  const [bodyRef, size] = useSize<HTMLDivElement>();
  const paged = usePaged(lines, fit(size, LINE, 0).perPage);

  const money = (minor: number) => formatMoney(minor, bill?.currency ?? "USD");
  // Paying first is fine (cafés), but the leader should know the food or drink is not out yet.
  const cooking = bill && bill.status === "open" ? unfinishedOrders(bill) : [];
  const cookingNote = cooking.length > 0 && (
    <p role="alert" className="flex shrink-0 items-start gap-1.5 rounded-xl bg-[var(--warn-bg)] px-3 py-2 text-xs font-semibold text-[var(--warn)]">
      <ChefHat className="mt-px size-4 shrink-0" aria-hidden />
      <span>{unfinishedText(cooking)} You can still take payment.</span>
    </p>
  );

  async function pay(body: Parameters<React.ComponentProps<typeof PayPanel>["onPay"]>[0]) {
    if (!bill) return;
    const res = await staffApi<{ payment: { change_amount: number; change_currency: "USD" | "KHR" | null }; bill: BillDetail }>(`bills/${bill.id}/payments`, {
      method: "POST",
      body: { ...body, idempotency_key: body.idempotency_key ?? newKey() },
    });
    setChange(res.payment.change_currency ? { amount: res.payment.change_amount, currency: res.payment.change_currency } : null);
    setBill(res.bill);
    // Fully paid: close the pop-up and show "Paid · give change" in the quarter. Part paid: stay for the rest.
    if (res.bill.status !== "open" || res.bill.remaining <= 0) setPaying(null);
    await onChanged();
  }

  const totals = bill && (
    <div className="flex h-full min-h-0 flex-col gap-2 rounded-2xl bg-[var(--surface-2)] p-2.5 ring-1 ring-[var(--line)]">
      <dl className="flex shrink-0 flex-col gap-0.5 text-sm tabular-nums">
        <Row label="Subtotal" value={money(bill.subtotal)} />
        {bill.adjustments.map((a) => (
          <div key={a.id} className="flex items-center justify-between gap-2">
            <dt className="min-w-0 truncate text-[var(--muted)]">
              Discount {a.type === "percent" ? `${a.value / 100}% ` : ""}· {a.reason}
            </dt>
            <dd className="flex shrink-0 items-center gap-1.5 font-semibold">
              −{money(a.amount)}
              {bill.status === "open" && (
                <button type="button" onClick={() => setDiscount(a.id)} aria-label="Remove discount" title="Remove discount" className="grid size-6 place-items-center rounded-full text-[var(--danger)] transition hover:bg-[var(--danger-bg)]">
                  <X className="size-3.5" aria-hidden />
                </button>
              )}
            </dd>
          </div>
        ))}
        {bill.service_charge > 0 && <Row label={`Service ${bill.service_charge_bp / 100}%`} value={money(bill.service_charge)} />}
        {bill.vat > 0 && <Row label={`VAT ${bill.vat_bp / 100}%`} value={money(bill.vat)} />}
        {bill.paid_total > 0 && <Row label="Paid" value={money(bill.paid_total)} />}
      </dl>

      {bill.status === "paid" ? (
        <div className="anim-scale-in mt-auto flex flex-col gap-2 rounded-xl bg-[var(--brand-soft)] p-3">
          <div className="flex items-center gap-3">
            <SuccessMark className="size-10" />
            <div className="min-w-0 flex-1">
              <p className="font-bold text-[var(--brand-strong)]">Paid {money(bill.total)}</p>
              {change && change.amount > 0 ? (
                <p className="text-sm">
                  Give change: <strong className="tabular-nums">{formatMoney(change.amount, change.currency)}</strong>
                </p>
              ) : (
                <p className="text-sm text-[var(--muted)]">The table is free again.</p>
              )}
            </div>
          </div>
          {printing ? (
            <button
              type="button"
              onClick={() => window.open(receiptUrl(bill.id), "_blank", "width=420,height=700")}
              className="flex h-12 items-center justify-center gap-2 rounded-xl bg-[var(--fg)] font-bold text-[var(--surface)] transition hover:opacity-90 active:scale-[0.98]"
            >
              <Printer className="size-5" aria-hidden />
              Print receipt
            </button>
          ) : (
            <p className="text-xs text-[var(--muted)]">Printing receipts is not in your plan.</p>
          )}
        </div>
      ) : bill.status === "void" ? (
        <div className="mt-auto">
          <Alert>Void: {bill.void_reason}</Alert>
        </div>
      ) : (
        <>
          <div className="mt-auto flex shrink-0 items-center justify-between gap-3 rounded-xl bg-[var(--fg)] px-3 py-2 text-[var(--surface)]">
            <span className="text-sm font-semibold">Left to pay</span>
            <span className="text-right">
              <span className="block text-2xl leading-tight font-bold tabular-nums">{money(bill.remaining)}</span>
              {bill.currency === "USD" && <span className="text-xs opacity-70">{formatMoney(bill.remaining_khr, "KHR")}</span>}
            </span>
          </div>
          {bill.remaining > 0 && cookingNote}
          {bill.remaining > 0 && shiftOpen === false ? (
            <p className="shrink-0 rounded-xl bg-[var(--warn-bg)] px-3 py-2 text-xs font-medium text-[var(--warn)]">
              No shift is open. Start one on the{" "}
              <Link href={`/staff/cashier?branch=${branchId}`} className="underline">
                Cashier screen
              </Link>{" "}
              to take payment.
            </p>
          ) : (
            bill.remaining > 0 && (
              <div className="grid shrink-0 grid-cols-4 gap-1.5">
                {METHODS.map(({ value, label, icon: Icon }) => (
                  <button
                    key={value}
                    type="button"
                    disabled={!shiftOpen}
                    onClick={() => setPaying(value)}
                    className={`flex h-12 flex-col items-center justify-center gap-0.5 rounded-xl text-xs font-bold transition active:scale-95 disabled:opacity-45 ${
                      value === "cash" ? "bg-[var(--brand)] text-white hover:bg-[var(--brand-strong)] dark:text-[#06140f]" : "border border-[var(--line)] bg-[var(--surface)] hover:bg-[var(--chip)]"
                    }`}
                  >
                    <Icon className="size-4" aria-hidden />
                    {label}
                  </button>
                ))}
                <DiscountButton onClick={() => setDiscount("add")} />
              </div>
            )
          )}
          {/* No shift open: payment waits, but a discount can still be given. */}
          {bill.remaining > 0 && shiftOpen === false && <DiscountButton onClick={() => setDiscount("add")} />}
        </>
      )}
    </div>
  );

  return (
    <Pane
      className={className}
      icon={Banknote}
      tone="brand"
      title="Cashier"
      count={
        bill ? (
          <Badge tone={bill.status === "paid" ? "solid" : bill.status === "void" ? "danger" : "neutral"}>
            Bill #{bill.number}
            {bill.status !== "open" ? ` · ${bill.status}` : ""}
          </Badge>
        ) : undefined
      }
      tools={
        printing && bill && bill.status !== "void" ? (
          <Button size="sm" tone="neutral" icon={Printer} onClick={() => window.open(receiptUrl(bill.id), "_blank", "width=420,height=700")}>
            {bill.status === "paid" ? "Receipt" : "Bill"}
          </Button>
        ) : undefined
      }
      search={search}
      onSearch={setSearch}
      placeholder="Search order no. or item"
      bodyRef={bodyRef}
      pager={paged}
      aside={totals || undefined}
    >
      {shownSession === null ? (
        <PaneEmpty icon={Armchair} text={`Nobody at ${table.name} yet. Send an order and the bill starts here.`} />
      ) : error ? (
        <Alert>{error}</Alert>
      ) : !bill ? (
        <div className="flex flex-col">
          {[0, 1, 2].map((i) => (
            <div key={i} className="skeleton mb-1 h-10 rounded-xl" />
          ))}
        </div>
      ) : paged.rows.length === 0 ? (
        <PaneEmpty icon={search ? SearchX : Receipt} text={search ? "Nothing matches your search." : "No items on this bill yet."} />
      ) : (
        <ul className="flex flex-col text-sm">
          {paged.rows.map(({ key, order, item, first }) => (
            <li key={key} style={{ height: LINE.h }} className={`flex items-center justify-between gap-3 border-b border-[var(--line)] last:border-b-0 ${order.counts ? "" : "opacity-50"}`}>
              <span className="min-w-0">
                <span className={`block truncate ${order.counts ? "" : "line-through"}`}>
                  {item.kind === "part" ? <span className="pl-3 text-[var(--muted)]">↳ </span> : <span className="font-semibold tabular-nums">{item.quantity}× </span>}
                  {pick(item.name, lang)}
                  {item.options.length > 0 && <span className="text-[var(--muted)]"> · {item.options.map((o) => pick(o, lang)).join(", ")}</span>}
                </span>
                <span className="flex items-center gap-1 truncate text-xs text-[var(--muted)]">
                  {item.kind === "part" && item.set && <>{t("inSet", lang)}: {pick(item.set, lang)} · </>}
                  #{order.number} · <span className="capitalize">{!order.counts ? "cancelled" : order.skips_screens && order.status === "served" ? "at counter" : order.status}</span> · {order.source === "waiter" ? `by ${order.placed_by ?? "staff"}` : "QR"}
                  {item.note && (
                    <>
                      {" · "}
                      <StickyNote className="size-3 shrink-0" aria-hidden />
                      <span className="truncate">{item.note}</span>
                    </>
                  )}
                </span>
              </span>
              <span className="flex shrink-0 items-center gap-1.5">
                {/* Made at the counter: can still be cancelled until money is taken (once per order, on its first line). */}
                {first && order.can_cancel && bill.status === "open" && bill.paid_total === 0 && (
                  <button
                    type="button"
                    onClick={() => setCancelling({ id: order.id, number: order.number })}
                    className="rounded-full px-2 py-0.5 text-xs font-semibold text-[var(--danger)] transition hover:bg-[var(--danger-bg)]"
                  >
                    Cancel
                  </button>
                )}
                {item.kind === "part" ? (
                  <span className="text-[var(--muted)]">—</span>
                ) : (
                  <span className="font-semibold tabular-nums">{money(item.line_total ?? 0)}</span>
                )}
              </span>
            </li>
          ))}
        </ul>
      )}

      {discount !== null && bill && bill.status === "open" && (
        <Sheet onClose={() => setDiscount(null)} label="Discount">
          <PinForm
            title={discount === "add" ? `Discount for ${table.name} · Bill #${bill.number}` : "Remove this discount"}
            note={discount === "add" ? `Left to pay ${money(bill.remaining)}. A manager types their PIN; the reason is saved in the history.` : undefined}
            submitLabel={discount === "add" ? "Apply discount" : "Remove discount"}
            withDiscount={discount === "add"}
            noReason={discount !== "add"}
            currency={bill.currency}
            onCancel={() => setDiscount(null)}
            onSubmit={async (f) => {
              const next = await staffApi<BillDetail>(
                discount === "add" ? `bills/${bill.id}/discounts` : `bills/${bill.id}/discounts/${discount}/remove`,
                { method: "POST", body: discount === "add" ? { type: f.type, value: f.value, reason: f.reason, pin: f.pin } : { pin: f.pin } },
              );
              setBill(next);
              setDiscount(null);
              await onChanged();
            }}
          />
        </Sheet>
      )}

      {cancelling && bill && bill.status === "open" && (
        <Sheet onClose={() => setCancelling(null)} label={`Cancel order #${cancelling.number}`}>
          <CancelOrderForm
            orderId={cancelling.id}
            orderNumber={cancelling.number}
            onCancel={() => setCancelling(null)}
            onDone={async () => {
              setCancelling(null);
              await load();
              await onChanged();
            }}
          />
        </Sheet>
      )}

      {paying && bill && bill.status === "open" && (
        <Sheet onClose={() => setPaying(null)} label={`Payment for ${table.name}`}>
          <div className="flex items-center gap-3 sm:pr-10">
            <div className="min-w-0 flex-1">
              <h2 className="text-xl font-bold tracking-tight">
                {table.name} · Bill #{bill.number}
              </h2>
              <p className="text-sm text-[var(--muted)]">
                Left to pay <strong className="text-[var(--fg)] tabular-nums">{money(bill.remaining)}</strong>
                {bill.currency === "USD" && <span className="tabular-nums"> · {formatMoney(bill.remaining_khr, "KHR")}</span>}
              </p>
            </div>
            <button type="button" onClick={() => setPaying(null)} aria-label="Close" className="grid size-9 place-items-center rounded-full bg-[var(--chip)] text-[var(--muted)] sm:hidden">
              <X className="size-4" aria-hidden />
            </button>
          </div>
          {cookingNote}
          <PayPanel key={`${paying}-${bill.remaining}`} bill={bill} initialMethod={paying} onPay={pay} />
        </Sheet>
      )}
    </Pane>
  );
}

function DiscountButton({ onClick }: { onClick: () => void }) {
  return (
    <button
      type="button"
      onClick={onClick}
      className="flex h-12 shrink-0 flex-col items-center justify-center gap-0.5 rounded-xl border border-dashed border-[var(--line)] bg-[var(--surface)] text-xs font-bold transition hover:bg-[var(--chip)] active:scale-95"
    >
      <Percent className="size-4" aria-hidden />
      Discount
    </button>
  );
}

function Row({ label, value }: { label: string; value: string }) {
  return (
    <div className="flex justify-between gap-3">
      <dt className="text-[var(--muted)]">{label}</dt>
      <dd className="font-semibold">{value}</dd>
    </div>
  );
}
