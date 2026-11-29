"use client";

/*
 * The frame every "Manage order" quarter uses: title, search box, a list that is paged
 * to fit the space (no scrolling), and an optional side column (cart, totals).
 */

import { useEffect, useState } from "react";
import { ChevronLeft, ChevronRight, Search, X, type LucideIcon } from "lucide-react";

/** Slices a list into pages. The page is clamped, so a shrinking list never shows an empty page. */
export function usePaged<T>(list: T[], perPage: number) {
  const [wanted, setPage] = useState(0);
  const size = Math.max(1, perPage);
  const pages = Math.max(1, Math.ceil(list.length / size));
  const page = Math.min(wanted, pages - 1);
  return { page, pages, setPage, rows: list.slice(page * size, page * size + size) };
}

/**
 * Pages for cards of different heights laid out in `cols` columns: each grid row is as tall as its
 * tallest card, and a page takes as many rows as fit in `boxH`. Before the box is measured, one row per page.
 */
export function usePackedPages<T>(list: T[], heights: number[], cols: number, boxH: number, gap = 8) {
  const [wanted, setPage] = useState(0);
  const step = Math.max(1, cols);
  const starts: number[] = [0];
  let used = 0;
  for (let i = 0; i < list.length; i += step) {
    const rowH = Math.max(0, ...heights.slice(i, i + step));
    if (used > 0 && (boxH <= 0 || used + gap + rowH > boxH)) {
      starts.push(i);
      used = rowH;
    } else {
      used += (used > 0 ? gap : 0) + rowH;
    }
  }
  const pages = starts.length;
  const page = Math.min(wanted, pages - 1);
  const end = page + 1 < pages ? starts[page + 1] : list.length;
  return { page, pages, setPage, rows: list.slice(starts[page], end) };
}

/** Live width and height of an element (pass the returned setter as its `ref`). */
export function useSize<T extends HTMLElement>() {
  const [el, setEl] = useState<T | null>(null);
  const [size, setSize] = useState({ w: 0, h: 0 });
  useEffect(() => {
    if (!el) return;
    const observer = new ResizeObserver(([entry]) => {
      const { width, height } = entry.contentRect;
      setSize((s) => (Math.round(s.w) === Math.round(width) && Math.round(s.h) === Math.round(height) ? s : { w: width, h: height }));
    });
    observer.observe(el);
    return () => observer.disconnect();
  }, [el]);
  return [setEl, size] as const;
}

/** How many fixed-size tiles fit in the box: columns from the width, rows from the height. */
export function fit(size: { w: number; h: number }, tile: { minW: number; h: number }, gap = 8) {
  const cols = Math.max(1, Math.floor((size.w + gap) / (tile.minW + gap)));
  const rows = Math.max(1, Math.floor((size.h + gap) / (tile.h + gap)));
  return { cols, rows, perPage: cols * rows };
}

/** Case-insensitive "every word appears somewhere in these texts". */
export function matches(query: string, texts: (string | number | null | undefined)[]): boolean {
  const words = query.trim().toLowerCase().split(/\s+/).filter(Boolean);
  if (words.length === 0) return true;
  const hay = texts.filter((t) => t !== null && t !== undefined).join(" ").toLowerCase();
  return words.every((w) => hay.includes(w));
}

export function Pane({
  icon: Icon,
  tone,
  title,
  count,
  tools,
  search,
  onSearch,
  placeholder,
  toolbar,
  bodyRef,
  pager,
  aside,
  className = "",
  children,
}: {
  icon: LucideIcon;
  tone: "brand" | "accent" | "neutral" | "dark";
  title: string;
  count?: React.ReactNode;
  /** Extra controls next to the title (e.g. "This table / All"). */
  tools?: React.ReactNode;
  search: string;
  onSearch: (value: string) => void;
  placeholder: string;
  /** A row under the search box (e.g. category chips). */
  toolbar?: React.ReactNode;
  /** Measures the list area, so the pane can page exactly what fits. */
  bodyRef?: (el: HTMLDivElement | null) => void;
  pager: { page: number; pages: number; setPage: (p: number) => void };
  /** Side column on wider panes, under the list on phones (cart, totals, pay). */
  aside?: React.ReactNode;
  className?: string;
  children: React.ReactNode;
}) {
  const tile = {
    brand: "bg-[var(--brand-soft)] text-[var(--brand)]",
    accent: "bg-[var(--accent-soft)] text-[var(--warn)]",
    neutral: "bg-[var(--chip)] text-[var(--fg)]",
    dark: "bg-[var(--fg)] text-[var(--surface)]",
  }[tone];

  return (
    <section aria-label={title} className={`min-h-0 flex-col gap-3 overflow-hidden rounded-3xl bg-[var(--surface)] p-3 shadow-soft ring-1 ring-[var(--line)] sm:p-4 ${className}`}>
      <div className="flex shrink-0 flex-wrap items-center gap-2">
        <span className={`grid size-9 shrink-0 place-items-center rounded-xl ${tile}`}>
          <Icon className="size-[18px]" aria-hidden />
        </span>
        <h2 className="text-lg font-bold tracking-tight">{title}</h2>
        {count}
        <div className="ml-auto flex items-center gap-2">{tools}</div>
      </div>

      <div className="flex min-h-0 flex-1 flex-col gap-3 md:flex-row">
        <div className="flex min-h-0 min-w-0 flex-1 flex-col gap-2.5">
          <label className="relative block shrink-0">
            <span className="sr-only">Search {title}</span>
            <Search className="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-[var(--muted)]" aria-hidden />
            <input
              type="search"
              value={search}
              onChange={(e) => {
                onSearch(e.target.value);
                pager.setPage(0);
              }}
              placeholder={placeholder}
              className="h-10 w-full rounded-2xl border border-[var(--line)] bg-[var(--surface-2)] pr-9 pl-10 text-sm outline-none transition placeholder:text-[var(--muted)] focus:border-[var(--brand)] focus:ring-4 focus:ring-[var(--ring)] [&::-webkit-search-cancel-button]:hidden"
            />
            {search && (
              <button
                type="button"
                aria-label="Clear search"
                onClick={() => {
                  onSearch("");
                  pager.setPage(0);
                }}
                className="absolute top-1/2 right-2 grid size-7 -translate-y-1/2 place-items-center rounded-full text-[var(--muted)] transition hover:bg-[var(--chip)]"
              >
                <X className="size-4" aria-hidden />
              </button>
            )}
          </label>
          {toolbar && <div className="shrink-0">{toolbar}</div>}

          {/* Paged to fit: normally nothing to scroll. It can still scroll if one card is unusually tall. */}
          <div ref={bodyRef} className="min-h-0 flex-1 overflow-y-auto">
            {children}
          </div>

          <Pager {...pager} />
        </div>

        {aside && <div className="flex max-h-[45%] shrink-0 flex-col gap-2 md:max-h-none md:w-[290px] xl:w-[300px]">{aside}</div>}
      </div>
    </section>
  );
}

function Pager({ page, pages, setPage }: { page: number; pages: number; setPage: (p: number) => void }) {
  const btn =
    "grid size-8 place-items-center rounded-xl border border-[var(--line)] bg-[var(--surface)] transition hover:bg-[var(--surface-2)] active:scale-95 disabled:pointer-events-none disabled:opacity-30";
  return (
    <nav aria-label="Pages" className="flex shrink-0 items-center justify-center gap-2">
      <button type="button" aria-label="Previous page" disabled={page === 0} onClick={() => setPage(page - 1)} className={btn}>
        <ChevronLeft className="size-4" aria-hidden />
      </button>
      <span className="min-w-16 text-center text-sm font-semibold tabular-nums text-[var(--muted)]">
        {page + 1} / {pages}
      </span>
      <button type="button" aria-label="Next page" disabled={page >= pages - 1} onClick={() => setPage(page + 1)} className={btn}>
        <ChevronRight className="size-4" aria-hidden />
      </button>
    </nav>
  );
}

export function PaneEmpty({ icon: Icon, text }: { icon: LucideIcon; text: string }) {
  return (
    <div className="anim-fade-in flex h-full min-h-24 flex-col items-center justify-center gap-2 rounded-2xl border border-dashed border-[var(--line)] p-4 text-center text-sm text-[var(--muted)]">
      <Icon className="size-6 opacity-60" aria-hidden />
      {text}
    </div>
  );
}
