"use client";

import Link from "next/link";
import { Pencil, Plus, UserMinus, Users } from "lucide-react";
import { useState } from "react";
import { useOffice, useOfficeData } from "@/components/office/context";
import { CheckList, FormSheet, SelectField, Switch, TextField, useForm } from "@/components/office/form";
import { Confirm, DataTable, FilterBar, FilterSelect, PageHeader, RowMenu, TwoLine, useDebounced } from "@/components/office/kit";
import { Alert, Badge, Button } from "@/components/ui";
import { query, type Paged } from "@/lib/office";

type Row = { id: number; user_id: number; name: string; email: string; phone: string | null; role: string; role_label: string; branch_ids: number[]; branches: string; is_active: boolean; has_pin: boolean; is_me: boolean; can_edit: boolean; can_remove: boolean };
type Data = Paged<Row, { roles: { value: string; label: string }[]; branches: { id: number; name: string }[]; many_branches: boolean; can_create: boolean }>;

const ROLE_TONES: Record<string, "brand" | "accent" | "neutral" | "warn"> = { owner: "accent", manager: "brand", cashier: "neutral", kitchen: "warn", waiter: "neutral", stock: "neutral" };
const ROLE_HINTS: Record<string, string> = {
  owner: "Everything, every branch. Pays the plan.",
  manager: "Back office and every staff screen at their branches.",
  cashier: "Cashier screen: bills, payments, cash drawer.",
  kitchen: "Kitchen and Bar screens.",
  waiter: "Waiter screen: calls and ready orders (looks only).",
  stock: "Stock screen: deliveries, waste, counts.",
};

export default function StaffPage() {
  const { ctx, slug, api, notify, fail } = useOffice();
  const [page, setPage] = useState(1);
  const [search, setSearch] = useState("");
  const [role, setRole] = useState("");
  const q = useDebounced(search);
  const list = useOfficeData<Data>(`staff${query({ page, search: q, role })}`);
  const [edit, setEdit] = useState<Row | "new" | null>(null);
  const [remove, setRemove] = useState<Row | null>(null);

  const toggle = async (row: Row, on: boolean) => {
    list.setData((d) => d && { ...d, rows: d.rows.map((r) => (r.id === row.id ? { ...r, is_active: on } : r)) });
    try {
      await api(`staff/${row.id}/active`, { method: "POST", body: { is_active: on } });
      notify(on ? `${row.name} can sign in again.` : `${row.name} can no longer sign in.`);
    } catch (e) {
      fail(e);
      void list.reload();
    }
  };

  return (
    <>
      <PageHeader
        icon={Users}
        title="Staff"
        description="Everyone who works here. Owners and managers use this back office; cashiers, kitchen and waiters sign in to the staff screens with the same email and password."
        actions={
          <Button icon={Plus} disabled={!list.data?.can_create} onClick={() => setEdit("new")}>
            Add staff
          </Button>
        }
      />
      {list.data && !list.data.can_create && (
        <Alert tone="warn" title="Staff limit reached">
          Your plan has no room for more staff.{" "}
          {ctx.is_owner && (
            <Link href={`/office/${slug}/plan`} className="font-semibold underline">
              See plans
            </Link>
          )}
        </Alert>
      )}
      <FilterBar search={search} onSearch={(v) => { setSearch(v); setPage(1); }} placeholder="Name or email">
        <FilterSelect label="Role" value={role} onChange={(v) => { setRole(v); setPage(1); }} options={[{ value: "", label: "Every role" }, ...(list.data?.roles ?? []).map((r) => ({ value: r.value, label: r.label }))]} />
      </FilterBar>
      <DataTable
        rows={list.data?.rows}
        loading={list.loading}
        error={list.error}
        onRetry={list.reload}
        rowKey={(r) => r.id}
        onRowClick={(r) => r.can_edit && setEdit(r)}
        empty={{ icon: Users, title: q ? "No one matches" : "No staff yet", text: "Add kitchen, waiter and cashier accounts for the staff screens." }}
        page={list.data?.page}
        pages={list.data?.pages}
        total={list.data?.total}
        onPage={setPage}
        columns={[
          {
            key: "n",
            label: "Name",
            render: (r) => (
              <span className="flex items-center gap-3">
                <span className="grid size-9 shrink-0 place-items-center rounded-full bg-[var(--chip)] text-sm font-bold">{r.name.slice(0, 1).toUpperCase()}</span>
                <TwoLine title={<>{r.name}{r.is_me && <span className="ml-1.5 text-xs font-normal text-[var(--muted)]">(you)</span>}</>} sub={r.email} />
              </span>
            ),
          },
          { key: "p", label: "Phone", from: "xl", render: (r) => r.phone ?? "—" },
          { key: "r", label: "Role", render: (r) => <Badge tone={ROLE_TONES[r.role] ?? "neutral"}>{r.role_label}</Badge> },
          ...(list.data?.many_branches ? [{ key: "b", label: "Branches", from: "lg" as const, render: (r: Row) => <span className={r.branches.startsWith("None") ? "font-semibold text-[var(--danger)]" : "text-[var(--muted)]"}>{r.branches}</span> }] : []),
          { key: "a", label: "Can sign in", render: (r) => <span onClick={(e) => e.stopPropagation()}><Switch compact label={`${r.name} can sign in`} checked={r.is_active} disabled={r.is_me || !r.can_edit} onChange={(v) => void toggle(r, v)} /></span> },
        ]}
        actions={(r) => (
          <RowMenu
            actions={[
              { label: "Edit", icon: Pencil, hidden: !r.can_edit, onClick: () => setEdit(r) },
              { label: "Remove from staff", icon: UserMinus, danger: true, hidden: !r.can_remove, onClick: () => setRemove(r) },
            ]}
          />
        )}
      />
      {edit && list.data && <StaffSheet row={edit === "new" ? null : edit} data={list.data} onClose={() => setEdit(null)} onSaved={list.reload} />}
      {remove && (
        <Confirm
          title={`Remove ${remove.name}?`}
          text="They lose access to this restaurant. Their account and past records stay."
          confirmLabel="Remove"
          onClose={() => setRemove(null)}
          onConfirm={async () => {
            await api(`staff/${remove.id}`, { method: "DELETE" });
            notify(`${remove.name} removed.`);
            void list.reload();
          }}
        />
      )}
    </>
  );
}

function StaffSheet({ row, data, onClose, onSaved }: { row: Row | null; data: Data; onClose: () => void; onSaved: () => void }) {
  const { api, notify } = useOffice();
  const form = useForm({ name: row?.name ?? "", email: row?.email ?? "", phone: row?.phone ?? "", password: "", role: row?.role ?? "waiter", branch_ids: row?.branch_ids ?? (data.branches.length === 1 ? [data.branches[0].id] : ([] as number[])), pin: "", is_active: row?.is_active ?? true });
  const v = form.values;
  const self = row?.is_me ?? false;
  const needsBranches = v.role !== "owner" && data.many_branches;
  const lead = v.role === "owner" || v.role === "manager";

  return (
    <FormSheet
      title={row ? `Edit ${row.name}` : "Add staff"}
      description={row ? undefined : "Someone who already has a Roumdoul Order account keeps their password."}
      size="lg"
      busy={form.busy}
      error={form.error}
      onClose={onClose}
      onSubmit={() =>
        form.submit(async () => {
          await api(row ? `staff/${row.id}` : "staff", { method: row ? "PUT" : "POST", body: { ...v, email: row ? undefined : v.email, password: v.password || undefined, pin: v.pin || undefined, role: self ? undefined : v.role } });
          notify(row ? "Staff member saved." : `${v.name} added. They can sign in now.`);
          onSaved();
        })
      }
    >
      <div className="grid gap-4 sm:grid-cols-2">
        <TextField label="Name" required maxLength={120} value={v.name} onChange={(x) => form.set("name", x)} error={form.errors.name} />
        <TextField label="Email" type="email" required={!row} disabled={!!row} maxLength={255} hint="Used to sign in." value={v.email} onChange={(x) => form.set("email", x)} error={form.errors.email} />
        <TextField label="Phone" type="tel" maxLength={30} value={v.phone} onChange={(x) => form.set("phone", x)} error={form.errors.phone} />
        <TextField label="Password" type="password" autoComplete="new-password" minLength={8} value={v.password} onChange={(x) => form.set("password", x)} hint={row ? "Leave empty to keep the current password." : "8 or more characters. Only used for new accounts."} error={form.errors.password} />
      </div>
      <SelectField label="Role" value={v.role} onChange={(x) => form.set("role", x)} disabled={self} options={data.roles.map((r) => ({ value: r.value, label: r.label }))} hint={self ? "You cannot change your own role." : ROLE_HINTS[v.role]} error={form.errors.role} />
      {needsBranches && (
        <CheckList
          label="Branches"
          hint={self ? "You cannot change your own branches." : "They only see and work at these branches. Owners always see every branch."}
          options={data.branches.map((b) => ({ value: b.id, label: b.name, disabled: self }))}
          value={v.branch_ids}
          onChange={(x) => form.set("branch_ids", x.map(Number))}
          error={form.errors.branch_ids}
        />
      )}
      {lead && (
        <TextField label="Manager PIN" type="password" inputMode="numeric" maxLength={6} value={v.pin} onChange={(x) => form.set("pin", x.replace(/\D/g, ""))} hint={row?.has_pin ? "A PIN is set. Type a new one to change it (4 to 6 digits). Approves voids and refunds on the staff screens." : "4 to 6 digits. Approves voids and refunds on the staff screens."} error={form.errors.pin} wrapClass="sm:max-w-xs" />
      )}
      <Switch label="Can sign in" checked={v.is_active} disabled={self} onChange={(x) => form.set("is_active", x)} />
    </FormSheet>
  );
}
