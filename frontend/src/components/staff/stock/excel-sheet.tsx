"use client";

import { useState } from "react";
import { Download, FileSpreadsheet, Upload } from "lucide-react";
import { useSave } from "@/hooks/use-save";
import { staffDownload, staffUpload } from "@/lib/staff";
import Sheet from "../../sheet";
import { Alert, Button, Chip, Field, Tabs, inputClass } from "../../ui";
import { SheetTitle } from "./parts";

const IMPORTS = {
  items: { label: "Stock items", text: "Adds new items and updates the ones with the same name.", columns: "Name, Khmer name, Group, SKU, Base unit, Units, Minimum, Track expiry, Shelf life (days), Supplier" },
  stock_in: { label: "A delivery", text: "Adds everything in the file to stock at this branch.", columns: "Item, Quantity, Unit, Cost, Expires on" },
} as const;

const EXPORTS = {
  items: "Stock items with amounts",
  stock_in_template: "Delivery sheet to fill in",
  movements: "Stock history (last 30 days)",
} as const;

/** Excel import (items or a delivery) and export, for owners, managers and stock keepers. */
export default function ExcelSheet({
  branchId,
  suppliers,
  onImported,
  onClose,
}: {
  branchId: number;
  suppliers: { id: number; name: string }[];
  onImported: (message: string) => Promise<void>;
  onClose: () => void;
}) {
  const [tab, setTab] = useState<"import" | "export">("import");
  const [type, setType] = useState<keyof typeof IMPORTS>("items");
  const [file, setFile] = useState<File | null>(null);
  const [supplierId, setSupplierId] = useState("");
  const [reference, setReference] = useState("");
  const [format, setFormat] = useState<"xlsx" | "csv">("xlsx");
  const { busy, error, run } = useSave();

  const upload = () =>
    run(async () => {
      if (!file) return;
      const form = new FormData();
      form.append("type", type);
      form.append("file", file);
      if (type === "stock_in" && supplierId) form.append("supplier_id", supplierId);
      if (type === "stock_in" && reference.trim()) form.append("reference", reference.trim());
      const res = await staffUpload<{ message: string }>(`branches/${branchId}/stock/import`, form);
      await onImported(res.message);
    });

  const download = (what: keyof typeof EXPORTS) => run(() => staffDownload(`branches/${branchId}/stock/export?type=${what}&format=${format}`, `stock-${what}.${format}`));

  return (
    <Sheet onClose={onClose} label="Excel" size="md" busy={busy} busyLabel={tab === "import" ? "Importing..." : "Preparing the file..."}>
      <SheetTitle icon={FileSpreadsheet} title="Excel" text="Tip: export first, fill it in, then import it back." />
      <Tabs
        label="Import or export"
        value={tab}
        onChange={setTab}
        tabs={[
          { key: "import", label: "Import", icon: Upload },
          { key: "export", label: "Export", icon: Download },
        ]}
      />

      {tab === "import" ? (
        <>
          <div className="flex flex-wrap gap-2">
            {(Object.keys(IMPORTS) as (keyof typeof IMPORTS)[]).map((k) => (
              <Chip key={k} active={type === k} onClick={() => setType(k)}>{IMPORTS[k].label}</Chip>
            ))}
          </div>
          <p className="text-sm text-[var(--muted)]">{IMPORTS[type].text}</p>
          <p className="rounded-2xl bg-[var(--surface-2)] p-3 text-xs text-[var(--muted)]">Columns: {IMPORTS[type].columns}</p>
          {type === "stock_in" && (
            <div className="grid gap-3 sm:grid-cols-2">
              <Field label="Supplier (optional)">
                <select value={supplierId} onChange={(e) => setSupplierId(e.target.value)} className={inputClass}>
                  <option value="">None</option>
                  {suppliers.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                </select>
              </Field>
              <Field label="Invoice no. (optional)">
                <input value={reference} onChange={(e) => setReference(e.target.value)} maxLength={60} className={inputClass} />
              </Field>
            </div>
          )}
          <Field label="File (.xlsx or .csv)">
            <input type="file" accept=".xlsx,.csv" onChange={(e) => setFile(e.target.files?.[0] ?? null)} className={`${inputClass} py-2`} />
          </Field>
          {error && <Alert>{error}</Alert>}
          <Button size="lg" icon={Upload} loading={busy} disabled={!file} onClick={() => void upload()}>Import</Button>
        </>
      ) : (
        <>
          <div className="flex gap-2">
            <Chip active={format === "xlsx"} onClick={() => setFormat("xlsx")}>Excel (.xlsx)</Chip>
            <Chip active={format === "csv"} onClick={() => setFormat("csv")}>CSV</Chip>
          </div>
          <ul className="flex flex-col gap-2">
            {(Object.keys(EXPORTS) as (keyof typeof EXPORTS)[]).map((k) => (
              <li key={k}>
                <Button tone="neutral" icon={Download} className="w-full justify-start" disabled={busy} onClick={() => void download(k)}>{EXPORTS[k]}</Button>
              </li>
            ))}
          </ul>
          {error && <Alert>{error}</Alert>}
        </>
      )}
    </Sheet>
  );
}
