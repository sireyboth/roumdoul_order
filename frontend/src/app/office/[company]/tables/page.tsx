"use client";

/* eslint-disable @next/next/no-img-element -- QR pictures are made by our own server */

import Link from "next/link";
import { Download, ExternalLink, LayoutGrid, Pencil, Plus, Printer, QrCode, RefreshCw, Trash2 } from "lucide-react";
import { useEffect, useState } from "react";
import { useOffice, useOfficeData } from "@/components/office/context";
import { Checkbox, FormSheet, SelectField, Switch, TextField, useForm } from "@/components/office/form";
import { Confirm, DataTable, FilterBar, FilterSelect, PageHeader, RowMenu, useDebounced } from "@/components/office/kit";
import Sheet from "@/components/sheet";
import { Alert, Button } from "@/components/ui";
import { officeBlobUrl, officeDownload, query, type Paged } from "@/lib/office";

type Row = { id: number; name: string; branch_id: number; branch: string | null; branch_code: string | null; table_area_id: number | null; area: string | null; seats: number | null; is_active: boolean; url: string };
type AreaOpt = { id: number; branch_id: number; name: string };
type Data = Paged<Row, { can_create: boolean; areas: AreaOpt[] }>;

export default function TablesPage() {
  const { ctx, slug, api, notify, fail } = useOffice();
  const [page, setPage] = useState(1);
  const [search, setSearch] = useState("");
  const [branch, setBranch] = useState("");
  const q = useDebounced(search);
  const list = useOfficeData<Data>(`tables${query({ page, search: q, branch })}`);
  const [edit, setEdit] = useState<Row | "new" | null>(null);
  const [many, setMany] = useState(false);
  const [qr, setQr] = useState<Row | null>(null);
  const [regen, setRegen] = useState<Row | null>(null);
  const [remove, setRemove] = useState<Row[] | null>(null);
  const [picked, setPicked] = useState<number[]>([]);

  const toggle = async (row: Row, on: boolean) => {
    list.setData((d) => d && { ...d, rows: d.rows.map((r) => (r.id === row.id ? { ...r, is_active: on } : r)) });
    try {
      await api(`tables/${row.id}/active`, { method: "POST", body: { is_active: on } });
      notify(on ? `Table ${row.name} takes orders.` : `Table ${row.name} is switched off.`);
    } catch (e) {
      fail(e);
      void list.reload();
    }
  };

  const rows = list.data?.rows;
  const allPicked = !!rows?.length && rows.every((r) => picked.includes(r.id));

  return (
    <>
      <PageHeader
        icon={QrCode}
        title="Tables & QR codes"
        description="Each table has its own QR code. Print it and put it on the table; guests scan it to order."
        actions={
          list.data?.can_create && (
            <>
              <Button tone="neutral" icon={LayoutGrid} onClick={() => setMany(true)}>
                Add many tables
              </Button>
              <Button icon={Plus} onClick={() => setEdit("new")}>
                New table
              </Button>
            </>
          )
        }
      />
      {list.data && !list.data.can_create && (
        <Alert tone="warn" title="Table limit reached">
          Your plan has no room for more tables.{" "}
          {ctx.is_owner && (
            <Link href={`/office/${slug}/plan`} className="font-semibold underline">
              See plans
            </Link>
          )}
        </Alert>
      )}
      <FilterBar search={search} onSearch={(v) => { setSearch(v); setPage(1); }} placeholder="Table name">
        {ctx.branches.length > 1 && <FilterSelect label="Branch" value={branch} onChange={(v) => { setBranch(v); setPage(1); }} options={[{ value: "", label: "All branches" }, ...ctx.branches.map((b) => ({ value: b.id, label: b.name }))]} />}
        {picked.length > 0 && (
          <Button tone="danger" size="sm" icon={Trash2} onClick={() => setRemove(rows?.filter((r) => picked.includes(r.id)) ?? [])}>
            Delete {picked.length} selected
          </Button>
        )}
      </FilterBar>
      <DataTable
        rows={rows}
        loading={list.loading}
        error={list.error}
        onRetry={list.reload}
        rowKey={(r) => r.id}
        onRowClick={(r) => setQr(r)}
        empty={{
          icon: QrCode,
          title: q ? "No tables match" : "No tables yet",
          text: "Add your tables (or many at once). Each table gets its own QR code to print.",
          action: list.data?.can_create && !q ? <Button icon={LayoutGrid} onClick={() => setMany(true)}>Add many tables</Button> : undefined,
        }}
        page={list.data?.page}
        pages={list.data?.pages}
        total={list.data?.total}
        onPage={(p) => { setPage(p); setPicked([]); }}
        columns={[
          {
            key: "pick",
            label: <span onClick={(e) => e.stopPropagation()}><Checkbox label={<span className="sr-only">Select all</span>} checked={allPicked} onChange={(on) => setPicked(on ? (rows ?? []).map((r) => r.id) : [])} /></span>,
            render: (r) => <span onClick={(e) => e.stopPropagation()}><Checkbox label={<span className="sr-only">Select {r.name}</span>} checked={picked.includes(r.id)} onChange={(on) => setPicked((p) => (on ? [...p, r.id] : p.filter((x) => x !== r.id)))} /></span>,
            className: "w-10",
          },
          { key: "n", label: "Table", render: (r) => <span className="font-bold">{r.name}</span> },
          { key: "b", label: "Branch", from: "md", render: (r) => r.branch },
          { key: "a", label: "Area", render: (r) => r.area ?? <span className="text-[var(--muted)]">—</span> },
          { key: "s", label: "Seats", from: "sm", render: (r) => r.seats ?? "—" },
          { key: "on", label: "Active", render: (r) => <span onClick={(e) => e.stopPropagation()}><Switch compact label={`Table ${r.name} takes orders`} checked={r.is_active} onChange={(v) => void toggle(r, v)} /></span> },
        ]}
        actions={(r) => (
          <span className="flex items-center justify-end gap-1">
            <Button tone="ghost" size="sm" icon={QrCode} onClick={() => setQr(r)}>
              <span className="hidden sm:inline">QR</span>
            </Button>
            <RowMenu
              actions={[
                { label: "Open customer menu", icon: ExternalLink, onClick: () => window.open(r.url, "_blank", "noopener") },
                { label: "Download QR (SVG)", icon: Download, onClick: () => void officeDownload(`c/${slug}/tables/${r.id}/qr?download=1`, `table-${r.name}.svg`).catch(fail) },
                { label: "Edit", icon: Pencil, onClick: () => setEdit(r) },
                { label: "Make new QR code", icon: RefreshCw, danger: true, onClick: () => setRegen(r) },
                { label: "Delete", icon: Trash2, danger: true, onClick: () => setRemove([r]) },
              ]}
            />
          </span>
        )}
      />
      {edit && list.data && <TableSheet row={edit === "new" ? null : edit} areas={list.data.areas} onClose={() => setEdit(null)} onSaved={list.reload} />}
      {many && list.data && <ManySheet areas={list.data.areas} onClose={() => setMany(false)} onSaved={list.reload} />}
      {qr && <QrSheet row={qr} onClose={() => setQr(null)} />}
      {regen && (
        <Confirm
          title={`New QR code for table ${regen.name}?`}
          text="The old printed QR code for this table stops working straight away. Use this if a QR code was copied or shared."
          confirmLabel="Make new QR code"
          onClose={() => setRegen(null)}
          onConfirm={async () => {
            await api(`tables/${regen.id}/new-qr`, { method: "POST" });
            notify("New QR code ready. Print and replace the old one.");
            void list.reload();
          }}
        />
      )}
      {remove && (
        <Confirm
          title={remove.length === 1 ? `Delete table ${remove[0].name}?` : `Delete ${remove.length} tables?`}
          text="Their QR codes stop working. Old orders and bills stay."
          confirmLabel="Delete"
          onClose={() => setRemove(null)}
          onConfirm={async () => {
            await api("tables/delete", { method: "POST", body: { ids: remove.map((r) => r.id) } });
            notify(remove.length === 1 ? "Table deleted." : `${remove.length} tables deleted.`);
            setPicked([]);
            void list.reload();
          }}
        />
      )}
    </>
  );
}

function BranchArea({ branchId, areaId, areas, onBranch, onArea, errors }: { branchId: string; areaId: string; areas: AreaOpt[]; onBranch: (v: string) => void; onArea: (v: string) => void; errors: Record<string, string> }) {
  const { ctx } = useOffice();
  return (
    <div className="grid gap-4 sm:grid-cols-2">
      <SelectField label="Branch" value={branchId} onChange={(v) => { onBranch(v); onArea(""); }} options={ctx.branches.map((b) => ({ value: b.id, label: b.name }))} error={errors.branch_id} />
      <SelectField label="Area" value={areaId} onChange={onArea} placeholder="No area" options={areas.filter((a) => String(a.branch_id) === branchId).map((a) => ({ value: a.id, label: a.name }))} hint="Add areas (Indoor, Terrace...) on Branches → Areas & menu." error={errors.table_area_id} />
    </div>
  );
}

function TableSheet({ row, areas, onClose, onSaved }: { row: Row | null; areas: AreaOpt[]; onClose: () => void; onSaved: () => void }) {
  const { ctx, api, notify } = useOffice();
  const form = useForm({ branch_id: String(row?.branch_id ?? ctx.branches[0]?.id ?? ""), table_area_id: String(row?.table_area_id ?? ""), name: row?.name ?? "", seats: row?.seats ? String(row.seats) : "", is_active: row?.is_active ?? true });
  const v = form.values;
  return (
    <FormSheet
      title={row ? `Edit table ${row.name}` : "New table"}
      size="md"
      busy={form.busy}
      error={form.error}
      onClose={onClose}
      onSubmit={() =>
        form.submit(async () => {
          await api(row ? `tables/${row.id}` : "tables", { method: row ? "PUT" : "POST", body: { ...v, branch_id: Number(v.branch_id), table_area_id: v.table_area_id ? Number(v.table_area_id) : null, seats: v.seats ? Number(v.seats) : null } });
          notify(row ? "Table saved." : "Table added. Its QR code is ready.");
          onSaved();
        })
      }
    >
      <BranchArea branchId={v.branch_id} areaId={v.table_area_id} areas={areas} onBranch={(x) => form.set("branch_id", x)} onArea={(x) => form.set("table_area_id", x)} errors={form.errors} />
      <div className="grid gap-4 sm:grid-cols-2">
        <TextField label="Table name" required maxLength={40} placeholder="T1" value={v.name} onChange={(x) => form.set("name", x)} error={form.errors.name} />
        <TextField label="Seats" type="number" min={1} max={99} value={v.seats} onChange={(x) => form.set("seats", x)} error={form.errors.seats} />
      </div>
      <Switch label="Accepting orders" checked={v.is_active} onChange={(x) => form.set("is_active", x)} />
    </FormSheet>
  );
}

function ManySheet({ areas, onClose, onSaved }: { areas: AreaOpt[]; onClose: () => void; onSaved: () => void }) {
  const { ctx, api, notify } = useOffice();
  const form = useForm({ branch_id: String(ctx.branches[0]?.id ?? ""), table_area_id: "", prefix: "T", from: "1", to: "10" });
  const v = form.values;
  return (
    <FormSheet
      title="Add many tables"
      description="Makes T1, T2, T3... in one go. Names that already exist are skipped."
      size="md"
      submitLabel="Add tables"
      busy={form.busy}
      error={form.error}
      onClose={onClose}
      onSubmit={() =>
        form.submit(async () => {
          const r = await api<{ message: string }>("tables/many", { method: "POST", body: { ...v, branch_id: Number(v.branch_id), table_area_id: v.table_area_id ? Number(v.table_area_id) : null, from: Number(v.from), to: Number(v.to) } });
          notify(r.message);
          onSaved();
        })
      }
    >
      <BranchArea branchId={v.branch_id} areaId={v.table_area_id} areas={areas} onBranch={(x) => form.set("branch_id", x)} onArea={(x) => form.set("table_area_id", x)} errors={form.errors} />
      <div className="grid grid-cols-3 gap-3">
        <TextField label="Prefix" maxLength={10} value={v.prefix} onChange={(x) => form.set("prefix", x)} hint="T makes T1, T2..." />
        <TextField label="From" type="number" min={1} value={v.from} onChange={(x) => form.set("from", x)} error={form.errors.from} />
        <TextField label="To" type="number" max={500} value={v.to} onChange={(x) => form.set("to", x)} error={form.errors.to} />
      </div>
      <p className="text-sm text-[var(--muted)]">
        Preview: {v.prefix}
        {v.from}, {v.prefix}
        {Number(v.from) + 1} … {v.prefix}
        {v.to}
      </p>
    </FormSheet>
  );
}

function QrSheet({ row, onClose }: { row: Row; onClose: () => void }) {
  const { slug, fail } = useOffice();
  const [src, setSrc] = useState<string | null>(null);
  useEffect(() => {
    let url: string | null = null;
    officeBlobUrl(`c/${slug}/tables/${row.id}/qr`)
      .then((u) => {
        url = u;
        setSrc(u);
      })
      .catch(fail);
    return () => {
      if (url) URL.revokeObjectURL(url);
    };
  }, [row.id, slug, fail]);

  const print = () => {
    if (!src) return;
    const w = window.open("", "_blank", "width=480,height=640");
    if (!w) return;
    w.document.write(`<html><head><title>Table ${row.name}</title></head><body style="font-family:sans-serif;text-align:center;padding:24px"><h1 style="margin:0 0 4px">Table ${row.name}</h1><p style="margin:0 0 16px;color:#666">${row.branch ?? ""}</p><img src="${src}" style="width:300px;height:300px"/><p style="font-size:18px">Scan to order · ស្កេនដើម្បីកុម្ម៉ង់</p><script>setTimeout(()=>{print();},300)</script></body></html>`);
    w.document.close();
  };

  return (
    <Sheet label={`Table ${row.name}`} onClose={onClose} size="md">
      <header className="pr-10 text-center">
        <h2 className="text-xl font-bold">Table {row.name}</h2>
        <p className="text-sm text-[var(--muted)]">
          {row.branch}
          {row.area ? ` · ${row.area}` : ""}
        </p>
      </header>
      <div className="mx-auto grid size-64 place-items-center rounded-3xl bg-white p-4 shadow-card">{src ? <img src={src} alt={`QR code for table ${row.name}`} className="size-full" /> : <div className="skeleton size-full rounded-2xl" />}</div>
      <p className="text-center text-xs break-all text-[var(--muted)]">{row.url}</p>
      <div className="flex flex-wrap justify-center gap-2">
        <Button icon={Printer} onClick={print} disabled={!src}>
          Print
        </Button>
        <Button tone="neutral" icon={Download} onClick={() => void officeDownload(`c/${slug}/tables/${row.id}/qr?download=1`, `table-${row.name}.svg`).catch(fail)}>
          Download
        </Button>
        <a href={row.url} target="_blank" rel="noopener" className="inline-flex h-11 items-center gap-2 rounded-2xl px-4 font-semibold text-[var(--brand)] hover:bg-[var(--brand-soft)]">
          <ExternalLink className="size-[18px]" /> Open menu
        </a>
      </div>
    </Sheet>
  );
}
