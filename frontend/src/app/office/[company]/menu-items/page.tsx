"use client";

/* eslint-disable @next/next/no-img-element -- menu photos come from the restaurant's own storage */

import { ArrowUpDown, BookOpen, Box, Building2, Download, Eye, FlaskConical, LayoutGrid, Pencil, Plus, Settings, SlidersHorizontal, Trash2, Upload } from "lucide-react";
import { useMemo, useState } from "react";
import { OwnerBadge } from "@/components/office/badges";
import { useOffice, useOfficeData } from "@/components/office/context";
import { CheckList, FieldShell, FormSheet, ImageField, MoneyField, NamesFields, Segmented, SelectField, Switch, TextField, fromInput, toInput, useForm, type Errors } from "@/components/office/form";
import { BelongsTo, OwnerFilter, defaultOwner, sameOwner, useLookups, type Lookups } from "@/components/office/menu-shared";
import { Confirm, DataTable, FilterBar, FilterSelect, Locked, PageHeader, ReorderSheet, RowMenu, TwoLine, useDebounced } from "@/components/office/kit";
import { RecipeEditor, type RecipeLine } from "@/components/office/recipe-editor";
import Sheet from "@/components/sheet";
import { Alert, Badge, Button, Tabs } from "@/components/ui";
import { emptyNames, money, nameIn, officeDownload, officeSendFile, officeUpload, query, type Names, type Paged } from "@/lib/office";

type Row = { id: number; name: Names; label: string; image_url: string | null; category: string | null; branch_id: number | null; branch: string | null; price: number; type: "single" | "combo"; station: string; station_label: string; sku: string | null; is_active: boolean; can_change: boolean; can_share: boolean };
type Data = Paged<Row, { can_reorder: boolean; can_create: boolean }>;
type Step = { id?: number; name: Names; choices: { id?: number; menu_item_id: number | ""; extra_price: string }[] };
type Detail = {
  id: number;
  branch_id: number | null;
  branch: string | null;
  type: "single" | "combo";
  name: Names;
  description: Names;
  category_id: number;
  price: number;
  station: string;
  is_active: boolean;
  sku: string | null;
  image_url: string | null;
  sold_at: number[];
  option_groups: number[];
  suggestions: number[];
  combo_steps: { id: number; name: Names; choices: { id: number; menu_item_id: number; extra_price: number }[] }[];
  recipe: RecipeLine[];
  can_change: boolean;
};

export default function MenuItemsPage() {
  const { ctx, api, notify, fail, allowed } = useOffice();
  const [page, setPage] = useState(1);
  const [search, setSearch] = useState("");
  const [category, setCategory] = useState("");
  const [owner, setOwner] = useState("");
  const q = useDebounced(search);
  const list = useOfficeData<Data>(`menu-items${query({ page, search: q, category, owner })}`);
  const lookups = useLookups();
  const [edit, setEdit] = useState<number | "new" | null>(null);
  const [remove, setRemove] = useState<Row | null>(null);
  const [share, setShare] = useState<Row | null>(null);
  const [reorder, setReorder] = useState<Row[] | null>(null);
  const [recipes, setRecipes] = useState<"import" | "export" | null>(null);
  const cur = ctx.company.currency;
  const lang = ctx.company.languages[0];

  const toggle = async (row: Row, on: boolean) => {
    list.setData((d) => d && { ...d, rows: d.rows.map((r) => (r.id === row.id ? { ...r, is_active: on } : r)) });
    try {
      await api(`menu-items/${row.id}/active`, { method: "POST", body: { is_active: on } });
      notify(on ? `${row.label} is on the menu.` : `${row.label} is hidden from the menu.`);
    } catch (e) {
      fail(e);
      void list.reload();
    }
  };

  const openReorder = async () => {
    try {
      const all = await api<Data>("menu-items?per_page=100");
      setReorder(all.rows);
    } catch (e) {
      fail(e);
    }
  };

  return (
    <>
      <PageHeader
        icon={BookOpen}
        title="Menu items"
        description="Everything guests can order: name, price, photo, options and recipe."
        actions={
          <>
            {allowed("inventory") && (
              <>
                {ctx.is_owner && (
                  <Button tone="neutral" size="sm" icon={Upload} onClick={() => setRecipes("import")}>
                    Import recipes
                  </Button>
                )}
                <Button tone="neutral" size="sm" icon={Download} onClick={() => setRecipes("export")}>
                  Export recipes
                </Button>
              </>
            )}
            {list.data?.can_reorder && (list.data?.total ?? 0) > 1 && (
              <Button tone="neutral" size="sm" icon={ArrowUpDown} onClick={() => void openReorder()}>
                Change order
              </Button>
            )}
            {list.data?.can_create && (
              <Button icon={Plus} onClick={() => setEdit("new")}>
                New item
              </Button>
            )}
          </>
        }
      />
      <FilterBar search={search} onSearch={(v) => { setSearch(v); setPage(1); }} placeholder="Name in any language, or SKU">
        <FilterSelect label="Category" value={category} onChange={(v) => { setCategory(v); setPage(1); }} options={[{ value: "", label: "All categories" }, ...(lookups.data?.categories ?? []).map((c) => ({ value: c.id, label: c.label }))]} />
        <OwnerFilter value={owner} onChange={(v) => { setOwner(v); setPage(1); }} />
      </FilterBar>
      <DataTable
        rows={list.data?.rows}
        loading={list.loading}
        error={list.error}
        onRetry={list.reload}
        rowKey={(r) => r.id}
        onRowClick={(r) => setEdit(r.id)}
        empty={{
          icon: BookOpen,
          title: q || category ? "No items match" : "No menu items yet",
          text: "Add your first item with a name, price and photo. Make a category first if you have none.",
          action: list.data?.can_create && !q ? <Button icon={Plus} onClick={() => setEdit("new")}>New item</Button> : undefined,
        }}
        page={list.data?.page}
        pages={list.data?.pages}
        total={list.data?.total}
        onPage={setPage}
        columns={[
          {
            key: "n",
            label: "Item",
            render: (r) => (
              <span className="flex items-center gap-3">
                {r.image_url ? <img src={r.image_url} alt="" className="size-11 shrink-0 rounded-xl object-cover" /> : <span className="grid size-11 shrink-0 place-items-center rounded-xl bg-[var(--chip)] text-[var(--muted)]"><BookOpen className="size-4" /></span>}
                <TwoLine title={nameIn(r.name, lang)} sub={lang !== "en" ? (r.name.en ?? undefined) : (r.name.km ?? undefined)} />
              </span>
            ),
          },
          { key: "c", label: "Category", from: "md", render: (r) => r.category ?? "—" },
          ...(ctx.branch_count > 1 ? [{ key: "o", label: "Belongs to", from: "md" as const, render: (r: Row) => <OwnerBadge branch={r.branch} /> }] : []),
          { key: "p", label: "Price", align: "end", render: (r) => <span className="font-semibold tabular-nums">{money(r.price, cur)}</span> },
          { key: "st", label: "Ticket to", from: "lg", render: (r) => <Badge tone={r.type === "combo" ? "warn" : "neutral"}>{r.station_label}</Badge> },
          { key: "s", label: "Shown", render: (r) => <span onClick={(e) => e.stopPropagation()}><Switch compact label={`Show ${r.label}`} checked={r.is_active} disabled={!r.can_change} onChange={(v) => void toggle(r, v)} /></span> },
        ]}
        actions={(r) => (
          <RowMenu
            actions={[
              { label: r.can_change ? "Edit" : "View", icon: r.can_change ? Pencil : Eye, onClick: () => setEdit(r.id) },
              { label: "Make it a company item", icon: Building2, hidden: !r.can_share, onClick: () => setShare(r) },
              { label: "Delete", icon: Trash2, danger: true, hidden: !r.can_change, onClick: () => setRemove(r) },
            ]}
          />
        )}
      />
      {edit && lookups.data && <ItemSheet id={edit === "new" ? null : edit} lookups={lookups.data} onClose={() => setEdit(null)} onSaved={() => { void list.reload(); void lookups.reload(); }} />}
      {remove && (
        <Confirm
          title={`Delete ${remove.label}?`}
          text="It disappears from the menu at once. Old orders keep their copy of it."
          confirmLabel="Delete"
          onClose={() => setRemove(null)}
          onConfirm={async () => {
            await api(`menu-items/${remove.id}`, { method: "DELETE" });
            notify(`${remove.label} deleted.`);
            void list.reload();
          }}
        />
      )}
      {share && lookups.data && <ShareSheet row={share} lookups={lookups.data} onClose={() => setShare(null)} onSaved={list.reload} />}
      {reorder && (
        <ReorderSheet
          title="Order of menu items"
          items={reorder.map((r) => ({ id: r.id, label: r.label, sub: r.category ?? undefined }))}
          onClose={() => setReorder(null)}
          onSave={async (ids) => {
            await api("menu-items/reorder", { method: "POST", body: { ids } });
            notify("New order saved.");
            void list.reload();
          }}
        />
      )}
      {recipes === "import" && <ImportRecipes onClose={() => setRecipes(null)} />}
      {recipes === "export" && <ExportRecipes onClose={() => setRecipes(null)} />}
    </>
  );
}

/* ------------------------------------------------------------------ editor */

type TabKey = "item" | "settings" | "set" | "options" | "recipe";

/** Which tab holds the field of an error. */
function tabOf(key: string): TabKey {
  if (key.startsWith("combo_steps")) return "set";
  if (key.startsWith("recipe")) return "recipe";
  if (key.startsWith("option_groups") || key.startsWith("suggestions")) return "options";
  if (["station", "sku", "sold_at", "is_active"].some((k) => key.startsWith(k))) return "settings";
  return "item";
}

function ItemSheet({ id, lookups, onClose, onSaved }: { id: number | null; lookups: Lookups; onClose: () => void; onSaved: () => void }) {
  const detail = useOfficeData<Detail>(id ? `menu-items/${id}` : null);
  if (id && !detail.data) {
    return (
      <Sheet label="Menu item" onClose={onClose} size="xl">
        {detail.error ? <Alert>{detail.error}</Alert> : <div className="skeleton h-[60vh] rounded-3xl" />}
      </Sheet>
    );
  }
  return <ItemForm detail={detail.data} lookups={lookups} onClose={onClose} onSaved={onSaved} />;
}

function ItemForm({ detail, lookups, onClose, onSaved }: { detail: Detail | null; lookups: Lookups; onClose: () => void; onSaved: () => void }) {
  const { ctx, slug, notify, allowed } = useOffice();
  const cur = ctx.company.currency;
  const [tab, setTab] = useState<TabKey>("item");
  const [image, setImage] = useState<File | null | undefined>(undefined);
  const readOnly = detail ? !detail.can_change : false;
  const form = useForm({
    branch_id: detail ? detail.branch_id : defaultOwner(ctx),
    type: detail?.type ?? ("single" as "single" | "combo"),
    name: detail?.name ?? emptyNames(),
    description: detail?.description ?? emptyNames(),
    category_id: detail?.category_id ?? ("" as number | ""),
    price: toInput(detail?.price ?? null, cur),
    station: detail?.station ?? "kitchen",
    is_active: detail?.is_active ?? true,
    sku: detail?.sku ?? "",
    sold_at: detail?.sold_at ?? lookups.branches.map((b) => b.id),
    option_groups: detail?.option_groups ?? [],
    suggestions: detail?.suggestions ?? [],
    combo_steps: (detail?.combo_steps ?? []).map((s) => ({ id: s.id, name: s.name, choices: s.choices.map((c) => ({ id: c.id, menu_item_id: c.menu_item_id, extra_price: toInput(c.extra_price, cur) })) })) as Step[],
    recipe: detail?.recipe ?? ([] as RecipeLine[]),
  });
  const v = form.values;
  const combo = v.type === "combo";
  const owner = v.branch_id;
  const categories = sameOwner(lookups.categories, owner);
  const groups = sameOwner(lookups.option_groups, owner);
  const others = sameOwner(lookups.items, owner).filter((i) => i.id !== detail?.id);
  const singles = others.filter((i) => i.type === "single");
  const showSoldAt = ctx.is_owner && owner === null && lookups.branches.length > 1;

  const tabs = useMemo(() => {
    const t: { key: TabKey; label: string; icon: typeof BookOpen; dot?: string }[] = [
      { key: "item", label: "Item", icon: BookOpen },
      { key: "settings", label: "Settings", icon: Settings },
    ];
    if (combo) t.push({ key: "set", label: "Set", icon: LayoutGrid });
    t.push({ key: "options", label: combo ? "Suggestions" : "Options & suggestions", icon: SlidersHorizontal });
    if (!combo) t.push({ key: "recipe", label: "Recipe", icon: FlaskConical });
    const bad = new Set(Object.keys(form.errors).map(tabOf));
    return t.map((x) => (bad.has(x.key) ? { ...x, dot: "bg-[var(--danger)]" } : x));
  }, [combo, form.errors]);

  const save = () =>
    form.submit(async () => {
      const price = fromInput(v.price, cur);
      const payload = {
        ...v,
        price: price ?? "",
        category_id: v.category_id || null,
        station: combo ? null : v.station,
        combo_steps: combo ? v.combo_steps.map((s) => ({ ...s, choices: s.choices.map((c) => ({ ...c, extra_price: fromInput(c.extra_price, cur) ?? 0 })) })) : [],
        recipe: v.recipe.filter((l) => l.ingredient_id),
        ...(showSoldAt ? {} : { sold_at: undefined }),
        ...(allowed("upsell") ? {} : { suggestions: undefined }),
        ...(allowed("inventory") ? {} : { recipe: undefined }),
      };
      try {
        await officeUpload(`c/${slug}/menu-items${detail ? `/${detail.id}` : ""}`, payload, { image });
      } catch (e) {
        const fields = (e as { fields?: Errors }).fields;
        const first = fields && Object.keys(fields)[0];
        if (first) setTab(tabOf(first));
        throw e;
      }
      notify(detail ? "Menu item saved." : "Menu item added.");
      onSaved();
    });

  return (
    <FormSheet
      title={detail ? (readOnly ? nameIn(detail.name, ctx.company.languages[0]) : "Edit menu item") : "New menu item"}
      description={readOnly ? "A company item. Only the owner changes it; set this branch's price or sold out on Branches → Areas & menu." : undefined}
      size="xl"
      readOnly={readOnly}
      busy={form.busy}
      error={form.error}
      onClose={onClose}
      onSubmit={save}
    >
      <Tabs label="Parts of the item" tabs={tabs} value={tab} onChange={setTab} />
      <fieldset disabled={readOnly} className="flex min-w-0 flex-col gap-5">
        {tab === "item" && (
          <div className="grid gap-5 lg:grid-cols-[1fr_240px]">
            <div className="flex min-w-0 flex-col gap-4">
              <BelongsTo noun="item" value={v.branch_id} onChange={(b) => { form.set("branch_id", b); form.set("category_id", ""); }} existing={detail} />
              <Segmented
                label="This is"
                value={v.type}
                onChange={(t) => {
                  form.set("type", t);
                  if (t === "combo" && !v.combo_steps.length) form.set("combo_steps", [{ name: emptyNames(), choices: [{ menu_item_id: "", extra_price: "" }] }]);
                }}
                hint={combo ? 'One price for a few items the guest picks, e.g. any coffee + any pastry. Add the steps in the "Set" tab.' : allowed("combos") ? undefined : `Set menus: ${ctx.features.combos?.hint ?? ""}`}
                options={[
                  { value: "single", label: "One item", icon: Box },
                  { value: "combo", label: "A set menu", icon: LayoutGrid, disabled: !allowed("combos") && detail?.type !== "combo" },
                ]}
              />
              <NamesFields languages={ctx.company.languages} value={v.name} onChange={(n) => form.set("name", n)} errors={form.errors} placeholders={{ km: "កាហ្វេទឹកដោះគោ", en: "Iced latte", zh: "冰拿铁" }} />
              <div className="grid gap-4 sm:grid-cols-2">
                <SelectField label="Category" value={v.category_id} onChange={(c) => form.set("category_id", c ? Number(c) : "")} placeholder="Pick a category" options={categories.map((c) => ({ value: c.id, label: c.label }))} error={form.errors.category_id} hint={categories.length ? undefined : "Make a category first (Menu → Categories)."} />
                <MoneyField label="Price" currency={cur} value={v.price} onChange={(p) => form.set("price", p)} error={form.errors.price} />
              </div>
              <NamesFields languages={ctx.company.languages} value={v.description} onChange={(n) => form.set("description", n)} errors={form.errors} field="description" label="Description" multiline maxLength={1000} />
            </div>
            <ImageField label="Photo" url={detail?.image_url} file={image} onChange={setImage} maxMb={3} error={form.errors.image} />
          </div>
        )}

        {tab === "settings" && (
          <div className="grid gap-4 sm:grid-cols-2">
            {!combo && (
              <SelectField
                label="Ticket goes to"
                value={v.station}
                onChange={(s) => form.set("station", s)}
                options={lookups.stations.map((s) => ({ value: s.value, label: s.label }))}
                hint='"No preparation" = taken straight from the counter (bottled water, cake): never on a screen. A branch can also switch its Kitchen or Bar screen off.'
                error={form.errors.station}
              />
            )}
            <TextField label="SKU / code" maxLength={40} value={v.sku} onChange={(s) => form.set("sku", s)} error={form.errors.sku} />
            <div className="sm:col-span-2">
              <Switch label="Show on menu" hint="Off: guests and waiters do not see it." checked={v.is_active} onChange={(on) => form.set("is_active", on)} />
            </div>
            {showSoldAt && (
              <div className="sm:col-span-2">
                <CheckList label="Sold at" hint='The same as "Sold here" on each branch page.' options={lookups.branches.map((b) => ({ value: b.id, label: b.name }))} value={v.sold_at} onChange={(s) => form.set("sold_at", s.map(Number))} />
              </div>
            )}
          </div>
        )}

        {tab === "set" && combo && <SetSteps steps={v.combo_steps} onChange={(s) => form.set("combo_steps", s)} items={singles} errors={form.errors} />}

        {tab === "options" && (
          <div className="flex flex-col gap-5">
            {!combo && (
              <CheckList
                label="Option groups"
                hint="Choices the customer makes, like size or sugar level. Create them under Menu → Option groups."
                options={groups.map((g) => ({ value: g.id, label: g.label }))}
                value={v.option_groups}
                onChange={(g) => form.set("option_groups", g.map(Number))}
                toggleAll={false}
              />
            )}
            <Locked feature="upsell" />
            <Suggestions value={v.suggestions} onChange={(s) => form.set("suggestions", s)} items={others} disabled={!allowed("upsell")} error={form.errors.suggestions} />
          </div>
        )}

        {tab === "recipe" && !combo && (
          <div className="flex flex-col gap-3">
            <p className="text-sm text-[var(--muted)]">What ONE of this item uses. Each order takes it out of stock automatically. Extras for sizes and add-ons go on the option (Menu → Option groups).</p>
            <Locked feature="inventory" />
            <RecipeEditor lines={v.recipe} onChange={(r) => form.set("recipe", r)} lookups={lookups} errors={form.errors} price={fromInput(v.price, cur)} disabled={!allowed("inventory") || readOnly} />
          </div>
        )}
      </fieldset>
    </FormSheet>
  );
}

/** "Goes well with": up to 3 items, in order. */
function Suggestions({ value, onChange, items, disabled, error }: { value: number[]; onChange: (v: number[]) => void; items: { id: number; label: string }[]; disabled: boolean; error?: string }) {
  const label = (id: number) => items.find((i) => i.id === id)?.label ?? `#${id}`;
  return (
    <FieldShell label="Suggest with (Goes well with)" hint="After a customer adds this item, these are suggested in a small pop-up. Pick up to 3, e.g. a pastry for a coffee." error={error}>
      <div className="flex flex-wrap gap-2">
        {value.map((id, i) => (
          <span key={id} className="inline-flex items-center gap-1.5 rounded-full bg-[var(--brand-soft)] py-1 pr-1 pl-3 text-sm font-semibold text-[var(--brand-strong)]">
            {i + 1}. {label(id)}
            {!disabled && (
              <button type="button" onClick={() => onChange(value.filter((x) => x !== id))} className="grid size-6 place-items-center rounded-full hover:bg-white/50" aria-label={`Remove ${label(id)}`}>
                ×
              </button>
            )}
          </span>
        ))}
        {!value.length && <span className="text-sm text-[var(--muted)]">Nothing picked.</span>}
      </div>
      {value.length < 3 && !disabled && (
        <SelectField value="" onChange={(id) => id && onChange([...value, Number(id)])} placeholder="Add a suggestion..." options={items.filter((i) => !value.includes(i.id)).map((i) => ({ value: i.id, label: i.label }))} />
      )}
    </FieldShell>
  );
}

/** Steps of a set: each step = one pick from a few items, each with an optional extra price. */
function SetSteps({ steps, onChange, items, errors }: { steps: Step[]; onChange: (s: Step[]) => void; items: { id: number; label: string }[]; errors: Errors }) {
  const { ctx } = useOffice();
  const cur = ctx.company.currency;
  const setStep = (i: number, patch: Partial<Step>) => onChange(steps.map((s, j) => (j === i ? { ...s, ...patch } : s)));

  return (
    <div className="flex flex-col gap-4">
      <Locked feature="combos" />
      <p className="text-sm text-[var(--muted)]">Each step is one pick, e.g. &quot;Pick a drink&quot; then &quot;Pick a pastry&quot;. The guest picks one item per step, with its own choices (size, sugar...). Extra price = added to the set price for that pick.</p>
      {errors.combo_steps && <Alert>{errors.combo_steps}</Alert>}
      {steps.map((step, i) => (
        <div key={step.id ?? `s${i}`} className="flex flex-col gap-4 rounded-3xl border border-[var(--line)] p-4">
          <div className="flex items-center justify-between">
            <p className="font-bold">Step {i + 1}</p>
            <Button tone="ghost" size="sm" icon={Trash2} onClick={() => onChange(steps.filter((_, j) => j !== i))} disabled={steps.length <= 1}>
              Remove step
            </Button>
          </div>
          <NamesFields languages={ctx.company.languages} value={step.name} onChange={(n) => setStep(i, { name: n })} errors={errors} field={`combo_steps.${i}.name`} label="Step" maxLength={80} placeholders={{ km: "ជ្រើសភេសជ្ជៈ", en: "Pick a drink", zh: "选择饮品" }} />
          <FieldShell label="Guest picks one of" error={errors[`combo_steps.${i}.choices`]}>
            <div className="grid gap-2 lg:grid-cols-2">
              {step.choices.map((c, j) => (
                <div key={c.id ?? `c${j}`} className="grid grid-cols-[1fr_110px_auto] items-start gap-2 rounded-2xl bg-[var(--surface-2)] p-2">
                  <SelectField value={c.menu_item_id} onChange={(id) => setStep(i, { choices: step.choices.map((x, k) => (k === j ? { ...x, menu_item_id: id ? Number(id) : "" } : x)) })} placeholder="Pick an item" options={items.map((it) => ({ value: it.id, label: it.label }))} error={errors[`combo_steps.${i}.choices.${j}.menu_item_id`]} />
                  <MoneyField currency={cur} value={c.extra_price} placeholder="+0" onChange={(p) => setStep(i, { choices: step.choices.map((x, k) => (k === j ? { ...x, extra_price: p } : x)) })} aria-label="Extra price" />
                  <button type="button" onClick={() => setStep(i, { choices: step.choices.filter((_, k) => k !== j) })} className="grid size-11 place-items-center rounded-2xl text-[var(--muted)] hover:bg-[var(--danger-bg)] hover:text-[var(--danger)]" aria-label="Remove choice">
                    <Trash2 className="size-4" />
                  </button>
                </div>
              ))}
            </div>
          </FieldShell>
          <Button tone="neutral" size="sm" icon={Plus} className="self-start" onClick={() => setStep(i, { choices: [...step.choices, { menu_item_id: "", extra_price: "" }] })}>
            Add choice
          </Button>
        </div>
      ))}
      <Button tone="neutral" icon={Plus} className="self-start" onClick={() => onChange([...steps, { name: emptyNames(), choices: [{ menu_item_id: "", extra_price: "" }] }])}>
        Add step
      </Button>
    </div>
  );
}

/* ------------------------------------------------------------------ share, recipes */

function ShareSheet({ row, lookups, onClose, onSaved }: { row: Row; lookups: Lookups; onClose: () => void; onSaved: () => void }) {
  const { api, notify } = useOffice();
  const form = useForm({ category_id: "" as number | "", sold_at: row.branch_id ? [row.branch_id] : ([] as number[]) });
  return (
    <FormSheet
      title={`Make ${row.label} a company item`}
      description="Every branch can then sell it. Only you can change it afterwards; branches can still set their own price or mark it sold out."
      size="md"
      submitLabel="Make it a company item"
      busy={form.busy}
      error={form.error}
      onClose={onClose}
      onSubmit={() =>
        form.submit(async () => {
          const r = await api<{ message: string }>(`menu-items/${row.id}/share`, { method: "POST", body: form.values });
          notify(r.message);
          onSaved();
        })
      }
    >
      <SelectField label="Company category" value={form.values.category_id} onChange={(c) => form.set("category_id", c ? Number(c) : "")} placeholder="Pick a category" options={lookups.categories.filter((c) => c.branch_id === null).map((c) => ({ value: c.id, label: c.label }))} error={form.errors.category_id} />
      <CheckList label="Sold at" options={lookups.branches.map((b) => ({ value: b.id, label: b.name }))} value={form.values.sold_at} onChange={(s) => form.set("sold_at", s.map(Number))} error={form.errors.sold_at} />
    </FormSheet>
  );
}

function ImportRecipes({ onClose }: { onClose: () => void }) {
  const { slug, notify } = useOffice();
  const [file, setFile] = useState<File | null>(null);
  const columns = useOfficeData<{ columns: string[] }>("menu-items/recipes/columns");
  const form = useForm({});
  return (
    <FormSheet
      title="Import recipes from Excel or CSV"
      description="Replaces the recipe of each menu item in the file. Tip: Export recipes first, edit it in Excel, then import it back."
      size="md"
      submitLabel="Import"
      busy={form.busy}
      error={form.error}
      onClose={onClose}
      onSubmit={() =>
        form.submit(async () => {
          if (!file) throw new Error("Pick a file first.");
          const r = await officeSendFile<{ message: string }>(`c/${slug}/menu-items/recipes/import`, file);
          notify(r.message);
        })
      }
    >
      <p className="rounded-2xl bg-[var(--surface-2)] px-4 py-3 text-sm">
        <span className="font-semibold">Columns: </span>
        {columns.data?.columns.join(", ") ?? "…"}
      </p>
      <FieldShell label="File (.xlsx or .csv)">
        <input type="file" accept=".xlsx,.xls,.csv,text/csv" onChange={(e) => setFile(e.target.files?.[0] ?? null)} className="block w-full text-sm file:mr-3 file:rounded-full file:border-0 file:bg-[var(--chip)] file:px-4 file:py-2 file:font-semibold" />
      </FieldShell>
    </FormSheet>
  );
}

function ExportRecipes({ onClose }: { onClose: () => void }) {
  const { slug, notify } = useOffice();
  const form = useForm({ format: "xlsx" });
  return (
    <FormSheet
      title="Export recipes"
      size="md"
      submitLabel="Download"
      busy={form.busy}
      error={form.error}
      onClose={onClose}
      onSubmit={() =>
        form.submit(async () => {
          await officeDownload(`c/${slug}/menu-items/recipes/export?format=${form.values.format}`, `recipes.${form.values.format}`);
          notify("Your file is downloading.");
        })
      }
    >
      <SelectField label="Format" value={form.values.format} onChange={(f) => form.set("format", f)} options={[{ value: "xlsx", label: "Excel (.xlsx)" }, { value: "csv", label: "CSV" }]} />
    </FormSheet>
  );
}

