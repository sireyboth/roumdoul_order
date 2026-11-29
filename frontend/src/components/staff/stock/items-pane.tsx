"use client";

import { useEffect, useMemo, useState } from "react";
import { EyeOff, FileSpreadsheet, PackageOpen, Pencil, Plus, SearchX } from "lucide-react";
import { useStaffData } from "@/hooks/use-staff-data";
import { type StockEditItem, type StockItemsData } from "@/lib/staff";
import { Alert, Badge, Button, Chip, EmptyState, SearchInput } from "../../ui";
import ExcelSheet from "./excel-sheet";
import ItemFormSheet from "./item-form-sheet";
import { CardGridSkeleton } from "./parts";

/**
 * Items tab (owner, manager, stock keeper): every stock item, also hidden ones, with
 * New item, Edit and Excel import / export.
 */
export default function ItemsPane({
  branchId,
  openItem,
  onChanged,
  onSignedOut,
  onToast,
}: {
  branchId: number;
  /** Open this item's edit form right away (from the item sheet's "Edit item"). */
  openItem?: number | null;
  onChanged: () => Promise<unknown>;
  onSignedOut: () => void;
  onToast: (message: string) => void;
}) {
  const { data, error, signedOut, reload } = useStaffData<StockItemsData>(`branches/${branchId}/stock/items`, { errorText: "Can't load the items." });
  const [search, setSearch] = useState("");
  const [hidden, setHidden] = useState(false);
  const [editing, setEditing] = useState<StockEditItem | "new" | null>(null);
  const [excel, setExcel] = useState(false);
  const [opened, setOpened] = useState(false);

  useEffect(() => {
    if (signedOut) onSignedOut();
  }, [signedOut, onSignedOut]);

  // "Edit item" from the stock list: open that item's form once the list is here.
  useEffect(() => {
    if (!data || opened || !openItem) return;
    const found = data.items.find((i) => i.id === openItem);
    const id = window.setTimeout(() => {
      setOpened(true);
      if (found) setEditing(found);
    }, 0);
    return () => window.clearTimeout(id);
  }, [data, openItem, opened]);

  const shown = useMemo(() => {
    const needle = search.trim().toLowerCase();
    return (data?.items ?? []).filter(
      (i) => i.is_active !== hidden && (!needle || `${i.name} ${i.name_km ?? ""} ${i.group ?? ""} ${i.sku ?? ""}`.toLowerCase().includes(needle)),
    );
  }, [data, search, hidden]);
  const hiddenCount = (data?.items ?? []).filter((i) => !i.is_active).length;
  const supplierName = (id: number | null) => data?.suppliers.find((s) => s.id === id)?.name;

  const saved = async (message: string) => {
    await Promise.all([reload(), onChanged()]);
    setEditing(null);
    setExcel(false);
    onToast(message);
  };

  return (
    <section className="flex flex-col gap-4">
      <div className="flex flex-wrap items-center gap-2">
        <SearchInput value={search} onChange={setSearch} placeholder="Search items" className="min-w-0 flex-1 basis-64" />
        <Button icon={Plus} onClick={() => setEditing("new")} disabled={!data}>New item</Button>
        <Button tone="neutral" icon={FileSpreadsheet} onClick={() => setExcel(true)}>Excel</Button>
      </div>

      {hiddenCount > 0 && (
        <div className="flex gap-2">
          <Chip active={!hidden} onClick={() => setHidden(false)}>In use</Chip>
          <Chip active={hidden} onClick={() => setHidden(true)} icon={EyeOff}>Not in use ({hiddenCount})</Chip>
        </div>
      )}

      {error && <Alert>{error}</Alert>}

      {!data ? (
        <CardGridSkeleton height="h-28" />
      ) : data.items.length === 0 ? (
        <EmptyState icon={PackageOpen} title="No stock items yet" text="Tap New item, or import a list from Excel." />
      ) : shown.length === 0 ? (
        <EmptyState icon={SearchX} title="Nothing found" />
      ) : (
        <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
          {shown.map((item, i) => (
            <li key={item.id} className="anim-fade-up" style={{ "--i": Math.min(i, 12) } as React.CSSProperties}>
              <button
                type="button"
                onClick={() => setEditing(item)}
                className="flex h-full w-full flex-col gap-2 rounded-3xl border border-[var(--line)] bg-[var(--surface)] p-4 text-left shadow-soft transition hover:-translate-y-0.5 hover:shadow-card active:scale-[0.99]"
              >
                <span className="flex items-start gap-2">
                  <span className="min-w-0 flex-1">
                    <span className="block truncate font-semibold">{item.name}</span>
                    <span className="block truncate text-xs text-[var(--muted)]">{[item.name_km, item.group].filter(Boolean).join(" · ") || " "}</span>
                  </span>
                  {item.track_expiry && <Badge tone="neutral">{item.shelf_life_days ? `${item.shelf_life_days} days` : "Use-by"}</Badge>}
                  <Pencil className="size-4 shrink-0 text-[var(--muted)]" aria-hidden />
                </span>
                <span className="text-sm">{item.units_text ?? `Counted in ${item.base_unit}`}</span>
                <span className="text-xs text-[var(--muted)]">
                  {[item.min_level ? `Minimum ${item.min_level} ${item.base_unit}` : null, supplierName(item.default_supplier_id)].filter(Boolean).join(" · ") || "No minimum set"}
                </span>
              </button>
            </li>
          ))}
        </ul>
      )}

      {data && editing && (
        <ItemFormSheet
          branchId={branchId}
          data={data}
          item={editing === "new" ? null : editing}
          onClose={() => setEditing(null)}
          onSaved={(item, isNew) => saved(isNew ? `${item.name} added.` : `${item.name} saved.`)}
        />
      )}
      {excel && <ExcelSheet branchId={branchId} suppliers={data?.suppliers ?? []} onClose={() => setExcel(false)} onImported={saved} />}
    </section>
  );
}
