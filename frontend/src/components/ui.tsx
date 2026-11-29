/* Small shared building blocks, so every screen uses the same buttons, chips and spacing. */

import { AlertTriangle, CheckCircle2, ChevronLeft, ChevronRight, Search, type LucideIcon } from "lucide-react";
import { LogoSpinner } from "./logo-loader";

type Tone = "brand" | "neutral" | "ghost" | "danger" | "accent" | "dark";

const BUTTON_TONES: Record<Tone, string> = {
  brand: "bg-[var(--brand)] text-white shadow-soft hover:bg-[var(--brand-strong)] dark:text-[#06140f]",
  neutral: "border border-[var(--line)] bg-[var(--surface)] text-[var(--fg)] hover:bg-[var(--surface-2)]",
  ghost: "text-[var(--fg)] hover:bg-[var(--chip)]",
  danger: "bg-[var(--danger)] text-white hover:opacity-90",
  accent: "bg-[var(--accent)] text-[#2b1d06] hover:brightness-105",
  dark: "bg-[var(--fg)] text-[var(--surface)] hover:opacity-90",
};

const BUTTON_SIZES = {
  sm: "h-9 gap-1.5 rounded-full px-3.5 text-sm",
  md: "h-11 gap-2 rounded-2xl px-4 text-[15px]",
  lg: "h-14 gap-2.5 rounded-2xl px-5 text-base",
} as const;

export function buttonClass(tone: Tone = "brand", size: keyof typeof BUTTON_SIZES = "md", extra = "") {
  return `inline-flex shrink-0 items-center justify-center font-semibold whitespace-nowrap transition duration-150 active:scale-[0.97] disabled:pointer-events-none disabled:opacity-45 ${BUTTON_TONES[tone]} ${BUTTON_SIZES[size]} ${extra}`;
}

export function Button({
  tone = "brand",
  size = "md",
  icon: Icon,
  loading = false,
  className = "",
  children,
  disabled,
  ...props
}: React.ButtonHTMLAttributes<HTMLButtonElement> & {
  tone?: Tone;
  size?: keyof typeof BUTTON_SIZES;
  icon?: LucideIcon;
  /** Saving: shows the logo loader and ignores taps, so nothing is sent twice. */
  loading?: boolean;
}) {
  return (
    <button
      type="button"
      {...props}
      disabled={disabled || loading}
      aria-busy={loading || undefined}
      className={buttonClass(tone, size, `${className} ${loading ? "disabled:opacity-80" : ""}`)}
    >
      {loading ? <LogoSpinner /> : Icon && <Icon className={size === "sm" ? "size-4" : "size-[18px]"} strokeWidth={2.2} aria-hidden />}
      {children}
    </button>
  );
}

const BADGE_TONES = {
  brand: "bg-[var(--brand-soft)] text-[var(--brand-strong)]",
  neutral: "bg-[var(--chip)] text-[var(--muted)]",
  warn: "bg-[var(--warn-bg)] text-[var(--warn)]",
  danger: "bg-[var(--danger-bg)] text-[var(--danger)]",
  solid: "bg-[var(--brand)] text-white dark:text-[#06140f]",
  accent: "bg-[var(--accent)] text-[#2b1d06]",
} as const;

export function Badge({ tone = "neutral", icon: Icon, children, className = "" }: { tone?: keyof typeof BADGE_TONES; icon?: LucideIcon; children: React.ReactNode; className?: string }) {
  return (
    <span className={`inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap ${BADGE_TONES[tone]} ${className}`}>
      {Icon && <Icon className="size-3.5" strokeWidth={2.4} aria-hidden />}
      {children}
    </span>
  );
}

const ALERT_TONES = {
  danger: { box: "border-[var(--danger)] bg-[var(--danger-bg)] text-[var(--danger)]", icon: AlertTriangle, motion: "anim-shake" },
  warn: { box: "border-[var(--warn)] bg-[var(--warn-bg)] text-[var(--warn)]", icon: AlertTriangle, motion: "anim-fade-in" },
  brand: { box: "border-[var(--brand)] bg-[var(--brand-soft)] text-[var(--brand-strong)]", icon: CheckCircle2, motion: "anim-fade-in" },
} as const;

/**
 * A message inside a form or sheet. Errors (the default) shake once and are read out by
 * screen readers, so a failed save is never missed. `title` adds a bold first line.
 */
export function Alert({ tone = "danger", title, children }: { tone?: keyof typeof ALERT_TONES; title?: string; children: React.ReactNode }) {
  const { box, icon: Icon, motion } = ALERT_TONES[tone];
  return (
    <div role={tone === "danger" ? "alert" : "status"} className={`${motion} flex items-start gap-3 rounded-2xl border-l-4 px-4 py-3 text-sm font-medium ${box}`}>
      <Icon className="mt-0.5 size-5 shrink-0" strokeWidth={2.2} aria-hidden />
      <div className="min-w-0">
        {title && <p className="font-bold">{title}</p>}
        <div>{children}</div>
      </div>
    </div>
  );
}

export const inputClass =
  "h-11 w-full rounded-2xl border border-[var(--line)] bg-[var(--surface)] px-3.5 text-[15px] outline-none transition placeholder:text-[var(--muted)] focus:border-[var(--brand)] focus:ring-4 focus:ring-[var(--ring)]";

export function Field({ label, children, hint }: { label: string; children: React.ReactNode; hint?: string }) {
  return (
    <label className="flex flex-col gap-1.5">
      <span className="text-sm font-semibold">{label}</span>
      {children}
      {hint && <span className="text-xs text-[var(--muted)]">{hint}</span>}
    </label>
  );
}

/** Round icon tile used in headers and empty states. */
export function IconTile({ icon: Icon, tone = "brand", className = "" }: { icon: LucideIcon; tone?: "brand" | "accent" | "neutral" | "danger"; className?: string }) {
  const tones = {
    brand: "bg-[var(--brand-soft)] text-[var(--brand)]",
    accent: "bg-[var(--accent-soft)] text-[var(--warn)]",
    neutral: "bg-[var(--chip)] text-[var(--muted)]",
    danger: "bg-[var(--danger-bg)] text-[var(--danger)]",
  };
  return (
    <span className={`grid size-11 shrink-0 place-items-center rounded-2xl ${tones[tone]} ${className}`}>
      <Icon className="size-5" strokeWidth={2.2} aria-hidden />
    </span>
  );
}

export function EmptyState({ icon, title, text }: { icon: LucideIcon; title: string; text?: string }) {
  return (
    <div className="anim-fade-in flex flex-col items-center gap-3 rounded-3xl border border-dashed border-[var(--line)] px-6 py-12 text-center">
      <IconTile icon={icon} tone="neutral" className="size-14" />
      <p className="font-semibold">{title}</p>
      {text && <p className="max-w-sm text-sm text-[var(--muted)]">{text}</p>}
    </div>
  );
}

/** Animated check mark for success moments. */
export function SuccessMark({ className = "size-20" }: { className?: string }) {
  return (
    <span className={`anim-scale-in grid place-items-center rounded-full bg-[var(--brand)] text-white shadow-card dark:text-[#06140f] ${className}`}>
      <svg viewBox="0 0 24 24" className="w-1/2" fill="none" stroke="currentColor" strokeWidth={3} strokeLinecap="round" strokeLinejoin="round" aria-hidden>
        <path d="M5 12.5l4.5 4.5L19 7.5" className="anim-draw" />
      </svg>
    </span>
  );
}

/** Search box with the magnifier inside. */
export function SearchInput({ value, onChange, placeholder = "Search", className = "" }: { value: string; onChange: (v: string) => void; placeholder?: string; className?: string }) {
  return (
    <label className={`relative block ${className}`}>
      <span className="sr-only">{placeholder}</span>
      <Search className="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-[var(--muted)]" aria-hidden />
      <input type="search" value={value} onChange={(e) => onChange(e.target.value)} placeholder={placeholder} className={`${inputClass} pl-10`} />
    </label>
  );
}

/** Round filter chip (group, status, "Needs attention"). */
export const chipClass = (active: boolean) =>
  `shrink-0 rounded-full px-3 py-1.5 text-sm font-semibold transition active:scale-95 ${
    active ? "bg-[var(--fg)] text-[var(--surface)]" : "bg-[var(--chip)] text-[var(--muted)] hover:text-[var(--fg)]"
  }`;

export function Chip({ active, onClick, icon: Icon, children }: { active: boolean; onClick: () => void; icon?: LucideIcon; children: React.ReactNode }) {
  return (
    <button type="button" onClick={onClick} aria-pressed={active} className={chipClass(active)}>
      {Icon && <Icon className="mr-1 inline size-3.5" aria-hidden />}
      {children}
    </button>
  );
}

/** dot: a colour class for a small status dot (e.g. "bg-[var(--danger)]"). */
export type TabItem<K extends string> = { key: K; label: string; icon?: LucideIcon; count?: number; dot?: string };

/** Segmented tabs (Stock / Items / Suppliers / History, alert levels, ...). */
export function Tabs<K extends string>({ tabs, value, onChange, label, className = "" }: { tabs: TabItem<K>[]; value: K; onChange: (k: K) => void; label: string; className?: string }) {
  return (
    <div className={`flex gap-1 overflow-x-auto rounded-2xl bg-[var(--chip)] p-1 ${className}`} role="tablist" aria-label={label}>
      {tabs.map(({ key, label: text, icon: Icon, count, dot }) => (
        <button
          key={key}
          type="button"
          role="tab"
          aria-selected={value === key}
          onClick={() => onChange(key)}
          className={`flex flex-1 shrink-0 items-center justify-center gap-1.5 rounded-xl px-3 py-2 text-sm font-semibold whitespace-nowrap transition ${value === key ? "bg-[var(--surface)] text-[var(--fg)] shadow-soft" : "text-[var(--muted)] hover:text-[var(--fg)]"}`}
        >
          {Icon && <Icon className="size-4" aria-hidden />}
          {dot && <span className={`size-2 rounded-full ${dot}`} aria-hidden />}
          {text}
          {count !== undefined && <span className="tabular-nums">{count}</span>}
        </button>
      ))}
    </div>
  );
}

/** "Page 2 of 7" with previous / next (server-paged lists). */
export function Pager({ page, pages, onPage, total }: { page: number; pages: number; onPage: (p: number) => void; total?: number }) {
  if (pages <= 1) return total !== undefined ? <p className="text-xs text-[var(--muted)]">{total} in all</p> : null;
  return (
    <div className="flex items-center gap-2">
      <Button size="sm" tone="neutral" icon={ChevronLeft} disabled={page <= 1} onClick={() => onPage(page - 1)} aria-label="Previous page" />
      <span className="text-sm text-[var(--muted)] tabular-nums">
        Page {page} of {pages}
        {total !== undefined ? ` · ${total} in all` : ""}
      </span>
      <Button size="sm" tone="neutral" icon={ChevronRight} disabled={page >= pages} onClick={() => onPage(page + 1)} aria-label="Next page" />
    </div>
  );
}
