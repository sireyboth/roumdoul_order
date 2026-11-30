"use client";

import { useParams } from "next/navigation";
import { ArrowUpDown, Ban, CircleCheck, LayoutGrid, Pencil, Plus, Trash2 } from "lucide-react";
import { useState } from "react";
import { BranchSheet } from "@/components/office/branch-sheet";
import { useOffice, useOfficeData } from "@/components/office/context";
import { FormSheet, MoneyField, Switch, TextField, fromInput, toInput, useForm } from "@/components/office/form";
import { Card, Confirm, DataTable, FilterBar, FilterSelect, PageHeader, ReorderSheet, RowMenu, TwoLine, useDebounced } from "@/components/office/kit";
import { Badge, Button } from "@/components/ui";
import { money, query, timeOnly, type Paged } from "@/lib/office";

type Area = { id: number; name: string; tables: number };
type MenuRow = { id: number; name: string; name_en: string; category: string | null; company_price: number; price: number | null; is_available: boolean; sold_out: boolean; sold_out_until: string | null };
type MenuData = Paged<MenuRow, { branch: { id: number; name: string }; categories: { id: number; label: string }[] }>;

export default function BranchAreasMenuPage() {
  const { id } = useParams<{ id: string }>();
  const { slug, ctx, refresh } = useOffice();
  const branch = ctx.branches.find((b) => String(b.id) === id);
  const [edit, setEdit] = useState(false);

  return (
    <>
      <PageHeader
        icon={LayoutGrid}
        back={{ href: `/office/${slug}/branches`, label: "Branches" }}
        title={`${branch?.name ?? "Branch"} · Areas & menu`}
        description="Table areas for waiters, and what this branch sells: switch items off, set a branch price, or mark sold out."
        actions={
          <Button tone="neutral" icon={Pencil} onClick={() => setEdit(true)}>
            Edit branch
          </Button>
        }
      />
      <Areas branchId={Number(id)} />
      <BranchMenu branchId={Number(id)} />
      {edit && <BranchSheet id={Number(id)} onClose={() => setEdit(false)} onSaved={() => void refresh()} />}
    </>
  );
}

function Areas({ branchId }: { branchId: number }) {
  const { api, notify } = useOffice();
  const list = useOfficeData<Area[]>(`branches/${branchId}/areas`);
  const [edit, setEdit] = useState<Area | "new" | null>(null);
  const [remove, setRemove] = useState<Area | null>(null);
  const [reorder, setReorder] = useState(false);

  return (
    <Card
      title="Table areas"
      description="Indoor, Terrace, VIP room... used to group tables for waiters."
      actions={
        <div className="flex gap-2">
          {(list.data?.length ?? 0) > 1 && (
            <Button tone="neutral" size="sm" icon={ArrowUpDown} onClick={() => setReorder(true)}>
              Change order
            </Button>
          )}
          <Button size="sm" icon={Plus} onClick={() => setEdit("new")}>
            New area
          </Button>
        </div>
      }
    >
      <DataTable
        dense
        rows={list.data}
        loading={list.loading}
        error={list.error}
        onRetry={list.reload}
        rowKey={(r) => r.id}
        onRowClick={(r) => setEdit(r)}
        empty={{ icon: LayoutGrid, title: "No areas yet", text: "Optional. Add areas if waiters look for tables by area." }}
        columns={[
          { key: "n", label: "Area", render: (r) => <span className="font-semibold">{r.name}</span> },
          { key: "t", label: "Tables", render: (r) => r.tables },
        ]}
        actions={(r) => (
          <RowMenu
            actions={[
              { label: "Rename", icon: Pencil, onClick: () => setEdit(r) },
              { label: "Delete", icon: Trash2, danger: true, onClick: () => setRemove(r) },
            ]}
          />
        )}
      />
      {edit && <AreaSheet branchId={branchId} area={edit === "new" ? null : edit} onClose={() => setEdit(null)} onSaved={list.reload} />}
      {remove && (
        <Confirm
          title={`Delete ${remove.name}?`}
          text={remove.tables ? `Its ${remove.tables} tables stay, with no area.` : undefined}
          confirmLabel="Delete"
          onClose={() => setRemove(null)}
          onConfirm={async () => {
            await api(`branches/${branchId}/areas/${remove.id}`, { method: "DELETE" });
            notify(`${remove.name} deleted.`);
            void list.reload();
          }}
        />
      )}
      {reorder && list.data && (
        <ReorderSheet
          title="Order of areas"
          items={list.data.map((a) => ({ id: a.id, label: a.name }))}
          onClose={() => setReorder(false)}
          onSave={async (ids) => {
            await api(`branches/${branchId}/areas/reorder`, { method: "POST", body: { ids } });
            notify("New order saved.");
            void list.reload();
          }}
        />
      )}
    </Card>
  );
}

function AreaSheet({ branchId, area, onClose, onSaved }: { branchId: number; area: Area | null; onClose: () => void; onSaved: () => void }) {
  const { api, notify } = useOffice();
  const form = useForm({ name: area?.name ?? "" });
  return (
    <FormSheet
      title={area ? `Rename ${area.name}` : "New area"}
      size="md"
      busy={form.busy}
      error={form.error}
      onClose={onClose}
      onSubmit={() =>
        form.submit(async () => {
          await api(area ? `branches/${branchId}/areas/${area.id}` : `branches/${branchId}/areas`, { method: area ? "PUT" : "POST", body: form.values });
          notify(area ? "Area saved." : "Area added.");
          onSaved();
        })
      }
    >
      <TextField label="Name" required maxLength={80} placeholder="e.g. Terrace" value={form.values.name} onChange={(v) => form.set("name", v)} error={form.errors.name} />
    </FormSheet>
  );
}

function BranchMenu({ branchId }: { branchId: number }) {
  const { ctx, api, notify, fail } = useOffice();
  const cur = ctx.company.currency;
  const [page, setPage] = useState(1);
  const [search, setSearch] = useState("");
  const [category, setCategory] = useState("");
  const [available, setAvailable] = useState("");
  const [price, setPrice] = useState<MenuRow | null>(null);
  const q = useDebounced(search);
  const list = useOfficeData<MenuData>(`branches/${branchId}/menu${query({ page, search: q, category, available })}`);

  const update = async (row: MenuRow, body: Record<string, unknown>, message: string) => {
    try {
      await api(`branches/${branchId}/menu/${row.id}`, { method: "PUT", body });
      notify(message);
      void list.reload();
    } catch (e) {
      fail(e);
    }
  };

  return (
    <Card title="Menu in this branch" description="Every change shows on guests' phones at their next look." padded>
      <div className="flex flex-col gap-4">
        <FilterBar search={search} onSearch={(v) => { setSearch(v); setPage(1); }} placeholder="Search items">
          <FilterSelect label="Category" value={category} onChange={(v) => { setCategory(v); setPage(1); }} options={[{ value: "", label: "All categories" }, ...(list.data?.categories ?? []).map((c) => ({ value: c.id, label: c.label }))]} />
          <FilterSelect label="Sold here" value={available} onChange={(v) => { setAvailable(v); setPage(1); }} options={[{ value: "", label: "Sold here or not" }, { value: "1", label: "Sold here" }, { value: "0", label: "Not sold here" }]} />
        </FilterBar>
        <DataTable
          rows={list.data?.rows}
          loading={list.loading}
          error={list.error}
          onRetry={list.reload}
          rowKey={(r) => r.id}
          empty={{ icon: LayoutGrid, title: "No menu items", text: "Add items under Menu → Menu items." }}
          page={list.data?.page}
          pages={list.data?.pages}
          total={list.data?.total}
          onPage={setPage}
          columns={[
            { key: "n", label: "Item", render: (r) => <TwoLine title={r.name} sub={r.name !== r.name_en ? r.name_en : undefined} /> },
            { key: "c", label: "Category", from: "md", render: (r) => r.category ?? "—" },
            { key: "cp", label: "Company price", align: "end", from: "md", render: (r) => <span className="text-[var(--muted)]">{money(r.company_price, cur)}</span> },
            {
              key: "bp",
              label: "Branch price",
              align: "end",
              render: (r) => (
                <button type="button" onClick={() => setPrice(r)} className="rounded-xl px-2 py-1 font-semibold tabular-nums hover:bg-[var(--chip)]" title="Change the price at this branch">
                  {r.price === null ? <span className="text-[var(--muted)]">Same</span> : money(r.price, cur)}
                </button>
              ),
            },
            { key: "a", label: "Sold here", render: (r) => <Switch compact label={`Sell ${r.name_en} here`} checked={r.is_available} onChange={(v) => void update(r, { is_available: v }, v ? `${r.name_en} is sold here.` : `${r.name_en} is not sold here.`)} /> },
            { key: "s", label: "Sold out", from: "sm", render: (r) => (r.sold_out ? <Badge tone="danger">until {timeOnly(r.sold_out_until, ctx.company.timezone)}</Badge> : <span className="text-[var(--muted)]">—</span>) },
          ]}
          actions={(r) => (
            <RowMenu
              actions={[
                { label: "Change branch price", icon: Pencil, onClick: () => setPrice(r) },
                { label: "Sold out today", icon: Ban, danger: true, hidden: r.sold_out, onClick: () => void update(r, { sold_out: true }, `${r.name_en} is sold out for today.`) },
                { label: "Back in stock", icon: CircleCheck, hidden: !r.sold_out, onClick: () => void update(r, { sold_out: false }, `${r.name_en} is back.`) },
              ]}
            />
          )}
        />
      </div>
      {price && (
        <PriceSheet
          row={price}
          onClose={() => setPrice(null)}
          onSave={async (minor) => {
            await api(`branches/${branchId}/menu/${price.id}`, { method: "PUT", body: { price: minor } });
            notify(minor === null ? "This branch uses the company price again." : "Branch price saved.");
            void list.reload();
          }}
        />
      )}
    </Card>
  );
}

function PriceSheet({ row, onClose, onSave }: { row: MenuRow; onClose: () => void; onSave: (minor: number | null) => Promise<void> }) {
  const { ctx } = useOffice();
  const cur = ctx.company.currency;
  const form = useForm({ price: toInput(row.price, cur) });
  return (
    <FormSheet
      title={`Price of ${row.name_en} here`}
      description={`Company price: ${money(row.company_price, cur)}. Leave empty to use it.`}
      size="md"
      busy={form.busy}
      error={form.error}
      onClose={onClose}
      onSubmit={() =>
        form.submit(async () => {
          const minor = fromInput(form.values.price, cur);
          if (form.values.price.trim() !== "" && (minor === null || minor < 0)) throw new Error("Type a price, or leave it empty.");
          await onSave(minor);
        })
      }
    >
      <MoneyField label="Branch price" currency={cur} value={form.values.price} onChange={(v) => form.set("price", v)} placeholder="Same as the company" />
    </FormSheet>
  );
}
