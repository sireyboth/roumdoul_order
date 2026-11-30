"use client";

/* eslint-disable @next/next/no-img-element -- pictures come from the restaurant's own storage */

import { ArrowUpDown, Eye, Layers, Pencil, Plus, Trash2 } from "lucide-react";
import { useState } from "react";
import { OwnerBadge } from "@/components/office/badges";
import { useOffice, useOfficeData } from "@/components/office/context";
import { FormSheet, ImageField, NamesFields, Switch, useForm } from "@/components/office/form";
import { BelongsTo, OwnerFilter, defaultOwner } from "@/components/office/menu-shared";
import { Confirm, DataTable, FilterBar, PageHeader, ReorderSheet, RowMenu, TwoLine, useDebounced } from "@/components/office/kit";
import { Badge, Button } from "@/components/ui";
import { emptyNames, nameIn, officeUpload, query, type Names } from "@/lib/office";

type Row = { id: number; name: Names; label: string; image_url: string | null; branch_id: number | null; branch: string | null; items: number; is_active: boolean; can_change: boolean; can_delete: boolean; delete_hint: string | null };
type Data = { rows: Row[]; can_reorder: boolean; can_create: boolean };

export default function CategoriesPage() {
  const { ctx, api, notify, fail } = useOffice();
  const [search, setSearch] = useState("");
  const [owner, setOwner] = useState("");
  const q = useDebounced(search);
  const list = useOfficeData<Data>(`categories${query({ search: q, owner })}`);
  const [edit, setEdit] = useState<Row | "new" | null>(null);
  const [remove, setRemove] = useState<Row | null>(null);
  const [reorder, setReorder] = useState(false);
  const lang = ctx.company.languages[0];

  const toggle = async (row: Row, on: boolean) => {
    list.setData((d) => d && { ...d, rows: d.rows.map((r) => (r.id === row.id ? { ...r, is_active: on } : r)) });
    try {
      await api(`categories/${row.id}/active`, { method: "POST", body: { is_active: on } });
      notify(on ? `${row.label} is on the menu.` : `${row.label} is hidden from the menu.`);
    } catch (e) {
      fail(e);
      void list.reload();
    }
  };

  return (
    <>
      <PageHeader
        icon={Layers}
        title="Categories"
        description="Groups on your menu, like Coffee, Tea and Food. Guests see them in this order."
        actions={
          <>
            {list.data?.can_reorder && !q && !owner && (list.data?.rows.length ?? 0) > 1 && (
              <Button tone="neutral" icon={ArrowUpDown} onClick={() => setReorder(true)}>
                Change order
              </Button>
            )}
            {list.data?.can_create && (
              <Button icon={Plus} onClick={() => setEdit("new")}>
                New category
              </Button>
            )}
          </>
        }
      />
      <FilterBar search={search} onSearch={setSearch} placeholder="Search in any language">
        <OwnerFilter value={owner} onChange={setOwner} />
      </FilterBar>
      <DataTable
        rows={list.data?.rows}
        loading={list.loading}
        error={list.error}
        onRetry={list.reload}
        rowKey={(r) => r.id}
        onRowClick={(r) => setEdit(r)}
        empty={{
          icon: Layers,
          title: q ? "No categories match" : "No categories yet",
          text: "Start with groups like Coffee, Tea and Food. Then add menu items to them.",
          action: list.data?.can_create && !q ? <Button icon={Plus} onClick={() => setEdit("new")}>New category</Button> : undefined,
        }}
        columns={[
          {
            key: "n",
            label: "Name",
            render: (r) => (
              <span className="flex items-center gap-3">
                {r.image_url ? <img src={r.image_url} alt="" className="size-10 shrink-0 rounded-xl object-cover" /> : <span className="grid size-10 shrink-0 place-items-center rounded-xl bg-[var(--chip)] text-[var(--muted)]"><Layers className="size-4" /></span>}
                <TwoLine title={nameIn(r.name, lang)} sub={lang !== "en" && r.name.en && r.name.en !== r.name[lang] ? r.name.en : undefined} />
              </span>
            ),
          },
          ...(ctx.branch_count > 1 ? [{ key: "o", label: "Belongs to", from: "md" as const, render: (r: Row) => <OwnerBadge branch={r.branch} /> }] : []),
          { key: "i", label: "Items", render: (r) => <Badge>{r.items}</Badge> },
          { key: "s", label: "Shown", render: (r) => <span onClick={(e) => e.stopPropagation()}><Switch compact label={`Show ${r.label}`} checked={r.is_active} disabled={!r.can_change} onChange={(v) => void toggle(r, v)} /></span> },
        ]}
        actions={(r) => (
          <RowMenu
            actions={[
              { label: r.can_change ? "Edit" : "View", icon: r.can_change ? Pencil : Eye, onClick: () => setEdit(r) },
              { label: "Delete", icon: Trash2, danger: true, hidden: !r.can_change, disabled: !r.can_delete, hint: r.delete_hint ?? undefined, onClick: () => setRemove(r) },
            ]}
          />
        )}
      />
      {edit && <CategorySheet row={edit === "new" ? null : edit} onClose={() => setEdit(null)} onSaved={list.reload} />}
      {remove && (
        <Confirm
          title={`Delete ${remove.label}?`}
          text="It disappears from the menu. This cannot be undone."
          confirmLabel="Delete"
          onClose={() => setRemove(null)}
          onConfirm={async () => {
            await api(`categories/${remove.id}`, { method: "DELETE" });
            notify(`${remove.label} deleted.`);
            void list.reload();
          }}
        />
      )}
      {reorder && list.data && (
        <ReorderSheet
          title="Order of categories"
          items={list.data.rows.map((r) => ({ id: r.id, label: r.label, sub: `${r.items} items` }))}
          onClose={() => setReorder(false)}
          onSave={async (ids) => {
            await api("categories/reorder", { method: "POST", body: { ids } });
            notify("New order saved.");
            void list.reload();
          }}
        />
      )}
    </>
  );
}

function CategorySheet({ row, onClose, onSaved }: { row: Row | null; onClose: () => void; onSaved: () => void }) {
  const { ctx, slug, notify } = useOffice();
  const [image, setImage] = useState<File | null | undefined>(undefined);
  const form = useForm({ name: row?.name ?? emptyNames(), is_active: row?.is_active ?? true, branch_id: row ? row.branch_id : defaultOwner(ctx) });
  const readOnly = row ? !row.can_change : false;

  return (
    <FormSheet
      title={row ? (readOnly ? row.label : `Edit ${row.label}`) : "New category"}
      description={readOnly ? "A company category. Only the owner can change it." : undefined}
      size="md"
      readOnly={readOnly}
      busy={form.busy}
      error={form.error}
      onClose={onClose}
      onSubmit={() =>
        form.submit(async () => {
          await officeUpload(`c/${slug}/categories${row ? `/${row.id}` : ""}`, form.values, { image });
          notify(row ? "Category saved." : "Category added.");
          onSaved();
        })
      }
    >
      <fieldset disabled={readOnly} className="flex flex-col gap-4">
        <BelongsTo noun="category" value={form.values.branch_id} onChange={(v) => form.set("branch_id", v)} existing={row} />
        <NamesFields languages={ctx.company.languages} value={form.values.name} onChange={(v) => form.set("name", v)} errors={form.errors} placeholders={{ km: "កាហ្វេ", en: "Coffee", zh: "咖啡" }} />
        <div className="max-w-56">
          <ImageField label="Picture" url={row?.image_url} file={image} onChange={setImage} error={form.errors.image} />
        </div>
        <Switch label="Show on menu" hint="Off: guests do not see this category or its items." checked={form.values.is_active} onChange={(v) => form.set("is_active", v)} />
      </fieldset>
    </FormSheet>
  );
}
