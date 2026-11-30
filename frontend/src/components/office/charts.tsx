"use client";

/*
 * Small SVG charts for the back office (no chart library): bars, a line against the period
 * before, a donut and a sparkline. Colours come from the theme tokens, so dark mode works.
 */

import { useState } from "react";

const SERIES = ["var(--brand)", "#3b82f6", "var(--accent)", "var(--muted)", "var(--rose)"];

/** Vertical bars with a hover label. `format` turns a value into text. */
export function BarChart({ data, format, height = 220 }: { data: { label: string; value: number; sub?: string }[]; format: (v: number) => string; height?: number }) {
  const [hover, setHover] = useState<number | null>(null);
  const max = Math.max(1, ...data.map((d) => d.value));
  const active = hover !== null ? data[hover] : null;

  return (
    <div className="flex flex-col gap-2">
      <div className="h-6 text-sm">
        {active ? (
          <span>
            <span className="font-bold">{format(active.value)}</span> <span className="text-[var(--muted)]">· {active.label}{active.sub ? ` · ${active.sub}` : ""}</span>
          </span>
        ) : (
          <span className="text-[var(--muted)]">Point at a bar to see its day.</span>
        )}
      </div>
      <div className="flex items-end gap-1 sm:gap-1.5" style={{ height }} role="img" aria-label="Bar chart">
        {data.map((d, i) => (
          <div key={d.label + i} className="flex h-full min-w-0 flex-1 flex-col items-center justify-end gap-1.5" onMouseEnter={() => setHover(i)} onMouseLeave={() => setHover(null)} onClick={() => setHover(i)}>
            <div
              className={`w-full rounded-t-lg transition-all ${hover === i ? "bg-[var(--brand-strong)]" : "bg-[var(--brand)]"} ${d.value === 0 ? "opacity-25" : ""}`}
              style={{ height: `${Math.max(2, (d.value / max) * 100)}%` }}
              title={`${d.label}: ${format(d.value)}`}
            />
          </div>
        ))}
      </div>
      <div className="flex gap-1 sm:gap-1.5">
        {data.map((d, i) => (
          <span key={d.label + i} className={`min-w-0 flex-1 truncate text-center text-[10px] text-[var(--muted)] sm:text-xs ${data.length > 10 && i % 2 ? "invisible sm:visible" : ""}`}>
            {d.label}
          </span>
        ))}
      </div>
    </div>
  );
}

/** Two lines: this period (filled) and the period before (dashed). */
export function CompareLine({ labels, now, before, format, height = 240 }: { labels: string[]; now: number[]; before: number[]; format: (v: number) => string; height?: number }) {
  const [hover, setHover] = useState<number | null>(null);
  const w = 600;
  const h = 200;
  const max = Math.max(1, ...now, ...before);
  const x = (i: number) => (labels.length <= 1 ? w / 2 : (i * w) / (labels.length - 1));
  const y = (v: number) => h - (v / max) * (h - 10);
  const path = (values: number[]) => values.map((v, i) => `${i ? "L" : "M"}${x(i).toFixed(1)},${y(v).toFixed(1)}`).join(" ");

  return (
    <div className="flex flex-col gap-2">
      <div className="flex flex-wrap items-center gap-4 text-sm">
        <span className="flex items-center gap-1.5">
          <span className="h-1 w-4 rounded bg-[var(--brand)]" /> This period
        </span>
        <span className="flex items-center gap-1.5 text-[var(--muted)]">
          <span className="h-0 w-4 border-t-2 border-dashed border-[var(--muted)]" /> Period before
        </span>
        {hover !== null && (
          <span className="ml-auto">
            <span className="font-bold">{format(now[hover] ?? 0)}</span> <span className="text-[var(--muted)]">vs {format(before[hover] ?? 0)} · {labels[hover]}</span>
          </span>
        )}
      </div>
      <svg viewBox={`0 0 ${w} ${h}`} preserveAspectRatio="none" style={{ height }} className="w-full overflow-visible" role="img" aria-label="Line chart" onMouseLeave={() => setHover(null)}>
        <path d={`${path(now)} L${x(now.length - 1)},${h} L0,${h} Z`} fill="var(--brand)" opacity={0.12} />
        <path d={path(before)} fill="none" stroke="var(--muted)" strokeWidth={2} strokeDasharray="6 4" vectorEffect="non-scaling-stroke" />
        <path d={path(now)} fill="none" stroke="var(--brand)" strokeWidth={2.5} vectorEffect="non-scaling-stroke" />
        {labels.map((_, i) => (
          <rect key={i} x={x(i) - w / labels.length / 2} y={0} width={w / labels.length} height={h} fill="transparent" onMouseEnter={() => setHover(i)} />
        ))}
        {hover !== null && <line x1={x(hover)} x2={x(hover)} y1={0} y2={h} stroke="var(--line)" strokeWidth={1} vectorEffect="non-scaling-stroke" />}
      </svg>
      <div className="flex justify-between text-[10px] text-[var(--muted)] sm:text-xs">
        <span>{labels[0]}</span>
        <span>{labels[Math.floor(labels.length / 2)]}</span>
        <span>{labels[labels.length - 1]}</span>
      </div>
    </div>
  );
}

/** Donut with a legend (payment methods). */
export function Donut({ data, format }: { data: { label: string; value: number }[]; format: (v: number) => string }) {
  const total = data.reduce((s, d) => s + Math.max(0, d.value), 0);
  const r = 42;
  const c = 2 * Math.PI * r;
  let offset = 0;

  return (
    <div className="flex flex-col items-center gap-5 sm:flex-row">
      <svg viewBox="0 0 100 100" className="size-40 shrink-0 -rotate-90" role="img" aria-label="Donut chart">
        <circle cx={50} cy={50} r={r} fill="none" stroke="var(--chip)" strokeWidth={14} />
        {total > 0 &&
          data.map((d, i) => {
            const len = (Math.max(0, d.value) / total) * c;
            const el = <circle key={d.label} cx={50} cy={50} r={r} fill="none" stroke={SERIES[i % SERIES.length]} strokeWidth={14} strokeDasharray={`${len} ${c - len}`} strokeDashoffset={-offset} />;
            offset += len;
            return el;
          })}
      </svg>
      <ul className="flex w-full flex-col gap-2 text-sm">
        {data.map((d, i) => (
          <li key={d.label} className="flex items-center gap-2">
            <span className="size-3 rounded-full" style={{ background: SERIES[i % SERIES.length] }} />
            <span className="flex-1">{d.label}</span>
            <span className="font-semibold tabular-nums">{format(d.value)}</span>
            <span className="w-10 text-right text-xs text-[var(--muted)] tabular-nums">{total ? Math.round((d.value * 100) / total) : 0}%</span>
          </li>
        ))}
      </ul>
    </div>
  );
}

/** Tiny line for a stat card. */
export function Sparkline({ values, className = "h-8 w-24" }: { values: number[]; className?: string }) {
  if (values.length < 2) return null;
  const max = Math.max(1, ...values);
  const pts = values.map((v, i) => `${((i * 100) / (values.length - 1)).toFixed(1)},${(30 - (v / max) * 28).toFixed(1)}`).join(" ");
  return (
    <svg viewBox="0 0 100 30" preserveAspectRatio="none" className={className} aria-hidden>
      <polyline points={pts} fill="none" stroke="var(--brand)" strokeWidth={2.5} vectorEffect="non-scaling-stroke" strokeLinejoin="round" />
    </svg>
  );
}

/** Weekday × hour grid, darker = more orders. */
export function HeatGrid({ hours, rows }: { hours: number[]; rows: number[][] }) {
  const days = ["Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"];
  const max = Math.max(1, ...rows.flat());
  return (
    <div className="overflow-x-auto">
      <table className="border-separate border-spacing-1 text-[10px]">
        <thead>
          <tr>
            <th />
            {hours.map((h) => (
              <th key={h} className="w-6 font-medium text-[var(--muted)]">
                {h}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {rows.map((row, d) => (
            <tr key={d}>
              <th className="pr-1 text-right font-medium text-[var(--muted)]">{days[d]}</th>
              {row.map((count, i) => (
                <td key={i} title={`${days[d]} ${hours[i]}:00 · ${count} orders`} className="size-6 rounded-md" style={{ background: count ? `color-mix(in srgb, var(--brand) ${Math.max(12, Math.round((count / max) * 100))}%, transparent)` : "var(--chip)" }} />
              ))}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
