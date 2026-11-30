"use client";

/*
 * Back-office page kit: page header, cards, stats, locked callout, row menu, confirm,
 * data table (columns hide on phones, skeleton rows, empty state, pager), filter bar and
 * drag-to-reorder. Pages describe their columns and actions; the kit draws them.
 */

import Link from "next/link";
import { AlertTriangle, ArrowDown, ArrowUp, Ellipsis, GripVertical, Lock, RefreshCw, type LucideIcon } from "lucide-react";
import { useEffect, useRef, useState } from "react";
import { Alert, Button, EmptyState, IconTile, Pager, SearchInput } from "@/components/ui";
import Sheet from "@/components/sheet";
import { errorText, useOffice } from "./context";
import { FormSheet, TextArea, useForm } from "./form";
import type { FeatureKey } from "@/lib/office";

/* ------------------------------------------------------------------ page */

export function PageHeader({ title, description, icon, actions, back }: { title: React.ReactNode; description?: React.ReactNode; icon?: LucideIcon; actions?: React.ReactNode; back?: { href: string; label: string } }) {
  return (
    <header className="anim-fade-up flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
      <div className="flex min-w-0 items-start gap-3">
        {icon && <IconTile icon={icon} className="hidden sm:grid" />}
        <div className="min-w-0">
          {back && (
            <Link href={back.href} className="mb-1 inline-block text-sm font-semibold text-[var(--muted)] hover:text-[var(--brand)]">
              ← {back.label}
            </Link>
          )}
          <h1 className="text-2xl font-bold tracking-tight sm:text-[28px]">{title}</h1>
          {description && <p className="mt-1 max-w-3xl text-sm text-[var(--muted)]">{description}</p>}
        </div>
      </div>
      {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
    </header>
  );
}

export function Card({ children, className = "", title, description, actions, padded = true }: { children: React.ReactNode; className?: string; title?: React.ReactNode; description?: React.ReactNode; actions?: React.ReactNode; padded?: boolean }) {
  return (
    <section className={`anim-fade-up rounded-3xl border border-[var(--line)] bg-[var(--surface)] shadow-soft ${className}`}>
      {(title || actions) && (
        <div className={`flex flex-wrap items-start justify-between gap-3 ${padded ? "px-5 pt-5 sm:px-6" : "px-5 pt-5"}`}>
          <div>
            {title && <h2 className="text-base font-bold">{title}</h2>}
            {description && <p className="mt-0.5 text-sm text-[var(--muted)]">{description}</p>}
          </div>
          {actions}
        </div>
      )}
      <div className={padded ? "p-5 sm:p-6" : ""}>{children}</div>
    </section>
  );
}

const STAT_TONES = { neutral: "", success: "text-[var(--brand)]", danger: "text-[var(--danger)]", warn: "text-[var(--warn)]", muted: "text-[var(--muted)]" } as const;
export type StatTone = keyof typeof STAT_TONES;

export function Stat({ label, value, sub, tone = "neutral", icon: Icon, subTone }: { label: string; value: React.ReactNode; sub?: React.ReactNode; tone?: StatTone; icon?: LucideIcon; subTone?: StatTone }) {
  return (
    <div className="anim-fade-up flex min-w-0 flex-col gap-1 rounded-3xl border border-[var(--line)] bg-[var(--surface)] p-4 shadow-soft sm:p-5">
      <div className="flex items-center justify-between gap-2">
        <p className="truncate text-xs font-semibold tracking-wide text-[var(--muted)] uppercase">{label}</p>
        {Icon && <Icon className="size-4 shrink-0 text-[var(--muted)]" aria-hidden />}
      </div>
      <p className={`truncate text-xl font-bold tabular-nums sm:text-2xl ${STAT_TONES[tone]}`}>{value}</p>
      {sub && <p className={`text-xs ${subTone ? STAT_TONES[subTone] : "text-[var(--muted)]"}`}>{sub}</p>}
    </div>
  );
}

export function StatGrid({ children, cols = 4 }: { children: React.ReactNode; cols?: 2 | 3 | 4 }) {
  const c = { 2: "lg:grid-cols-2", 3: "lg:grid-cols-3", 4: "lg:grid-cols-4" }[cols];
  return <div className={`grid grid-cols-2 gap-3 sm:gap-4 ${c}`}>{children}</div>;
}

/** "Locked: not in your plan" with the plan that has it and (owners) a link to Your plan. Shows nothing when allowed. */
export function Locked({ feature, children }: { feature: FeatureKey; children?: React.ReactNode }) {
  const { ctx, slug, allowed } = useOffice();
  if (allowed(feature)) return null;
  return (
    <div className="anim-fade-in flex items-start gap-3 rounded-2xl border border-[var(--warn)] bg-[var(--warn-bg)] px-4 py-3 text-sm text-[var(--warn)]">
      <Lock className="mt-0.5 size-5 shrink-0" aria-hidden />
      <div className="min-w-0 flex-1">
        <p className="font-bold">Locked: not in your plan</p>
        <p>{children ?? ctx.features[feature]?.hint}</p>
        {ctx.is_owner && (
          <Link href={`/office/${slug}/plan`} className="mt-1 inline-block font-semibold underline">
            See plans
          </Link>
        )}
      </div>
    </div>
  );
}

/* ------------------------------------------------------------------ row menu */

export type MenuAction = { label: string; icon?: LucideIcon; onClick: () => void; danger?: boolean; hidden?: boolean; disabled?: boolean; hint?: string };

/** "⋯" button with a small menu of row actions. Hides itself when every action is hidden. */
export function RowMenu({ actions, label = "More actions" }: { actions: MenuAction[]; label?: string }) {
  const [open, setOpen] = useState(false);
  const ref = useRef<HTMLDivElement>(null);
  const shown = actions.filter((a) => !a.hidden);

  useEffect(() => {
    if (!open) return;
    const close = (e: MouseEvent) => !ref.current?.contains(e.target as Node) && setOpen(false);
    const esc = (e: KeyboardEvent) => e.key === "Escape" && setOpen(false);
    document.addEventListener("mousedown", close);
    document.addEventListener("keydown", esc);
    return () => {
      document.removeEventListener("mousedown", close);
      document.removeEventListener("keydown", esc);
    };
  }, [open]);

  if (!shown.length) return null;
  return (
    <div ref={ref} className="relative inline-block">
      <button
        type="button"
        aria-label={label}
        aria-expanded={open}
        onClick={(e) => {
          e.stopPropagation();
          setOpen((o) => !o);
        }}
        className="grid size-9 place-items-center rounded-full text-[var(--muted)] transition hover:bg-[var(--chip)] hover:text-[var(--fg)]"
      >
        <Ellipsis className="size-5" aria-hidden />
      </button>
      {open && (
        <div role="menu" className="anim-scale-in absolute right-0 z-30 mt-1 min-w-52 origin-top-right overflow-hidden rounded-2xl border border-[var(--line)] bg-[var(--surface)] p-1 shadow-float">
          {shown.map(({ label: text, icon: Icon, onClick, danger, disabled, hint }) => (
            <button
              key={text}
              type="button"
              role="menuitem"
              disabled={disabled}
              title={hint}
              onClick={(e) => {
                e.stopPropagation();
                setOpen(false);
                onClick();
              }}
              className={`flex w-full items-center gap-2.5 rounded-xl px-3 py-2 text-left text-sm font-medium transition disabled:cursor-not-allowed disabled:opacity-45 ${danger ? "text-[var(--danger)] hover:bg-[var(--danger-bg)]" : "hover:bg-[var(--chip)]"}`}
            >
              {Icon && <Icon className="size-4 shrink-0" aria-hidden />}
              <span className="flex-1">
                {text}
                {disabled && hint && <span className="block text-xs font-normal text-[var(--muted)]">{hint}</span>}
              </span>
            </button>
          ))}
        </div>
      )}
    </div>
  );
}

/* ------------------------------------------------------------------ confirm */

/**
 * "Are you sure?" sheet. With `reason`, a text box must be filled (cancel order, ...);
 * `onConfirm` gets it. Errors stay in the sheet.
 */
export function Confirm({ title, text, confirmLabel = "Yes, continue", danger = true, reason, onConfirm, onClose, children }: { title: string; text?: React.ReactNode; confirmLabel?: string; danger?: boolean; reason?: { label: string; placeholder?: string; suggestions?: string[] }; onConfirm: (reason: string) => Promise<void>; onClose: () => void; children?: React.ReactNode }) {
  const form = useForm({ reason: "" });
  return (
    <FormSheet
      title={title}
      description={text}
      size="md"
      submitLabel={confirmLabel}
      danger={danger}
      busy={form.busy}
      error={form.error}
      onClose={onClose}
      onSubmit={() =>
        form.submit(async () => {
          if (reason && !form.values.reason.trim()) {
            form.setErrors({ reason: "Please write a reason." });
            throw new Error("Please write a reason.");
          }
          await onConfirm(form.values.reason.trim());
        })
      }
    >
      {reason && (
        <div className="flex flex-col gap-2">
          <TextArea label={reason.label} rows={2} value={form.values.reason} onChange={(v) => form.set("reason", v)} placeholder={reason.placeholder} error={form.errors.reason} maxLength={255} />
          {reason.suggestions && (
            <div className="flex flex-wrap gap-2">
              {reason.suggestions.map((s) => (
                <button key={s} type="button" className="rounded-full bg-[var(--chip)] px-3 py-1 text-xs font-semibold hover:bg-[var(--line)]" onClick={() => form.set("reason", s)}>
                  {s}
                </button>
              ))}
            </div>
          )}
        </div>
      )}
      {children}
    </FormSheet>
  );
}

/* ------------------------------------------------------------------ data table */

export type Column<Row> = {
  key: string;
  label: React.ReactNode;
  render: (row: Row) => React.ReactNode;
  /** Hidden on small screens: "sm" | "md" | "lg" | "xl". */
  from?: "sm" | "md" | "lg" | "xl";
  align?: "start" | "end" | "center";
  className?: string;
  /** Footer cell (totals). */
  foot?: React.ReactNode;
};

const FROM = { sm: "hidden sm:table-cell", md: "hidden md:table-cell", lg: "hidden lg:table-cell", xl: "hidden xl:table-cell" } as const;

export function DataTable<Row>({ rows, columns, rowKey, loading, error, onRetry, empty, onRowClick, actions, page, pages, total, onPage, footer, dense = false }: {
  rows: Row[] | null | undefined;
  columns: Column<Row>[];
  rowKey: (row: Row) => string | number;
  loading?: boolean;
  error?: string | null;
  onRetry?: () => void;
  empty: { icon: LucideIcon; title: string; text?: string; action?: React.ReactNode };
  onRowClick?: (row: Row) => void;
  actions?: (row: Row) => React.ReactNode;
  page?: number;
  pages?: number;
  total?: number;
  onPage?: (p: number) => void;
  footer?: boolean;
  dense?: boolean;
}) {
  const align = (a?: string) => (a === "end" ? "text-right" : a === "center" ? "text-center" : "text-left");
  const cell = dense ? "px-3 py-2.5" : "px-4 py-3.5";

  if (error && !rows) {
    return (
      <div className="flex flex-col gap-3">
        <Alert title="Could not load">{error}</Alert>
        {onRetry && (
          <Button tone="neutral" icon={RefreshCw} onClick={onRetry} className="self-start">
            Try again
          </Button>
        )}
      </div>
    );
  }

  if (!rows) {
    return (
      <div className="overflow-hidden rounded-3xl border border-[var(--line)] bg-[var(--surface)]">
        {Array.from({ length: 6 }).map((_, i) => (
          <div key={i} className="flex items-center gap-4 border-b border-[var(--line)] px-4 py-4 last:border-0">
            <div className="skeleton size-10 rounded-xl" />
            <div className="flex-1 space-y-2">
              <div className="skeleton h-3.5 w-1/3 rounded" />
              <div className="skeleton h-3 w-1/5 rounded" />
            </div>
            <div className="skeleton h-6 w-16 rounded-full" />
          </div>
        ))}
      </div>
    );
  }

  if (!rows.length) {
    return (
      <div className="flex flex-col items-center gap-4">
        <EmptyState icon={empty.icon} title={empty.title} text={empty.text} />
        {empty.action}
      </div>
    );
  }

  return (
    <div className="flex flex-col gap-3">
      {error && <Alert tone="warn">{error}</Alert>}
      <div className={`relative overflow-x-auto rounded-3xl border border-[var(--line)] bg-[var(--surface)] shadow-soft transition-opacity ${loading ? "opacity-60" : ""}`}>
        <table className="w-full border-collapse text-sm">
          <thead>
            <tr className="border-b border-[var(--line)] bg-[var(--surface-2)] text-xs font-semibold tracking-wide text-[var(--muted)] uppercase">
              {columns.map((c) => (
                <th key={c.key} scope="col" className={`${cell} font-semibold whitespace-nowrap ${align(c.align)} ${c.from ? FROM[c.from] : ""}`}>
                  {c.label}
                </th>
              ))}
              {actions && <th className={cell}><span className="sr-only">Actions</span></th>}
            </tr>
          </thead>
          <tbody>
            {rows.map((row) => (
              <tr
                key={rowKey(row)}
                onClick={onRowClick ? () => onRowClick(row) : undefined}
                className={`border-b border-[var(--line)] last:border-0 ${onRowClick ? "cursor-pointer transition hover:bg-[var(--surface-2)]" : ""}`}
              >
                {columns.map((c) => (
                  <td key={c.key} className={`${cell} align-middle ${align(c.align)} ${c.from ? FROM[c.from] : ""} ${c.className ?? ""}`}>
                    {c.render(row)}
                  </td>
                ))}
                {actions && (
                  <td className={`${cell} w-0 text-right whitespace-nowrap`} onClick={(e) => e.stopPropagation()}>
                    {actions(row)}
                  </td>
                )}
              </tr>
            ))}
          </tbody>
          {footer && (
            <tfoot>
              <tr className="border-t-2 border-[var(--line)] bg-[var(--surface-2)] font-bold">
                {columns.map((c) => (
                  <td key={c.key} className={`${cell} ${align(c.align)} ${c.from ? FROM[c.from] : ""}`}>
                    {c.foot}
                  </td>
                ))}
                {actions && <td />}
              </tr>
            </tfoot>
          )}
        </table>
      </div>
      {onPage && page !== undefined && pages !== undefined && (
        <div className="flex justify-end">
          <Pager page={page} pages={pages} total={total} onPage={onPage} />
        </div>
      )}
    </div>
  );
}

/* ------------------------------------------------------------------ filters */

/** Search box plus compact filters, above a table. */
export function FilterBar({ search, onSearch, placeholder = "Search", children }: { search?: string; onSearch?: (v: string) => void; placeholder?: string; children?: React.ReactNode }) {
  return (
    <div className="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
      {onSearch && <SearchInput value={search ?? ""} onChange={onSearch} placeholder={placeholder} className="sm:w-72" />}
      {children}
    </div>
  );
}

/** A small select used as a filter ("All branches", "Any status"). */
export function FilterSelect({ value, onChange, options, label }: { value: string; onChange: (v: string) => void; options: { value: string | number; label: string }[]; label: string }) {
  return (
    <label className="relative">
      <span className="sr-only">{label}</span>
      <select
        value={value}
        onChange={(e) => onChange(e.target.value)}
        className="h-11 w-full appearance-none rounded-2xl border border-[var(--line)] bg-[var(--surface)] pr-9 pl-3.5 text-sm font-semibold outline-none focus:border-[var(--brand)] focus:ring-4 focus:ring-[var(--ring)] sm:w-auto"
      >
        {options.map((o) => (
          <option key={o.value} value={o.value}>
            {o.label}
          </option>
        ))}
      </select>
      <ArrowDown className="pointer-events-none absolute top-1/2 right-3 size-3.5 -translate-y-1/2 text-[var(--muted)]" aria-hidden />
    </label>
  );
}

export function DateInput({ value, onChange, label }: { value: string; onChange: (v: string) => void; label: string }) {
  return (
    <label className="flex items-center gap-2 text-sm">
      <span className="font-semibold text-[var(--muted)]">{label}</span>
      <input type="date" value={value} onChange={(e) => onChange(e.target.value)} className="h-11 rounded-2xl border border-[var(--line)] bg-[var(--surface)] px-3 text-sm outline-none focus:border-[var(--brand)] focus:ring-4 focus:ring-[var(--ring)]" />
    </label>
  );
}

/** Keeps a search box from calling the server on every key. */
export function useDebounced<T>(value: T, ms = 300): T {
  const [debounced, setDebounced] = useState(value);
  useEffect(() => {
    const id = window.setTimeout(() => setDebounced(value), ms);
    return () => window.clearTimeout(id);
  }, [value, ms]);
  return debounced;
}

/* ------------------------------------------------------------------ reorder */

/** Drag (or arrows) to change the order of a list; saves the ids in order. */
export function ReorderSheet({ title, items, onSave, onClose }: { title: string; items: { id: number; label: string; sub?: string }[]; onSave: (ids: number[]) => Promise<void>; onClose: () => void }) {
  const [list, setList] = useState(items);
  const [drag, setDrag] = useState<number | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const move = (from: number, to: number) => {
    if (to < 0 || to >= list.length || from === to) return;
    const next = [...list];
    const [row] = next.splice(from, 1);
    next.splice(to, 0, row);
    setList(next);
  };

  return (
    <Sheet label={title} onClose={onClose} busy={busy} busyLabel="Saving the order...">
      <header className="pr-10">
        <h2 className="text-xl font-bold">{title}</h2>
        <p className="mt-1 text-sm text-[var(--muted)]">Drag the rows, or use the arrows. Guests and staff see this order.</p>
      </header>
      {error && <Alert>{error}</Alert>}
      <ol className="flex flex-col gap-1.5">
        {list.map((row, i) => (
          <li
            key={row.id}
            draggable
            onDragStart={() => setDrag(i)}
            onDragOver={(e) => {
              e.preventDefault();
              if (drag !== null && drag !== i) {
                move(drag, i);
                setDrag(i);
              }
            }}
            onDragEnd={() => setDrag(null)}
            className={`flex items-center gap-3 rounded-2xl border border-[var(--line)] bg-[var(--surface)] px-3 py-2.5 ${drag === i ? "opacity-50 ring-2 ring-[var(--brand)]" : ""}`}
          >
            <GripVertical className="size-4 shrink-0 cursor-grab text-[var(--muted)]" aria-hidden />
            <span className="w-6 text-xs font-bold text-[var(--muted)] tabular-nums">{i + 1}</span>
            <span className="min-w-0 flex-1">
              <span className="block truncate font-semibold">{row.label}</span>
              {row.sub && <span className="block truncate text-xs text-[var(--muted)]">{row.sub}</span>}
            </span>
            <button type="button" aria-label="Move up" disabled={i === 0} onClick={() => move(i, i - 1)} className="grid size-8 place-items-center rounded-full hover:bg-[var(--chip)] disabled:opacity-30">
              <ArrowUp className="size-4" />
            </button>
            <button type="button" aria-label="Move down" disabled={i === list.length - 1} onClick={() => move(i, i + 1)} className="grid size-8 place-items-center rounded-full hover:bg-[var(--chip)] disabled:opacity-30">
              <ArrowDown className="size-4" />
            </button>
          </li>
        ))}
      </ol>
      <div className="sticky -bottom-5 -mx-5 flex justify-end gap-2 border-t border-[var(--line)] bg-[var(--surface)] px-5 py-3 sm:-bottom-7 sm:-mx-7 sm:px-7">
        <Button tone="neutral" onClick={onClose}>
          Cancel
        </Button>
        <Button
          loading={busy}
          onClick={async () => {
            setBusy(true);
            setError(null);
            try {
              await onSave(list.map((r) => r.id));
              onClose();
            } catch (e) {
              setError(errorText(e));
            } finally {
              setBusy(false);
            }
          }}
        >
          Save order
        </Button>
      </div>
    </Sheet>
  );
}

/* ------------------------------------------------------------------ small bits */

/** A loading block for a whole page section. */
export function Skeleton({ className = "h-40" }: { className?: string }) {
  return <div className={`skeleton rounded-3xl ${className}`} />;
}

/** Inline problem with a retry button. */
export function LoadError({ error, onRetry }: { error: string; onRetry: () => void }) {
  return (
    <div className="flex flex-col items-start gap-3">
      <Alert title="Could not load">{error}</Alert>
      <Button tone="neutral" icon={RefreshCw} onClick={onRetry}>
        Try again
      </Button>
    </div>
  );
}

export function Muted({ children }: { children: React.ReactNode }) {
  return <span className="text-[var(--muted)]">{children}</span>;
}

/** Two-line cell: bold first line, muted second. */
export function TwoLine({ title, sub, strong = true }: { title: React.ReactNode; sub?: React.ReactNode; strong?: boolean }) {
  return (
    <span className="block min-w-0">
      <span className={`block truncate ${strong ? "font-semibold" : ""}`}>{title}</span>
      {sub && <span className="block truncate text-xs text-[var(--muted)]">{sub}</span>}
    </span>
  );
}

export function WarnNote({ children }: { children: React.ReactNode }) {
  return (
    <p className="flex items-start gap-2 rounded-2xl bg-[var(--warn-bg)] px-3 py-2 text-xs font-medium text-[var(--warn)]">
      <AlertTriangle className="mt-0.5 size-3.5 shrink-0" aria-hidden />
      {children}
    </p>
  );
}

/** One fact in a detail sheet's summary strip (label, value, small second line). */
export function Fact({ label, value, sub }: { label: string; value: React.ReactNode; sub?: React.ReactNode }) {
  return (
    <div className="min-w-0">
      <dt className="text-xs font-semibold text-[var(--muted)]">{label}</dt>
      <dd className="truncate font-semibold">{value || "—"}</dd>
      {sub && <dd className="truncate text-xs text-[var(--muted)]">{sub}</dd>}
    </div>
  );
}
