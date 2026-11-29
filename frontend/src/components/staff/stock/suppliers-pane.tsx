"use client";

import { useEffect, useMemo, useState } from "react";
import { EyeOff, Pencil, Phone, Plus, SearchX, Send, Truck, UserPlus } from "lucide-react";
import { useSave } from "@/hooks/use-save";
import { useStaffData } from "@/hooks/use-staff-data";
import { shortDate, staffApi, type StockSupplierRow } from "@/lib/staff";
import Sheet from "../../sheet";
import { Alert, Button, Chip, EmptyState, Field, SearchInput, inputClass } from "../../ui";
import { CardGridSkeleton, SheetTitle } from "./parts";

/** Suppliers tab: who stock comes from. "Stopped buying" hides one from stock in; nothing is deleted. */
export default function SuppliersPane({
  branchId,
  onChanged,
  onSignedOut,
  onToast,
}: {
  branchId: number;
  onChanged: () => Promise<unknown>;
  onSignedOut: () => void;
  onToast: (message: string) => void;
}) {
  const { data, error, signedOut, reload } = useStaffData<StockSupplierRow[]>(`branches/${branchId}/stock/suppliers`, { errorText: "Can't load the suppliers." });
  const [search, setSearch] = useState("");
  const [stopped, setStopped] = useState(false);
  const [editing, setEditing] = useState<StockSupplierRow | "new" | null>(null);

  useEffect(() => {
    if (signedOut) onSignedOut();
  }, [signedOut, onSignedOut]);

  const shown = useMemo(() => {
    const needle = search.trim().toLowerCase();
    return (data ?? []).filter((s) => s.is_active !== stopped && (!needle || `${s.name} ${s.contact_name ?? ""} ${s.phone ?? ""}`.toLowerCase().includes(needle)));
  }, [data, search, stopped]);
  const stoppedCount = (data ?? []).filter((s) => !s.is_active).length;

  return (
    <section className="flex flex-col gap-4">
      <div className="flex flex-wrap items-center gap-2">
        <SearchInput value={search} onChange={setSearch} placeholder="Search suppliers" className="min-w-0 flex-1 basis-64" />
        <Button icon={Plus} onClick={() => setEditing("new")}>New supplier</Button>
      </div>
      {stoppedCount > 0 && (
        <div className="flex gap-2">
          <Chip active={!stopped} onClick={() => setStopped(false)}>Buying from</Chip>
          <Chip active={stopped} onClick={() => setStopped(true)} icon={EyeOff}>Stopped ({stoppedCount})</Chip>
        </div>
      )}
      {error && <Alert>{error}</Alert>}

      {!data ? (
        <CardGridSkeleton height="h-28" />
      ) : data.length === 0 ? (
        <EmptyState icon={Truck} title="No suppliers yet" text="Add the shops and companies you buy from. At stock in, their last delivery fills in by itself." />
      ) : shown.length === 0 ? (
        <EmptyState icon={SearchX} title="Nothing found" />
      ) : (
        <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
          {shown.map((s, i) => (
            <li key={s.id} className="anim-fade-up flex flex-col gap-2 rounded-3xl border border-[var(--line)] bg-[var(--surface)] p-4 shadow-soft" style={{ "--i": Math.min(i, 12) } as React.CSSProperties}>
              <div className="flex items-start gap-2">
                <span className="min-w-0 flex-1">
                  <span className="block truncate font-semibold">{s.name}</span>
                  <span className="block truncate text-xs text-[var(--muted)]">{s.contact_name ?? " "}</span>
                </span>
                <Button size="sm" tone="ghost" icon={Pencil} onClick={() => setEditing(s)} aria-label={`Edit ${s.name}`} />
              </div>
              <p className="text-xs text-[var(--muted)]">
                {s.items_count} {s.items_count === 1 ? "item" : "items"} · {s.last_delivery ? `last delivery ${shortDate(s.last_delivery)}` : "no delivery yet"}
              </p>
              {(s.phone || s.telegram) && (
                <div className="flex flex-wrap gap-2">
                  {s.phone && (
                    <a href={`tel:${s.phone.replace(/\s+/g, "")}`} className="inline-flex items-center gap-1.5 rounded-full bg-[var(--chip)] px-3 py-1.5 text-sm font-semibold">
                      <Phone className="size-3.5" aria-hidden /> {s.phone}
                    </a>
                  )}
                  {s.telegram && (
                    <a href={`https://t.me/${s.telegram.replace(/^@/, "")}`} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1.5 rounded-full bg-[var(--chip)] px-3 py-1.5 text-sm font-semibold">
                      <Send className="size-3.5" aria-hidden /> {s.telegram}
                    </a>
                  )}
                </div>
              )}
            </li>
          ))}
        </ul>
      )}

      {editing && (
        <SupplierSheet
          branchId={branchId}
          supplier={editing === "new" ? null : editing}
          onClose={() => setEditing(null)}
          onSaved={async (s, isNew) => {
            await Promise.all([reload(), onChanged()]);
            setEditing(null);
            onToast(isNew ? `${s.name} added.` : `${s.name} saved.`);
          }}
        />
      )}
    </section>
  );
}

function SupplierSheet({
  branchId,
  supplier,
  onSaved,
  onClose,
}: {
  branchId: number;
  supplier: StockSupplierRow | null;
  onSaved: (s: StockSupplierRow, isNew: boolean) => Promise<void>;
  onClose: () => void;
}) {
  const [form, setForm] = useState({
    name: supplier?.name ?? "",
    contact_name: supplier?.contact_name ?? "",
    phone: supplier?.phone ?? "",
    telegram: supplier?.telegram ?? "",
    note: supplier?.note ?? "",
  });
  const [active, setActive] = useState(supplier?.is_active ?? true);
  const { busy, error, run } = useSave();
  const set = (k: keyof typeof form) => (e: React.ChangeEvent<HTMLInputElement>) => setForm({ ...form, [k]: e.target.value });

  const save = () =>
    run(async () => {
      const body = { ...form, name: form.name.trim(), is_active: active };
      const saved = supplier
        ? await staffApi<StockSupplierRow>(`branches/${branchId}/stock/suppliers/${supplier.id}`, { method: "PUT", body })
        : await staffApi<StockSupplierRow>(`branches/${branchId}/stock/suppliers`, { method: "POST", body });
      await onSaved(saved, !supplier);
    });

  return (
    <Sheet onClose={onClose} label={supplier ? `Edit ${supplier.name}` : "New supplier"} size="md" busy={busy} busyLabel="Saving...">
      <SheetTitle icon={supplier ? Pencil : UserPlus} title={supplier ? "Edit supplier" : "New supplier"} />
      <div className="grid gap-3 sm:grid-cols-2">
        <Field label="Name">
          <input autoFocus={!supplier} value={form.name} onChange={set("name")} maxLength={120} className={inputClass} />
        </Field>
        <Field label="Contact person">
          <input value={form.contact_name} onChange={set("contact_name")} maxLength={120} className={inputClass} />
        </Field>
        <Field label="Phone">
          <input type="tel" value={form.phone} onChange={set("phone")} maxLength={40} className={inputClass} />
        </Field>
        <Field label="Telegram">
          <input value={form.telegram} onChange={set("telegram")} placeholder="@username" maxLength={64} className={inputClass} />
        </Field>
      </div>
      <Field label="Note">
        <input value={form.note} onChange={set("note")} maxLength={255} className={inputClass} />
      </Field>
      {supplier && (
        <div className="flex">
          <Chip active={!active} onClick={() => setActive(!active)} icon={EyeOff}>Stopped buying (hide)</Chip>
        </div>
      )}
      {error && <Alert>{error}</Alert>}
      <Button size="lg" icon={supplier ? Pencil : UserPlus} loading={busy} disabled={!form.name.trim()} onClick={() => void save()}>
        {supplier ? "Save changes" : "Add supplier"}
      </Button>
    </Sheet>
  );
}
