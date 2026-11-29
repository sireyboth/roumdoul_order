import type { PlacedOrder, TableSessionState } from "./types";
import type { PhoneLocation } from "./location";

/** An error from the server, with its machine-readable code when it sent one (e.g. "location_too_far"). */
export class ApiError extends Error {
  constructor(
    message: string,
    public code: string | null,
  ) {
    super(message);
  }
}

/** Customer calls, through this site's /api/t proxy. */
async function call<T>(token: string, action: string, init?: RequestInit): Promise<T> {
  const res = await fetch(`/api/t/${token}/${action}`, {
    ...init,
    headers: { Accept: "application/json", "Content-Type": "application/json" },
    cache: "no-store",
  });
  const body = await res.json().catch(() => ({}));

  if (!res.ok) {
    // Laravel validation errors: show the first message as-is (it names the item).
    const first = body?.errors ? (Object.values(body.errors)[0] as string[] | undefined)?.[0] : undefined;
    throw new ApiError(first ?? body?.message ?? "Request failed", typeof body?.code === "string" ? body.code : null);
  }

  return body.data as T;
}

export type OrderLineInput = {
  menu_item_id: number;
  quantity: number;
  option_ids: number[];
  /** A set menu: one choice per step with its options. */
  parts?: { choice_id: number; option_ids: number[] }[];
  note?: string;
};

export function placeOrder(
  token: string,
  payload: { idempotency_key: string; note?: string; items: OrderLineInput[]; location?: PhoneLocation },
) {
  return call<PlacedOrder>(token, "orders", { method: "POST", body: JSON.stringify(payload) });
}

export function getSession(token: string) {
  return call<TableSessionState>(token, "session");
}

export function requestService(token: string, type: "waiter" | "bill", location?: PhoneLocation) {
  return call<{ type: string; status: string }>(token, "requests", { method: "POST", body: JSON.stringify({ type, location }) });
}

/** Stars after paying. visit_ref proves this phone was at the table during the paid visit. */
export function sendFeedback(token: string, payload: { visit_ref: string; rating: number; comment?: string; language?: string }) {
  return call<{ rating: number; review_url: string | null }>(token, "feedback", { method: "POST", body: JSON.stringify(payload) });
}

export function newKey(): string {
  return typeof crypto !== "undefined" && "randomUUID" in crypto
    ? crypto.randomUUID()
    : `${Date.now().toString(36)}-${Math.random().toString(36).slice(2)}-${Math.random().toString(36).slice(2)}`;
}
