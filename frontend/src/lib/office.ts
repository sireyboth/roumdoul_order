"use client";

/*
 * Back office (/office) data layer: the owner's sign-in token, API calls through the Next.js
 * proxy (/api/office/* → Laravel /api/office/*), uploads, downloads and formatting helpers.
 */

export type Currency = "USD" | "KHR";
export type Lang = "km" | "en" | "zh";
export type Names = Partial<Record<Lang, string | null>>;

export type OfficeCompanyLink = { slug: string; name: string; logo_url: string | null; role: string | null };
export type OfficeUser = { id: number; name: string; email: string; phone?: string | null };
export type OfficeSession = { token: string; user: OfficeUser; companies: OfficeCompanyLink[] };

export type FeatureKey = "telegram" | "printing" | "export" | "upsell" | "combos" | "multi_branch_reports" | "inventory" | "feedback";

export type OfficeContext = {
  company: {
    slug: string;
    name: string;
    logo_url: string | null;
    currency: Currency;
    khr_per_usd: number;
    timezone: string;
    status: string;
    trial_ends_at: string | null;
    trial_days_left: number | null;
    languages: Lang[];
  };
  user: { id: number; name: string; email: string; phone?: string | null };
  role: string | null;
  is_owner: boolean;
  branches: { id: number; name: string; code: string | null; is_active: boolean }[];
  branch_count: number;
  menu_branches: { id: number; name: string }[];
  features: Record<FeatureKey, { allowed: boolean; hint: string | null }>;
  limits: { branches: boolean; tables: boolean; staff: boolean };
  can: { compare_branches: boolean; create_menu: boolean };
  read_only: boolean;
  billing: { late: boolean; amount: string; due_at: string; proof_sent: boolean } | null;
  pending_invoices: number;
  staff_url: string;
};

/** One page of a server-paged list. */
export type Paged<Row, Extra = object> = { rows: Row[]; page: number; pages: number; total: number } & Extra;

export const LANG_LABELS: Record<Lang, string> = { km: "Khmer", en: "English", zh: "Chinese" };

const KEY = "ro-office-session";

export function loadOffice(): OfficeSession | null {
  try {
    const raw = window.localStorage.getItem(KEY);
    return raw ? (JSON.parse(raw) as OfficeSession) : null;
  } catch {
    return null;
  }
}

export function saveOffice(session: OfficeSession | null) {
  try {
    if (session) window.localStorage.setItem(KEY, JSON.stringify(session));
    else window.localStorage.removeItem(KEY);
  } catch {
    /* storage blocked: sign in again next time */
  }
}

/** Keeps the token, refreshes the person and their restaurants. */
export function updateOffice(data: { user: OfficeUser; companies: OfficeCompanyLink[] }) {
  const current = loadOffice();
  if (current) saveOffice({ ...current, user: data.user, companies: data.companies });
}

/** Where to go after signing in: the page asked for, the first restaurant, or "register your restaurant". */
export function landing(session: Pick<OfficeSession, "companies">): string {
  const next = new URLSearchParams(window.location.search).get("next");
  if (next && next.startsWith("/office/") && !next.startsWith("//")) return next;
  return session.companies[0] ? `/office/${session.companies[0].slug}` : "/office/new";
}

export class OfficeSignedOut extends Error {}

/** A failed call: the message to show, plus one message per field (422). */
export class OfficeError extends Error {
  constructor(
    message: string,
    public status: number,
    public fields: Record<string, string> = {},
    public code?: string,
  ) {
    super(message);
  }
}

async function read<T>(res: Response): Promise<T> {
  const body = await res.json().catch(() => ({}));
  if (res.status === 401) {
    saveOffice(null);
    throw new OfficeSignedOut("Please sign in again.");
  }
  if (!res.ok) {
    const fields: Record<string, string> = {};
    for (const [key, list] of Object.entries((body?.errors ?? {}) as Record<string, string[]>)) fields[key] = list[0];
    const first = Object.values(fields)[0];
    throw new OfficeError(first ?? body?.message ?? "Something went wrong. Please try again.", res.status, fields, body?.code);
  }
  return body.data as T;
}

function headers(json: boolean): HeadersInit {
  const token = loadOffice()?.token;
  return {
    Accept: "application/json",
    ...(json ? { "Content-Type": "application/json" } : {}),
    ...(token ? { Authorization: `Bearer ${token}` } : {}),
  };
}

/** Calls /api/office/{path}. `path` is relative: "login", "c/demo-cafe/orders?page=2". */
export async function officeApi<T>(path: string, init: { method?: string; body?: unknown } = {}): Promise<T> {
  const res = await fetch(`/api/office/${path}`, {
    method: init.method ?? "GET",
    cache: "no-store",
    headers: headers(true),
    body: init.body !== undefined ? JSON.stringify(init.body) : undefined,
  });
  return read<T>(res);
}

/**
 * Multipart save: the fields go as one JSON `payload` (or as plain fields when `plain`),
 * pictures as files. `null` for a picture = remove it.
 */
export async function officeUpload<T>(path: string, fields: Record<string, unknown>, files: Record<string, File | null | undefined> = {}, plain = false): Promise<T> {
  const form = new FormData();
  if (plain) {
    for (const [key, value] of Object.entries(fields)) {
      if (value === undefined || value === null) continue;
      form.append(key, typeof value === "boolean" ? (value ? "1" : "0") : String(value));
    }
  } else {
    form.append("payload", JSON.stringify(fields));
  }
  for (const [key, file] of Object.entries(files)) {
    if (file) form.append(key, file);
    else if (file === null) form.append(`remove_${key}`, "1");
  }
  const res = await fetch(`/api/office/${path}`, { method: "POST", cache: "no-store", headers: headers(false), body: form });
  return read<T>(res);
}

/** Sends one file (a spreadsheet to import) as `file`. */
export async function officeSendFile<T>(path: string, file: File): Promise<T> {
  const form = new FormData();
  form.append("file", file);
  const res = await fetch(`/api/office/${path}`, { method: "POST", cache: "no-store", headers: headers(false), body: form });
  return read<T>(res);
}

/** Downloads a file (CSV, Excel, QR) and saves it with the server's file name. */
export async function officeDownload(path: string, fallbackName: string): Promise<void> {
  const res = await fetch(`/api/office/${path}`, { cache: "no-store", headers: headers(false) });
  if (res.status === 401) {
    saveOffice(null);
    throw new OfficeSignedOut("Please sign in again.");
  }
  if (!res.ok) {
    const body = await res.json().catch(() => ({}));
    throw new OfficeError(body?.message ?? "Could not download.", res.status);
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

/** Fetches a protected file as a blob URL (QR picture). Revoke it when done. */
export async function officeBlobUrl(path: string): Promise<string> {
  const res = await fetch(`/api/office/${path}`, { cache: "no-store", headers: headers(false) });
  if (!res.ok) throw new OfficeError("Could not load.", res.status);
  return URL.createObjectURL(await res.blob());
}

/** "?a=1&b=2" from an object, skipping empty values. Arrays repeat the key with []. */
export function query(params: Record<string, string | number | boolean | null | undefined | (string | number)[]>): string {
  const q = new URLSearchParams();
  for (const [key, value] of Object.entries(params)) {
    if (value === undefined || value === null || value === "" || value === false) continue;
    if (Array.isArray(value)) value.forEach((v) => q.append(`${key}[]`, String(v)));
    else q.set(key, String(value));
  }
  const s = q.toString();
  return s ? `?${s}` : "";
}

/* ------------------------------------------------------------------ formatting */

export function money(minor: number | null | undefined, currency: Currency): string {
  if (minor === null || minor === undefined) return "—";
  const sign = minor < 0 ? "−" : "";
  const abs = Math.abs(minor);
  return currency === "KHR" ? `${sign}${Math.round(abs).toLocaleString("en-US")}៛` : `${sign}$${(abs / 100).toFixed(2)}`;
}

/** Minor units → the number typed in a price box ("2.50" or "10000"). */
export function toInput(minor: number | null | undefined, currency: Currency): string {
  if (minor === null || minor === undefined) return "";
  return currency === "KHR" ? String(minor) : (minor / 100).toFixed(2);
}

/** A typed price → minor units (null when empty or not a number). Accepts "1,000" and "2.5". */
export function fromInput(typed: string, currency: Currency): number | null {
  const clean = typed.replace(/[\s,$៛]/g, "");
  if (clean === "") return null;
  const value = Number(clean);
  if (!Number.isFinite(value)) return null;
  return currency === "KHR" ? Math.round(value) : Math.round(value * 100);
}

/** "12 Nov 14:05" in the restaurant's time zone. */
export function dateTime(iso: string | null | undefined, timeZone: string, withYear = false): string {
  if (!iso) return "—";
  return new Date(iso).toLocaleString("en-GB", {
    timeZone,
    day: "numeric",
    month: "short",
    ...(withYear ? { year: "numeric" } : {}),
    hour: "2-digit",
    minute: "2-digit",
    hour12: false,
  });
}

export function timeOnly(iso: string | null | undefined, timeZone: string): string {
  if (!iso) return "—";
  return new Date(iso).toLocaleTimeString("en-GB", { timeZone, hour: "2-digit", minute: "2-digit", hour12: false });
}

/** "2026-11-30" → "Mon 30 Nov 2026" (a business day, no time zone shift). */
export function dayLabel(date: string | null | undefined, opts: { weekday?: boolean; year?: boolean } = { weekday: true, year: true }): string {
  if (!date) return "—";
  return new Date(`${date}T00:00:00`).toLocaleDateString("en-GB", {
    ...(opts.weekday ? { weekday: "short" } : {}),
    day: "numeric",
    month: "short",
    ...(opts.year ? { year: "numeric" } : {}),
  });
}

/** Today's date (YYYY-MM-DD) minus some days, in the browser's calendar. */
export function daysAgo(days: number): string {
  const d = new Date();
  d.setDate(d.getDate() - days);
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}-${String(d.getDate()).padStart(2, "0")}`;
}

/** Best name for the restaurant's main language, with English as the second line. */
export function nameIn(names: Names | null | undefined, lang: Lang): string {
  if (!names) return "";
  return names[lang] || names.en || names.km || names.zh || "";
}

export function emptyNames(): Names {
  return { km: "", en: "", zh: "" };
}

/** Basis points → "10" / "2.5" for a % box, and back. */
export function bpToPercent(bp: number): string {
  return String(Math.round(bp) / 100);
}

export function percentToBp(typed: string): number {
  const n = Number(typed.replace(",", "."));
  return Number.isFinite(n) ? Math.round(n * 100) : 0;
}
