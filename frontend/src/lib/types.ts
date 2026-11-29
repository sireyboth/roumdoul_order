export type Lang = "km" | "en" | "zh";

export type Names = { km: string | null; en: string | null; zh?: string | null };

export type MenuOption = {
  id: number;
  name: Names;
  price_delta: number;
  is_default: boolean;
};

export type OptionGroup = {
  id: number;
  name: Names;
  min: number;
  max: number;
  options: MenuOption[];
};

/** One pick in a set step: a normal menu item, maybe with an extra charge, with its own choices. */
export type ComboChoice = {
  id: number;
  menu_item_id: number;
  name: Names;
  image_url: string | null;
  /** Its price alone, to show how much the set saves. */
  price: number;
  extra_price: number;
  sold_out_until: string | null;
  option_groups: OptionGroup[];
};

/** "Pick a drink": the guest picks exactly one choice. */
export type ComboStep = { id: number; name: Names; choices: ComboChoice[] };

export type MenuItem = {
  id: number;
  /** "combo" = a set menu: its own price, `steps` instead of option groups. */
  type?: "single" | "combo";
  steps?: ComboStep[];
  name: Names;
  description: Names;
  image_url: string | null;
  price: number;
  sold_out_until: string | null;
  option_groups: OptionGroup[];
  /** "Goes well with": ids of other menu items the owner suggests after this one is added. */
  suggestions?: number[];
};

export type Category = {
  id: number;
  name: Names;
  image_url: string | null;
  items: MenuItem[];
};

export type TableMenu = {
  company: {
    name: string;
    logo_url: string | null;
    cover_url?: string | null;
    tagline?: string | null;
    currency: "USD" | "KHR";
    /** Languages the restaurant writes its menu in; first = main. Older servers send none. */
    languages?: Lang[];
    khr_per_usd: number;
    vat_bp: number;
    service_charge_bp: number;
    prices_include_vat: boolean;
  };
  branch: {
    id: number;
    name: string;
    address: string | null;
    phone: string | null;
    /** The branch only takes QR orders from inside the shop: send the phone's location. */
    location_required?: boolean;
  };
  table: { name: string; area: string | null };
  menu_version: string;
  categories: Category[];
};

export type CartLine = {
  key: string;
  itemId: number;
  name: Names;
  unitPrice: number;
  optionIds: number[];
  optionNames: Names[];
  /** A set: the pick per step and its options (optionNames then lists the parts). */
  parts?: { choice_id: number; option_ids: number[] }[];
  quantity: number;
  note: string;
};

export type OrderStatus = "placed" | "accepted" | "preparing" | "ready" | "served" | "completed" | "cancelled";

export type PlacedOrderItem = {
  /** "set" carries the price; each "part" (price 0) belongs to the set just above it. */
  kind?: "item" | "set" | "part";
  /** For a part: the set's name. */
  set?: Names;
  name: Names;
  quantity: number;
  unit_price: number;
  line_total: number;
  options: Names[];
  note: string | null;
};

export type PlacedOrder = {
  id: number;
  number: number;
  status: OrderStatus;
  currency: "USD" | "KHR";
  subtotal: number;
  note: string | null;
  placed_at: string;
  ready_at: string | null;
  items: PlacedOrderItem[];
};

export type TableBill = {
  number: number;
  total: number;
  total_khr: number;
  paid_total: number;
  discount_total: number;
  service_charge: number;
  vat: number;
};

export type TableSessionState = {
  status: "none" | "open" | "bill_requested" | "closed";
  subtotal: number;
  orders: PlacedOrder[];
  requests: { type: "waiter" | "bill"; created_at: string }[];
  /** Set once the cashier opens the bill: the real total with discounts, service charge and VAT. */
  bill: TableBill | null;
  /** When the table is free again: how the last visit ended (only "paid" is reported). */
  last_visit: { result: "paid"; closed_at: string } | null;
  /** Private reference of the open visit; the phone keeps it to rate the visit after paying. */
  visit_ref?: string | null;
  /** Reverb channel for instant updates; null when live updates are off. */
  live_channel: string | null;
};

/** A price plan on the start page (GET /api/public/plans). Limits: null = unlimited. Prices in minor units. */
export type Plan = {
  code: string;
  name: string;
  description: string | null;
  max_branches: number | null;
  max_tables: number | null;
  max_staff: number | null;
  price_monthly: number;
  price_yearly: number;
  /** Set only on a pay-per-order plan (shown as "From $x per order", no details). */
  price_per_order: number | null;
  currency: string;
  /** In display order; names and "coming soon" are set in /admin > Plan features. */
  features: PlanFeature[];
};

export type PlanFeature = { key: string; name: string; coming_soon: boolean };
