"use client";

import type { Names } from "./types";

/** stock: the restaurant's plan includes stock (show the Stock screen). */
export type StaffBranch = { id: number; name: string; company: string; currency: "USD" | "KHR"; role: string; stock?: boolean };

export type StaffSession = { token: string; user: { id: number; name: string }; branches: StaffBranch[] };

export type BoardItem = {
  /** "set" carries the price; each "part" (price 0) belongs to the set just above it, `set` = its name. */
  kind?: "item" | "set" | "part";
  set?: Names;
  name: Names;
  quantity: number;
  unit_price: number;
  line_total: number;
  options: Names[];
  note: string | null;
  station: "kitchen" | "bar";
  menu_item_id: number | null;
};

export type BoardOrder = {
  id: number;
  number: number;
  status: "placed" | "accepted" | "preparing" | "ready" | "served";
  table: string | null;
  table_id: number | null;
  area: string | null;
  note: string | null;
  placed_at: string;
  ready_at: string | null;
  served_at: string | null;
  source: "qr" | "waiter";
  /** Staff member who typed the order in; null for orders from the customer's QR menu. */
  placed_by?: string | null;
  items: BoardItem[];
};

export type BoardRequest = { id: number; type: "waiter" | "bill"; table: string | null; table_id: number | null; created_at: string };

export type Board = {
  server_time: string;
  /** printing: false when the restaurant's plan has no printing (hide print buttons). */
  settings?: { auto_print_kitchen: boolean; printing?: boolean };
  orders: BoardOrder[];
  requests: BoardRequest[];
};

export type CashierTable = {
  id: number;
  name: string;
  /** The branch's counter "Sale" table (walk-in / takeaway; made by the system, listed first). */
  is_counter?: boolean;
  area: string | null;
  session: {
    id: number;
    status: "open" | "bill_requested";
    opened_at: string;
    bill_requested_at: string | null;
    orders_count: number;
    active_orders_count: number;
    total: number;
    paid_total: number;
    bill: { id: number; number: number; status: "open" | "paid" | "void" } | null;
  } | null;
};

/** printing: false when the restaurant's plan has no printing (no Print button on the bill). */
export type CashierTables = { server_time: string; currency: "USD" | "KHR"; khr_per_usd: number; printing?: boolean; tables: CashierTable[] };

export type BillOrder = Omit<BoardOrder, "status"> & {
  status: BoardOrder["status"] | "completed" | "cancelled";
  subtotal: number;
  counts: boolean;
  cancel_reason: string | null;
  /** Skipped the Kitchen/Bar screens (made at the counter): finished as soon as it was sent. */
  skips_screens?: boolean;
  /** Such an order can still be cancelled (while the bill has no payment). */
  can_cancel?: boolean;
};

/** One tap fills the cancel reason; staff can still type their own. */
export const CANCEL_REASONS = ["Wrong item", "Wrong table", "Guest changed mind", "Out of stock"];

export type BillPayment = {
  id: number;
  method: "cash" | "khqr" | "card" | "other";
  amount: number;
  tendered_amount: number | null;
  tendered_currency: "USD" | "KHR" | null;
  change_amount: number;
  change_currency: "USD" | "KHR" | null;
  reference: string | null;
  status: "confirmed" | "refunded";
  received_by: string | null;
  paid_at: string;
  refund_reason: string | null;
};

export type BillDetail = {
  id: number;
  number: number;
  status: "open" | "paid" | "void";
  table: string | null;
  area: string | null;
  session_id: number;
  currency: "USD" | "KHR";
  khr_per_usd: number;
  subtotal: number;
  discount_total: number;
  service_charge: number;
  service_charge_bp: number;
  vat: number;
  vat_bp: number;
  prices_include_vat: boolean;
  vat_included: number;
  total: number;
  total_khr: number;
  paid_total: number;
  remaining: number;
  remaining_khr: number;
  opened_at: string;
  paid_at: string | null;
  void_reason: string | null;
  /** The restaurant's KHQR picture, shown when the guest pays by KHQR. */
  khqr_url?: string | null;
  orders: BillOrder[];
  adjustments: { id: number; type: "percent" | "fixed"; value: number; amount: number; reason: string; approved_by: string | null }[];
  payments: BillPayment[];
};

export type ShiftSummary = {
  expected_usd: number;
  expected_khr: number;
  opening_usd: number;
  opening_khr: number;
  cash_received_usd: number;
  cash_received_khr: number;
  change_given_usd: number;
  change_given_khr: number;
  cash_in_usd: number;
  cash_in_khr: number;
  cash_out_usd: number;
  cash_out_khr: number;
  refunded_usd: number;
  refunded_khr: number;
  by_method: Record<string, { count: number; amount: number }>;
  refunds_count: number;
};

export type Shift = {
  id: number;
  status: "open" | "closed";
  opened_at: string;
  opened_by: string | null;
  closed_at: string | null;
  closed_by: string | null;
  note: string | null;
  summary: ShiftSummary;
  counted_usd: number | null;
  counted_khr: number | null;
  difference_usd: number | null;
  difference_khr: number | null;
  movements: { id: number; type: "in" | "out"; amount: number; currency: "USD" | "KHR"; reason: string; user: string | null; at: string }[];
};

export type ShiftState = { shift: Shift | null; last_closed: Shift | null };

/** One page of the History screen (a business day). */
type HistoryPage<Row, Summary> = {
  date: string;
  today: string;
  /** Owners and managers may pick any day; others today and yesterday. */
  any_day: boolean;
  currency: "USD" | "KHR";
  summary: Summary;
  rows: Row[];
  page: number;
  pages: number;
  total: number;
};

export type HistoryBill = {
  id: number;
  number: number;
  status: "open" | "paid" | "void";
  table: string | null;
  area: string | null;
  total: number;
  paid_total: number;
  opened_at: string;
  paid_at: string | null;
  void_reason: string | null;
  methods: string[];
  refunded: boolean;
};

export type HistoryBills = HistoryPage<HistoryBill, { paid_count: number; paid_total: number; open_count: number; void_count: number }> & { printing: boolean };

export type HistoryOrder = Omit<BillOrder, "counts" | "subtotal"> & {
  subtotal: number;
  placed_by: string | null;
  cancelled_by: string | null;
  cancelled_at: string | null;
};

export type HistoryOrders = HistoryPage<HistoryOrder, Partial<Record<BillOrder["status"], number>>>;

/** Roles that may use the cashier screen. */
export const CASHIER_ROLES = ["owner", "manager", "cashier"];

/** Roles that may use the leader's "Manage order" screen (order, kitchen, bar and bill for one table). */
export const LEADER_ROLES = ["owner", "manager"];

/** Roles that may type in an order for a table. Waiters only look at the screens. */
export const ORDER_ROLES = ["owner", "manager", "cashier"];

/** Roles that may use the Stock screen (stock in, waste, counts, history). Items and suppliers: owner, manager, stock keeper. */
export const STOCK_ROLES = ["owner", "manager", "stock", "cashier", "kitchen"];

/** Roles that may clear table calls and mark items sold out (waiters and kitchen only see them). */
export const FLOOR_ROLES = ["owner", "manager", "cashier"];

const KEY = "ro-staff-session";

export function loadSession(): StaffSession | null {
  try {
    const raw = window.localStorage.getItem(KEY);
    return raw ? (JSON.parse(raw) as StaffSession) : null;
  } catch {
    return null;
  }
}

export function saveSession(session: StaffSession | null) {
  try {
    if (session) window.localStorage.setItem(KEY, JSON.stringify(session));
    else window.localStorage.removeItem(KEY);
  } catch {
    /* storage blocked: the person signs in again next time */
  }
}

export class SignedOut extends Error {}

export async function staffApi<T>(path: string, init: { method?: string; body?: unknown; token?: string | null } = {}): Promise<T> {
  const token = init.token ?? loadSession()?.token;
  const res = await fetch(`/api/staff/${path}`, {
    method: init.method ?? "GET",
    cache: "no-store",
    headers: {
      Accept: "application/json",
      "Content-Type": "application/json",
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
    },
    body: init.body ? JSON.stringify(init.body) : undefined,
  });
  const body = await res.json().catch(() => ({}));

  if (res.status === 401) {
    saveSession(null);
    throw new SignedOut("Please sign in again.");
  }
  if (!res.ok) {
    const first = body?.errors ? (Object.values(body.errors)[0] as string[] | undefined)?.[0] : undefined;
    throw new Error(first ?? body?.message ?? "Something went wrong.");
  }
  return body.data as T;
}

/** Orders on a bill the kitchen or bar has not finished yet (warn before taking payment). */
export function unfinishedOrders(bill: BillDetail): BillOrder[] {
  return bill.orders.filter((o) => o.counts && ["placed", "accepted", "preparing", "ready"].includes(o.status));
}

/** "Order #10 is" / "Orders #10, #11 are" still being made. */
export function unfinishedText(orders: BillOrder[]): string {
  const numbers = orders.map((o) => `#${o.number}`).join(", ");
  return orders.length === 1 ? `Order ${numbers} is still being made.` : `Orders ${numbers} are still being made.`;
}

/** "3m", "12m", "1h 05m" since an ISO time. */
export function since(iso: string, now: number): { label: string; minutes: number } {
  const minutes = Math.max(0, Math.floor((now - new Date(iso).getTime()) / 60000));
  const label = minutes < 60 ? `${minutes}m` : `${Math.floor(minutes / 60)}h ${String(minutes % 60).padStart(2, "0")}m`;
  return { label, minutes };
}

/** Short two-tone chime, made in the browser (no sound file needed). */
export function chime(ctx: AudioContext | null) {
  if (!ctx) return;
  const play = (freq: number, at: number) => {
    const osc = ctx.createOscillator();
    const gain = ctx.createGain();
    osc.frequency.value = freq;
    gain.gain.setValueAtTime(0.0001, ctx.currentTime + at);
    gain.gain.exponentialRampToValueAtTime(0.4, ctx.currentTime + at + 0.02);
    gain.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + at + 0.35);
    osc.connect(gain).connect(ctx.destination);
    osc.start(ctx.currentTime + at);
    osc.stop(ctx.currentTime + at + 0.4);
  };
  play(880, 0);
  play(1320, 0.18);
}

/** Print pages (80 mm). `auto` prints as soon as the page has loaded. */
export function receiptUrl(billId: number, auto = true): string {
  return `/staff/print/receipt?bill=${billId}${auto ? "&auto=1" : ""}`;
}

export function ticketUrl(orderId: number, station: string | null, auto = true): string {
  return `/staff/print/ticket?order=${orderId}${station ? `&station=${station}` : ""}${auto ? "&auto=1" : ""}`;
}

export function labelsUrl(receiptId: number, auto = true): string {
  return `/staff/print/labels?receipt=${receiptId}${auto ? "&auto=1" : ""}`;
}

/* ------------------------------------------------------------------ stock */

/** A unit of one stock item. id null = the base unit (ml, g, pcs). factor = thousandths of the base unit in one. */
export type StockUnit = { id: number | null; name: string; factor: number; is_purchase: boolean };

export type StockBatch = { id: number; code: string; received_on: string; expires_on: string | null; quantity_left: number; text: string };

export type StockItem = {
  id: number;
  name: string;
  name_km: string | null;
  group: string | null;
  base_unit: string;
  units: StockUnit[];
  quantity: number;
  quantity_text: string;
  min_level: number;
  min_text: string | null;
  status: "out" | "low" | "watch" | "ok";
  value: number;
  track_expiry: boolean;
  shelf_life_days: number | null;
  default_supplier_id: number | null;
  last_counted_at: string | null;
  use_first: { code: string; received_on: string; expires_on: string | null } | null;
  batches: StockBatch[];
};

export type StockAlert = {
  level: "high" | "medium" | "low";
  kind: "out" | "expired" | "expiring" | "low_stock";
  title: string;
  text: string;
  ingredient_id: number;
  ingredient: string;
  batch_id: number | null;
  batch_code: string | null;
  expires_on: string | null;
  quantity_text: string;
};

export type StockSupplier = {
  id: number;
  name: string;
  phone: string | null;
  /** The supplier's last delivery here, to repeat with one tap. */
  usual: { ingredient_id: number; unit_id: number | null; quantity: string; cost: number | null }[];
};

export type StockState = {
  currency: "USD" | "KHR";
  today: string;
  /** Owner, manager or stock keeper: may add and edit items and suppliers, import and export. */
  can_manage: boolean;
  waste_reasons: string[];
  ingredients: StockItem[];
  suppliers: StockSupplier[];
  alerts: StockAlert[];
  alert_counts: { high: number; medium: number; low: number };
  printing: boolean;
};

export type StockMove = {
  id: number;
  type: string;
  type_label: string;
  quantity: number;
  quantity_text: string;
  balance_text: string;
  value: number;
  batch: string | null;
  order: number | null;
  supplier: string | null;
  user: string | null;
  approved_by: string | null;
  reason: string | null;
  at: string;
};

export type StockReceipt = {
  id: number;
  reference: string | null;
  supplier: string | null;
  by: string | null;
  total_cost: number;
  currency: "USD" | "KHR";
  business_date: string;
  company: string;
  branch: string;
  batches: { id: number; code: string; ingredient: string | null; ingredient_km: string | null; quantity_text: string; received_on: string; expires_on: string | null }[];
};

/** One unit row on the item form: "1 box holds 12 bottle". size_unit null = the smallest unit. */
export type StockEditUnit = { id: number | null; name: string; size: string; size_unit: string | null; is_purchase: boolean; text?: string };

/** A stock item as the Items tab edits it. */
export type StockEditItem = {
  id: number;
  name: string;
  name_km: string | null;
  group: string | null;
  sku: string | null;
  default_supplier_id: number | null;
  base_unit: string;
  /** Stock has moved: the smallest unit can't change any more. */
  base_locked: boolean;
  min_level: string;
  track_expiry: boolean;
  shelf_life_days: number | null;
  is_active: boolean;
  units: StockEditUnit[];
  units_text: string | null;
};

export type StockItemsData = {
  items: StockEditItem[];
  groups: string[];
  unit_suggestions: { base: string[]; pack: string[] };
  /** Sizes we know: known_sizes.ml.L = "1000". */
  known_sizes: Record<string, Record<string, string>>;
  suppliers: { id: number; name: string }[];
};

export type StockSupplierRow = {
  id: number;
  name: string;
  contact_name: string | null;
  phone: string | null;
  telegram: string | null;
  note: string | null;
  is_active: boolean;
  items_count: number;
  last_delivery: string | null;
};

export type StockHistoryRow = StockMove & { ingredient_id: number; ingredient: string | null };

export type StockHistory = { types: Record<string, string>; page: number; pages: number; total: number; rows: StockHistoryRow[] };

/** Sends a file (Excel import) as multipart form data. */
export async function staffUpload<T>(path: string, form: FormData): Promise<T> {
  const token = loadSession()?.token;
  const res = await fetch(`/api/staff/${path}`, {
    method: "POST",
    cache: "no-store",
    headers: { Accept: "application/json", ...(token ? { Authorization: `Bearer ${token}` } : {}) },
    body: form,
  });
  const body = await res.json().catch(() => ({}));
  if (res.status === 401) {
    saveSession(null);
    throw new SignedOut("Please sign in again.");
  }
  if (!res.ok) {
    const first = body?.errors ? (Object.values(body.errors)[0] as string[] | undefined)?.[0] : undefined;
    throw new Error(first ?? body?.message ?? "Something went wrong.");
  }
  return body.data as T;
}

/** Downloads a file (Excel export) and saves it with the server's file name. */
export async function staffDownload(path: string, fallbackName: string): Promise<void> {
  const token = loadSession()?.token;
  const res = await fetch(`/api/staff/${path}`, {
    cache: "no-store",
    headers: { Accept: "application/json", ...(token ? { Authorization: `Bearer ${token}` } : {}) },
  });
  if (res.status === 401) {
    saveSession(null);
    throw new SignedOut("Please sign in again.");
  }
  if (!res.ok) {
    const body = await res.json().catch(() => ({}));
    throw new Error(body?.message ?? "Could not download.");
  }
  const name = /filename="?([^";]+)"?/i.exec(res.headers.get("content-disposition") ?? "")?.[1] ?? fallbackName;
  const url = URL.createObjectURL(await res.blob());
  const a = document.createElement("a");
  a.href = url;
  a.download = name;
  document.body.appendChild(a);
  a.click();
  a.remove();
  window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}

/** "2025-11-28" → "28 Nov" */
export function shortDate(iso: string | null): string {
  if (!iso) return "";
  return new Date(`${iso}T00:00:00`).toLocaleDateString("en-GB", { day: "numeric", month: "short" });
}

/** Whole days from `today` to `iso` (negative = past). */
export function daysUntil(iso: string, today: string): number {
  return Math.round((new Date(`${iso}T00:00:00`).getTime() - new Date(`${today}T00:00:00`).getTime()) / 86_400_000);
}
