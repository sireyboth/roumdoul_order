"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { ArrowUpDown, LayoutGrid, Pencil, Plus, Store, Trash2 } from "lucide-react";
import { useState } from "react";
import { useOffice, useOfficeData } from "@/components/office/context";
import { Switch } from "@/components/office/form";
import { Confirm, DataTable, PageHeader, ReorderSheet, RowMenu, TwoLine } from "@/components/office/kit";
import { BranchSheet } from "@/components/office/branch-sheet";
import { Alert, Badge, Button } from "@/components/ui";

type Row = { id: number; name: string; code: string | null; phone: string | null; address: string | null; tables: number; is_active: boolean; day_ends_at: string; screens: string; location: string };
type Data = { rows: Row[]; can_create: boolean; at_limit: boolean; can_reorder: boolean };

export default function BranchesPage() {
  const { ctx, slug, api, notify, fail, refresh } = useOffice();
  const router = useRouter();
  const list = useOfficeData<Data>("branches");
  const [edit, setEdit] = useState<number | "new" | null>(null);
  const [remove, setRemove] = useState<Row | null>(null);
  const [reorder, setReorder] = useState(false);

  const toggle = async (row: Row, on: boolean) => {
    list.setData((d) => d && { ...d, rows: d.rows.map((r) => (r.id === row.id ? { ...r, is_active: on } : r)) });
    try {
      await api(`branches/${row.id}/active`, { method: "POST", body: { is_active: on } });
      notify(on ? `${row.name} is open for orders.` : `${row.name} is closed for orders.`);
    } catch (e) {
      fail(e);
      void list.reload();
    }
  };

  return (
    <>
      <PageHeader
        icon={Store}
        title="Branches"
        description="Each shop of your restaurant: address, opening day, printing, screens and where guests may order from."
        actions={
          <>
            {list.data?.can_reorder && (list.data?.rows.length ?? 0) > 1 && (
              <Button tone="neutral" icon={ArrowUpDown} onClick={() => setReorder(true)}>
                Change order
              </Button>
            )}
            {ctx.is_owner && (
              <Button icon={Plus} disabled={!list.data?.can_create} title={list.data?.at_limit ? "Your plan has no room for another branch." : undefined} onClick={() => setEdit("new")}>
                New branch
              </Button>
            )}
          </>
        }
      />
      {ctx.is_owner && list.data?.at_limit && (
        <Alert tone="warn" title="Branch limit reached">
          Your plan has no room for another branch.{" "}
          <Link href={`/office/${slug}/plan`} className="font-semibold underline">
            See plans
          </Link>
        </Alert>
      )}
      <DataTable
        rows={list.data?.rows}
        loading={list.loading}
        error={list.error}
        onRetry={list.reload}
        rowKey={(r) => r.id}
        onRowClick={(r) => setEdit(r.id)}
        empty={{ icon: Store, title: "No branches", text: "Your first branch was made when you registered." }}
        columns={[
          { key: "n", label: "Branch", render: (r) => <TwoLine title={r.name} sub={r.address ?? undefined} /> },
          { key: "c", label: "Code", from: "sm", render: (r) => (r.code ? <Badge>{r.code}</Badge> : "—") },
          { key: "t", label: "Tables", render: (r) => r.tables },
          { key: "s", label: "Screens", from: "lg", render: (r) => <span className="text-[var(--muted)]">{r.screens}</span> },
          { key: "l", label: "QR only inside", from: "xl", render: (r) => <Badge tone={r.location === "Off" ? "neutral" : "brand"}>{r.location}</Badge> },
          { key: "o", label: "Open", render: (r) => <span onClick={(e) => e.stopPropagation()}><Switch compact label={`${r.name} open for orders`} checked={r.is_active} onChange={(v) => void toggle(r, v)} /></span> },
        ]}
        actions={(r) => (
          <span className="flex items-center justify-end gap-1">
            <Link href={`/office/${slug}/branches/${r.id}`} className="hidden items-center gap-1.5 rounded-full px-3 py-1.5 text-sm font-semibold text-[var(--brand)] hover:bg-[var(--brand-soft)] sm:inline-flex">
              <LayoutGrid className="size-4" /> Areas & menu
            </Link>
            <RowMenu
              actions={[
                { label: "Edit branch", icon: Pencil, onClick: () => setEdit(r.id) },
                { label: "Areas & menu", icon: LayoutGrid, onClick: () => router.push(`/office/${slug}/branches/${r.id}`) },
                { label: "Delete branch", icon: Trash2, danger: true, hidden: !ctx.is_owner || (list.data?.rows.length ?? 0) <= 1, onClick: () => setRemove(r) },
              ]}
            />
          </span>
        )}
      />
      {edit && <BranchSheet id={edit === "new" ? null : edit} onClose={() => setEdit(null)} onSaved={() => { void list.reload(); void refresh(); }} />}
      {remove && (
        <Confirm
          title={`Delete ${remove.name}?`}
          text="Its tables and QR codes stop working. Old orders, bills and reports stay. To pause it instead, switch off “Open”."
          confirmLabel="Delete branch"
          onClose={() => setRemove(null)}
          onConfirm={async () => {
            await api(`branches/${remove.id}`, { method: "DELETE" });
            notify(`${remove.name} deleted.`);
            void list.reload();
            void refresh();
          }}
        />
      )}
      {reorder && list.data && (
        <ReorderSheet
          title="Order of branches"
          items={list.data.rows.map((r) => ({ id: r.id, label: r.name, sub: r.code ?? undefined }))}
          onClose={() => setReorder(false)}
          onSave={async (ids) => {
            await api("branches/reorder", { method: "POST", body: { ids } });
            notify("New order saved.");
            void list.reload();
            void refresh();
          }}
        />
      )}
    </>
  );
}
