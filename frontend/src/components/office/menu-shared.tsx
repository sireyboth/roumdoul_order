"use client";

import { Badge } from "@/components/ui";
import type { Lang } from "@/lib/office";
import { useOffice, useOfficeData } from "./context";
import { FieldShell, SelectField } from "./form";
import { FilterSelect } from "./kit";

export type Lookup = { id: number; label: string; branch_id: number | null };
export type Lookups = {
  categories: Lookup[];
  option_groups: Lookup[];
  items: (Lookup & { type: "single" | "combo"; price: number })[];
  all_items: { id: number; label: string }[];
  ingredients: { id: number; name: string; units: { id: number; label: string }[] }[];
  branches: { id: number; name: string }[];
  stations: { value: string; label: string }[];
  has_branches: boolean;
};

export function useLookups() {
  return useOfficeData<Lookups>("menu/lookups");
}

/** Rows an item of this owner may use: a company row only company rows, a branch row also its own branch's. */
export function sameOwner<T extends { branch_id: number | null }>(rows: T[], branchId: number | null): T[] {
  return rows.filter((r) => r.branch_id === null || (branchId !== null && r.branch_id === branchId));
}

/** "Belongs to": the owner picks the whole company or one branch; a manager one of their branches. Fixed after creating. */
export function BelongsTo({ noun, value, onChange, existing, error }: { noun: string; value: number | null; onChange: (v: number | null) => void; existing?: { branch: string | null } | null; error?: string }) {
  const { ctx } = useOffice();
  const nothingToPick = ctx.menu_branches.length <= 1 && ctx.is_owner;
  if (nothingToPick || ctx.branch_count <= 1) return null;

  if (existing) {
    return (
      <FieldShell label="Belongs to" hint="Set when it was created. It cannot be changed.">
        <span>{existing.branch ? <Badge tone="warn">{existing.branch}</Badge> : <Badge>Whole company</Badge>}</span>
      </FieldShell>
    );
  }

  return (
    <SelectField
      label="Belongs to"
      value={value ?? ""}
      onChange={(v) => onChange(v ? Number(v) : null)}
      placeholder={ctx.is_owner ? "Whole company" : undefined}
      options={ctx.menu_branches.map((b) => ({ value: b.id, label: b.name }))}
      error={error}
      hint={ctx.is_owner ? `Whole company: every branch can use this ${noun}, only you change it. A branch: only that branch has it and its manager can change it.` : `Your branch only. Company ${noun}s are set up by the owner.`}
    />
  );
}

/** Default "belongs to" for a new row: company for the owner, the first branch for a manager. */
export function defaultOwner(ctx: { is_owner: boolean; menu_branches: { id: number }[] }): number | null {
  return ctx.is_owner ? null : (ctx.menu_branches[0]?.id ?? null);
}

/** Filter "Belongs to": all, company, one branch. */
export function OwnerFilter({ value, onChange }: { value: string; onChange: (v: string) => void }) {
  const { ctx } = useOffice();
  if (ctx.branch_count <= 1) return null;
  return <FilterSelect label="Belongs to" value={value} onChange={onChange} options={[{ value: "", label: "Company and branches" }, { value: "company", label: "Company" }, ...ctx.menu_branches.map((b) => ({ value: b.id, label: b.name }))]} />;
}

export function mainLang(languages: Lang[]): Lang {
  return languages[0] ?? "km";
}
