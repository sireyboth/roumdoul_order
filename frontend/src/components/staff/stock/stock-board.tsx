"use client";

import { useCallback, useEffect, useMemo, useState } from "react";
import { AlertTriangle, Boxes, CalendarClock, ClipboardCheck, History, Package, PackageOpen, PackagePlus, SearchX, Trash2, Truck } from "lucide-react";
import { useStaffData } from "@/hooks/use-staff-data";
import { useToast } from "@/hooks/use-toast";
import { daysUntil, loadSession, shortDate, type StockAlert, type StockItem, type StockState } from "@/lib/staff";
import { formatMoney } from "@/lib/money";
import Toast from "../../toast";
import { Alert, Badge, Button, Chip, EmptyState, SearchInput, Tabs, type TabItem } from "../../ui";
import { BackLink, PAGE, SignedOutScreen } from "../chrome";
import CountSheet from "./count-sheet";
import HistoryPane from "./history-pane";
import ItemSheet from "./item-sheet";
import ItemsPane from "./items-pane";
import ReceiveSheet from "./receive-sheet";
import SuppliersPane from "./suppliers-pane";
import WasteSheet from "./waste-sheet";
import { CardGridSkeleton, STATUS } from "./parts";

type View = "stock" | "items" | "suppliers" | "history";

type Open =
  | { kind: "receive"; item?: number | null }
  | { kind: "waste"; item?: number | null; batch?: number | null }
  | { kind: "count"; item?: number | null }
  | { kind: "item"; item: number }
  | null;

const LEVELS = [
  { key: "high", label: "High", dot: "bg-[var(--danger)]", tone: "danger" },
  { key: "medium", label: "Medium", dot: "bg-[var(--warn)]", tone: "warn" },
  { key: "low", label: "Low", dot: "bg-[var(--accent)]", tone: "accent" },
] as const;

/**
 * The staff Stock screen. Staff do all the stock work here; the owner only watches in the
 * back office. Tabs:
 * - Stock: alerts (High / Medium / Low), every item with how much is left and which batch
 *   to use first, Stock in / Waste / Count always one tap away. Refreshes every 30 s.
 * - Items, Suppliers (owner, manager, stock keeper): add, edit, hide; Excel import / export.
 * - History: every stock change at this branch.
 */
export default function StockBoard({ branchId }: { branchId: number }) {
  const { data: state, error, signedOut: loadSignedOut, reload: load } = useStaffData<StockState>(`branches/${branchId}/stock`, { pollMs: 30_000, errorText: "Can't load the stock." });
  const [signedOutLater, setSignedOut] = useState(false);
  const signedOut = loadSignedOut || signedOutLater;
  const onSignedOut = useCallback(() => setSignedOut(true), []);
  const [view, setView] = useState<View>("stock");
  const [editItem, setEditItem] = useState<number | null>(null);
  const [open, setOpen] = useState<Open>(null);
  const [tab, setTab] = useState<"high" | "medium" | "low">("high");
  const [search, setSearch] = useState("");
  const [group, setGroup] = useState<string | null>(null);
  const [attention, setAttention] = useState(false);
  const { toast, show: showToast, dismiss: dismissToast } = useToast();
  const [branchName, setBranchName] = useState("");

  useEffect(() => {
    const b = loadSession()?.branches.find((x) => x.id === branchId);
    const first = window.setTimeout(() => setBranchName(b ? `${b.company} · ${b.name}` : ""), 0);
    return () => window.clearTimeout(first);
  }, [branchId]);

  // The first tab that has something in it.
  useEffect(() => {
    if (!state) return;
    const c = state.alert_counts;
    const first = window.setTimeout(() => setTab((t) => (c[t] > 0 ? t : c.high > 0 ? "high" : c.medium > 0 ? "medium" : c.low > 0 ? "low" : t)), 0);
    return () => window.clearTimeout(first);
  }, [state]);

  const groups = useMemo(() => [...new Set((state?.ingredients ?? []).map((i) => i.group).filter((g): g is string => Boolean(g)))], [state]);
  const shown = useMemo(() => {
    const needle = search.trim().toLowerCase();
    return (state?.ingredients ?? []).filter(
      (i) =>
        (!group || i.group === group) &&
        (!attention || i.status !== "ok" || state?.alerts.some((a) => a.ingredient_id === i.id)) &&
        (!needle || `${i.name} ${i.name_km ?? ""} ${i.group ?? ""}`.toLowerCase().includes(needle)),
    );
  }, [state, search, group, attention]);

  if (signedOut) return <SignedOutScreen />;

  const done = async (message: string) => {
    await load();
    setOpen(null);
    showToast(message);
  };
  const views: TabItem<View>[] = [
    { key: "stock", label: "Stock", icon: Package },
    ...(state?.can_manage
      ? ([
          { key: "items", label: "Items", icon: Boxes },
          { key: "suppliers", label: "Suppliers", icon: Truck },
        ] as TabItem<View>[])
      : []),
    { key: "history", label: "History", icon: History },
  ];
  const switchView = (v: View) => {
    setEditItem(null);
    setView(v);
  };
  const alerts = state?.alerts.filter((a) => a.level === tab) ?? [];
  const totalValue = (state?.ingredients ?? []).reduce((sum, i) => sum + Math.max(0, i.value), 0);

  return (
    <main className="flex min-h-dvh flex-col pb-28 lg:pb-10">
      <header className="sticky top-0 z-20 border-b border-[var(--line)] bg-[var(--surface)]/85 backdrop-blur-md">
        <div className={`${PAGE} flex flex-wrap items-center gap-3 py-3`}>
          <BackLink />
          <span className="grid size-10 place-items-center rounded-2xl bg-[var(--brand-soft)] text-[var(--brand)]">
            <Package className="size-5" aria-hidden />
          </span>
          <div className="min-w-0 flex-1">
            <h1 className="text-xl leading-tight font-bold tracking-tight">Stock</h1>
            <p className="truncate text-xs text-[var(--muted)]">{branchName}</p>
          </div>
          <div className={`hidden gap-2 ${view === "stock" ? "lg:flex" : ""}`}>
            <Button icon={PackagePlus} onClick={() => setOpen({ kind: "receive" })}>Stock in</Button>
            <Button tone="neutral" icon={ClipboardCheck} onClick={() => setOpen({ kind: "count" })}>Count</Button>
            <Button tone="neutral" icon={Trash2} onClick={() => setOpen({ kind: "waste" })}>Waste</Button>
          </div>
        </div>
        <div className={`${PAGE} pb-3`}>
          <Tabs label="Stock screens" tabs={views} value={view} onChange={switchView} className="lg:max-w-2xl" />
        </div>
      </header>

      {view === "items" && (
        <div className={`${PAGE} pt-5`}>
          <ItemsPane branchId={branchId} openItem={editItem} onChanged={load} onSignedOut={onSignedOut} onToast={showToast} />
        </div>
      )}
      {view === "suppliers" && (
        <div className={`${PAGE} pt-5`}>
          <SuppliersPane branchId={branchId} onChanged={load} onSignedOut={onSignedOut} onToast={showToast} />
        </div>
      )}
      {view === "history" && (
        <div className={`${PAGE} pt-5`}>
          <HistoryPane branchId={branchId} items={state?.ingredients ?? []} onSignedOut={onSignedOut} />
        </div>
      )}

      {view === "stock" && (
      <div className={`${PAGE} flex flex-col gap-6 pt-5 lg:grid lg:grid-cols-[1fr_380px] lg:items-start`}>
        <section className="order-2 flex flex-col gap-4 lg:order-1">
          {error && <Alert>{error}</Alert>}

          <div className="flex flex-col gap-3">
            <SearchInput value={search} onChange={setSearch} placeholder="Search items" />
            <div className="flex gap-2 overflow-x-auto pb-1">
              <Chip active={attention} onClick={() => setAttention(!attention)} icon={AlertTriangle}>Needs attention</Chip>
              <Chip active={group === null} onClick={() => setGroup(null)}>All</Chip>
              {groups.map((g) => (
                <Chip key={g} active={group === g} onClick={() => setGroup(g === group ? null : g)}>{g}</Chip>
              ))}
            </div>
          </div>

          {!state ? (
            <CardGridSkeleton />
          ) : state.ingredients.length === 0 ? (
            <EmptyState icon={PackageOpen} title="No stock items yet" text={state.can_manage ? "Add them under Items (one by one or from Excel)." : "A manager or stock keeper adds them under Items."} />
          ) : shown.length === 0 ? (
            <EmptyState icon={SearchX} title="Nothing found" />
          ) : (
            <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
              {shown.map((item, i) => (
                <li key={item.id} className="anim-fade-up" style={{ "--i": Math.min(i, 12) } as React.CSSProperties}>
                  <ItemCard item={item} today={state.today} onOpen={() => setOpen({ kind: "item", item: item.id })} />
                </li>
              ))}
            </ul>
          )}
          {state && state.ingredients.length > 0 && (
            <p className="text-xs text-[var(--muted)]">
              {state.ingredients.length} items · stock value {formatMoney(totalValue, state.currency)}
            </p>
          )}
        </section>

        <aside className="order-1 flex flex-col gap-3 rounded-3xl border border-[var(--line)] bg-[var(--surface)] p-4 shadow-soft lg:sticky lg:top-24 lg:order-2">
          <div className="flex items-center justify-between">
            <h2 className="font-bold">Alerts</h2>
            <CalendarClock className="size-4 text-[var(--muted)]" aria-hidden />
          </div>
          <Tabs
            label="Alert level"
            value={tab}
            onChange={setTab}
            tabs={LEVELS.map((l) => ({ key: l.key, label: l.label, dot: l.dot, count: state?.alert_counts[l.key] ?? 0 }))}
          />
          <ul className="flex max-h-[50dvh] flex-col gap-1 overflow-y-auto lg:max-h-[60dvh]">
            {alerts.length === 0 ? (
              <li className="py-6 text-center text-sm text-[var(--muted)]">{state ? "Nothing here. All good." : "Loading..."}</li>
            ) : (
              alerts.map((a, i) => <AlertRow key={`${a.ingredient_id}-${a.batch_id ?? a.kind}-${i}`} alert={a} onOpen={() => setOpen({ kind: "item", item: a.ingredient_id })} onThrow={() => setOpen({ kind: "waste", item: a.ingredient_id, batch: a.batch_id })} />)
            )}
          </ul>
        </aside>
      </div>
      )}

      {/* Phones and tablets: the three actions always under the thumb. */}
      <nav className={`${view === "stock" ? "" : "hidden"} fixed inset-x-0 bottom-0 z-30 border-t border-[var(--line)] bg-[var(--surface)]/95 px-4 pt-3 pb-[calc(env(safe-area-inset-bottom,0px)+12px)] backdrop-blur-md lg:hidden`}>
        <div className="mx-auto flex max-w-xl gap-2">
          <Button icon={PackagePlus} className="h-12 flex-1 px-3" onClick={() => setOpen({ kind: "receive" })}>Stock in</Button>
          <Button tone="neutral" icon={ClipboardCheck} className="h-12 flex-1 px-3" onClick={() => setOpen({ kind: "count" })}>Count</Button>
          <Button tone="neutral" icon={Trash2} className="h-12 flex-1 px-3" onClick={() => setOpen({ kind: "waste" })}>Waste</Button>
        </div>
      </nav>

      <Toast toast={toast} onClose={dismissToast} />

      {state && open?.kind === "receive" && <ReceiveSheet branchId={branchId} state={state} startWith={open.item} onDone={load} onClose={() => setOpen(null)} />}
      {state && open?.kind === "waste" && <WasteSheet branchId={branchId} state={state} startWith={open.item} startBatch={open.batch} onDone={done} onClose={() => setOpen(null)} />}
      {state && open?.kind === "count" && <CountSheet branchId={branchId} state={state} startWith={open.item} onDone={done} onClose={() => setOpen(null)} />}
      {state && open?.kind === "item" && (() => {
        const item = state.ingredients.find((i) => i.id === open.item);
        return item ? (
          <ItemSheet
            branchId={branchId}
            item={item}
            today={state.today}
            onClose={() => setOpen(null)}
            onAction={(kind, batch) => setOpen(kind === "waste" ? { kind, item: item.id, batch } : { kind, item: item.id })}
            onEdit={
              state.can_manage
                ? () => {
                    setOpen(null);
                    setEditItem(item.id);
                    setView("items");
                  }
                : undefined
            }
          />
        ) : null;
      })()}
    </main>
  );
}

function ItemCard({ item, today, onOpen }: { item: StockItem; today: string; onOpen: () => void }) {
  const status = STATUS[item.status];
  // Bar: full at twice the minimum (or always full when no minimum is set and there is stock).
  const fill = item.quantity <= 0 ? 0 : item.min_level > 0 ? Math.min(100, Math.round((item.quantity * 50) / item.min_level)) : 100;
  const first = item.use_first;
  const days = first?.expires_on ? daysUntil(first.expires_on, today) : null;

  return (
    <button
      type="button"
      onClick={onOpen}
      className="flex h-full w-full flex-col gap-3 rounded-3xl border border-[var(--line)] bg-[var(--surface)] p-4 text-left shadow-soft transition hover:-translate-y-0.5 hover:shadow-card active:scale-[0.99]"
    >
      <span className="flex items-start gap-2">
        <span className="min-w-0 flex-1">
          <span className="block truncate font-semibold">{item.name}</span>
          <span className="block truncate text-xs text-[var(--muted)]">{[item.name_km, item.group].filter(Boolean).join(" · ") || item.base_unit}</span>
        </span>
        {item.status !== "ok" && <Badge tone={status.badge}>{status.label}</Badge>}
      </span>
      <span className={`text-2xl font-bold tracking-tight tabular-nums ${item.quantity <= 0 ? "text-[var(--danger)]" : ""}`}>{item.quantity_text}</span>
      <span className="h-1.5 overflow-hidden rounded-full bg-[var(--chip)]">
        <span className={`block h-full rounded-full ${status.bar}`} style={{ width: `${fill}%` }} />
      </span>
      {first ? (
        <span className={`text-xs ${days !== null && days <= 3 ? "font-semibold text-[var(--danger)]" : "text-[var(--muted)]"}`}>
          Use first: {first.code}
          {first.expires_on ? ` · ${days !== null && days < 0 ? "expired" : "use by"} ${shortDate(first.expires_on)}` : ""}
        </span>
      ) : (
        <span className="text-xs text-[var(--muted)]">{item.min_text ? `Minimum ${item.min_text}` : " "}</span>
      )}
    </button>
  );
}

function AlertRow({ alert, onOpen, onThrow }: { alert: StockAlert; onOpen: () => void; onThrow: () => void }) {
  const dot = LEVELS.find((l) => l.key === alert.level)?.dot ?? "";
  return (
    <li className="flex items-center gap-2 rounded-2xl px-2 py-2 hover:bg-[var(--chip)]">
      <button type="button" onClick={onOpen} className="flex min-w-0 flex-1 items-start gap-3 text-left">
        <span className={`mt-1.5 size-2.5 shrink-0 rounded-full ${dot}`} aria-hidden />
        <span className="min-w-0">
          <span className="block truncate text-sm font-semibold">{alert.ingredient} · {alert.title}</span>
          <span className="block truncate text-xs text-[var(--muted)]">{alert.text}</span>
        </span>
      </button>
      {alert.kind === "expired" && alert.batch_id && (
        <Button size="sm" tone="danger" icon={Trash2} onClick={onThrow}>Throw away</Button>
      )}
    </li>
  );
}
