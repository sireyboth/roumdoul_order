"use client";

import { ArrowUpDown, ChevronDown, Eye, Pencil, Plus, SlidersHorizontal, Trash2 } from "lucide-react";
import { useState } from "react";
import { OwnerBadge } from "@/components/office/badges";
import { useOffice, useOfficeData } from "@/components/office/context";
import { FormSheet, MoneyField, NamesFields, Switch, TextField, fromInput, toInput, useForm } from "@/components/office/form";
import { BelongsTo, OwnerFilter, defaultOwner, useLookups } from "@/components/office/menu-shared";
import { Confirm, DataTable, FilterBar, PageHeader, ReorderSheet, RowMenu, TwoLine, useDebounced } from "@/components/office/kit";
import { RecipeEditor, type RecipeLine } from "@/components/office/recipe-editor";
import Sheet from "@/components/sheet";
import { Alert, Badge, Button } from "@/components/ui";
import { emptyNames, money, nameIn, query, type Names } from "@/lib/office";

type Row = { id: number; name: Names; label: string; branch_id: number | null; branch: string | null; min_select: number; max_select: number; rule: string; options: number; items: number; can_change: boolean };
type Data = { rows: Row[]; can_reorder: boolean; can_create: boolean };
type Choice = { id?: number; name: Names; price_delta: string; is_default: boolean; is_active: boolean; recipe: RecipeLine[]; open?: boolean };
type Detail = { id: number; branch_id: number | null; branch: string | null; name: Names; min_select: number; max_select: number; options: (Omit<Choice, "price_delta"> & { price_delta: number })[]; can_change: boolean };

export default function OptionGroupsPage() {
  const { ctx, api, notify } = useOffice();
  const [search, setSearch] = useState("");
  const [owner, setOwner] = useState("");
  const q = useDebounced(search);
  const list = useOfficeData<Data>(`option-groups${query({ search: q, owner })}`);
  const [edit, setEdit] = useState<number | "new" | null>(null);
  const [remove, setRemove] = useState<Row | null>(null);
  const [reorder, setReorder] = useState(false);
  const lang = ctx.company.languages[0];

  return (
    <>
      <PageHeader
        icon={SlidersHorizontal}
        title="Option groups"
        description="Choices customers make, like Size or Sugar level. Make one, then pick it on a menu item."
        actions={
          <>
            {list.data?.can_reorder && !q && !owner && (list.data?.rows.length ?? 0) > 1 && (
              <Button tone="neutral" icon={ArrowUpDown} onClick={() => setReorder(true)}>
                Change order
              </Button>
            )}
            {list.data?.can_create && (
              <Button icon={Plus} onClick={() => setEdit("new")}>
                New option group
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
        onRowClick={(r) => setEdit(r.id)}
        empty={{
          icon: SlidersHorizontal,
          title: q ? "No option groups match" : "No option groups yet",
          text: "Choices customers make, like Size or Sugar level. Make one, then pick it on a menu item.",
          action: list.data?.can_create && !q ? <Button icon={Plus} onClick={() => setEdit("new")}>New option group</Button> : undefined,
        }}
        columns={[
          { key: "n", label: "Group", render: (r) => <TwoLine title={nameIn(r.name, lang)} sub={lang !== "en" && r.name.en !== r.name[lang] ? (r.name.en ?? undefined) : undefined} /> },
          { key: "r", label: "Rule", from: "md", render: (r) => r.rule },
          ...(ctx.branch_count > 1 ? [{ key: "o", label: "Belongs to", from: "md" as const, render: (r: Row) => <OwnerBadge branch={r.branch} /> }] : []),
          { key: "c", label: "Choices", render: (r) => <Badge>{r.options}</Badge> },
          { key: "i", label: "Used by items", from: "lg", render: (r) => r.items },
        ]}
        actions={(r) => (
          <RowMenu
            actions={[
              { label: r.can_change ? "Edit" : "View", icon: r.can_change ? Pencil : Eye, onClick: () => setEdit(r.id) },
              { label: "Delete", icon: Trash2, danger: true, hidden: !r.can_change, onClick: () => setRemove(r) },
            ]}
          />
        )}
      />
      {edit && <GroupSheet id={edit === "new" ? null : edit} onClose={() => setEdit(null)} onSaved={list.reload} />}
      {remove && (
        <Confirm
          title={`Delete ${remove.label}?`}
          text={remove.items ? `It is taken off ${remove.items} menu items. Old orders keep their copy.` : "Old orders keep their copy."}
          confirmLabel="Delete"
          onClose={() => setRemove(null)}
          onConfirm={async () => {
            await api(`option-groups/${remove.id}`, { method: "DELETE" });
            notify(`${remove.label} deleted.`);
            void list.reload();
          }}
        />
      )}
      {reorder && list.data && (
        <ReorderSheet
          title="Order of option groups"
          items={list.data.rows.map((r) => ({ id: r.id, label: r.label, sub: r.rule }))}
          onClose={() => setReorder(false)}
          onSave={async (ids) => {
            await api("option-groups/reorder", { method: "POST", body: { ids } });
            notify("New order saved.");
            void list.reload();
          }}
        />
      )}
    </>
  );
}

function GroupSheet({ id, onClose, onSaved }: { id: number | null; onClose: () => void; onSaved: () => void }) {
  const detail = useOfficeData<Detail>(id ? `option-groups/${id}` : null);
  if (id && !detail.data) {
    return (
      <Sheet label="Option group" onClose={onClose} size="xl">
        {detail.error ? <Alert>{detail.error}</Alert> : <div className="skeleton h-[50vh] rounded-3xl" />}
      </Sheet>
    );
  }
  return <GroupForm detail={detail.data} onClose={onClose} onSaved={onSaved} />;
}

function GroupForm({ detail, onClose, onSaved }: { detail: Detail | null; onClose: () => void; onSaved: () => void }) {
  const { ctx, api, notify, allowed } = useOffice();
  const lookups = useLookups();
  const cur = ctx.company.currency;
  const readOnly = detail ? !detail.can_change : false;
  const form = useForm({
    branch_id: detail ? detail.branch_id : defaultOwner(ctx),
    name: detail?.name ?? emptyNames(),
    min_select: String(detail?.min_select ?? 1),
    max_select: String(detail?.max_select ?? 1),
    options: (detail?.options.map((o) => ({ ...o, price_delta: toInput(o.price_delta, cur), open: false })) ?? [{ name: emptyNames(), price_delta: "", is_default: false, is_active: true, recipe: [], open: true }]) as Choice[],
  });
  const v = form.values;
  const setChoice = (i: number, patch: Partial<Choice>) => form.set("options", v.options.map((o, j) => (j === i ? { ...o, ...patch } : o)));
  const lang = ctx.company.languages[0];

  const summary = (o: Choice) => {
    const delta = fromInput(o.price_delta, cur) ?? 0;
    return [nameIn(o.name, lang) || "New choice", delta ? `+${money(delta, cur)}` : null, o.is_default ? "Pre-selected" : null, !o.is_active ? "Hidden" : null].filter(Boolean).join(" · ");
  };

  return (
    <FormSheet
      title={detail ? (readOnly ? nameIn(detail.name, lang) : "Edit option group") : "New option group"}
      description={readOnly ? "A company option group. Only the owner can change it." : undefined}
      size="xl"
      readOnly={readOnly}
      busy={form.busy}
      error={form.error}
      onClose={onClose}
      onSubmit={() =>
        form.submit(async () => {
          const body = {
            ...v,
            min_select: Number(v.min_select),
            max_select: Number(v.max_select),
            options: v.options.map((o) => ({ id: o.id, name: o.name, price_delta: fromInput(o.price_delta, cur) ?? 0, is_default: o.is_default, is_active: o.is_active, ...(allowed("inventory") ? { recipe: o.recipe.filter((l) => l.ingredient_id) } : {}) })),
          };
          await api(detail ? `option-groups/${detail.id}` : "option-groups", { method: detail ? "PUT" : "POST", body });
          notify(detail ? "Option group saved." : "Option group added.");
          onSaved();
        })
      }
    >
      <fieldset disabled={readOnly} className="flex min-w-0 flex-col gap-5">
        <BelongsTo noun="option group" value={v.branch_id} onChange={(b) => form.set("branch_id", b)} existing={detail} />
        <NamesFields languages={ctx.company.languages} value={v.name} onChange={(n) => form.set("name", n)} errors={form.errors} maxLength={80} placeholders={{ km: "កម្រិតស្ករ", en: "Sugar level", zh: "甜度" }} />
        <div className="grid gap-4 sm:grid-cols-2">
          <TextField label="Customer must pick at least" type="number" min={0} max={10} value={v.min_select} onChange={(x) => form.set("min_select", x)} hint="0 = optional, 1 = required" error={form.errors.min_select} />
          <TextField label="Customer can pick at most" type="number" min={1} max={20} value={v.max_select} onChange={(x) => form.set("max_select", x)} error={form.errors.max_select} />
        </div>
        <div className="flex flex-col gap-2">
          <p className="text-sm font-semibold">Choices</p>
          {form.errors.options && <Alert>{form.errors.options}</Alert>}
          <div className="grid gap-2 lg:grid-cols-2">
            {v.options.map((o, i) => (
              <div key={o.id ?? `n${i}`} className={`rounded-2xl border ${Object.keys(form.errors).some((k) => k.startsWith(`options.${i}.`)) ? "border-[var(--danger)]" : "border-[var(--line)]"} ${o.open ? "lg:col-span-2" : ""}`}>
                <button type="button" onClick={() => setChoice(i, { open: !o.open })} className="flex w-full items-center gap-2 px-4 py-3 text-left">
                  <span className="min-w-0 flex-1 truncate text-sm font-semibold">{summary(o)}</span>
                  <ChevronDown className={`size-4 shrink-0 transition ${o.open ? "rotate-180" : ""}`} />
                </button>
                {o.open && (
                  <div className="flex flex-col gap-4 border-t border-[var(--line)] p-4">
                    <NamesFields languages={ctx.company.languages} value={o.name} onChange={(n) => setChoice(i, { name: n })} errors={form.errors} field={`options.${i}.name`} label="Choice" maxLength={80} placeholders={{ km: "ស្ករ ៥០%", en: "50% sugar", zh: "半糖" }} />
                    <div className="grid items-end gap-3 sm:grid-cols-3">
                      <MoneyField label="Extra price" currency={cur} value={o.price_delta} onChange={(p) => setChoice(i, { price_delta: p })} error={form.errors[`options.${i}.price_delta`]} />
                      <Switch label="Pre-selected" checked={o.is_default} onChange={(x) => setChoice(i, { is_default: x })} />
                      <Switch label="Available" checked={o.is_active} onChange={(x) => setChoice(i, { is_active: x })} />
                    </div>
                    {allowed("inventory") && lookups.data && (
                      <div className="flex flex-col gap-2">
                        <p className="text-sm font-semibold">Uses from stock</p>
                        <p className="text-xs text-[var(--muted)]">Extra stock this choice uses, or a swap (&quot;Oat milk&quot; instead of milk).</p>
                        <RecipeEditor lines={o.recipe} onChange={(r) => setChoice(i, { recipe: r })} lookups={lookups.data} forOption errors={form.errors} field={`options.${i}.recipe`} disabled={readOnly} />
                      </div>
                    )}
                    {!readOnly && (
                      <Button tone="ghost" size="sm" icon={Trash2} className="self-start text-[var(--danger)]" disabled={v.options.length <= 1} onClick={() => form.set("options", v.options.filter((_, j) => j !== i))}>
                        Remove this choice
                      </Button>
                    )}
                  </div>
                )}
              </div>
            ))}
          </div>
          {!readOnly && (
            <Button tone="neutral" size="sm" icon={Plus} className="self-start" onClick={() => form.set("options", [...v.options.map((o) => ({ ...o, open: false })), { name: emptyNames(), price_delta: "", is_default: false, is_active: true, recipe: [], open: true }])}>
              Add choice
            </Button>
          )}
        </div>
      </fieldset>
    </FormSheet>
  );
}
