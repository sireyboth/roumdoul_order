"use client";

/* eslint-disable @next/next/no-img-element */

import { Check, Minus, Plus, Sparkles, StickyNote, UtensilsCrossed } from "lucide-react";
import { useMemo, useState } from "react";
import type { CartLine, Lang, MenuItem, Names, OptionGroup } from "@/lib/types";
import { formatMoney } from "@/lib/money";
import { otherName, pick, t } from "@/lib/i18n";
import Sheet from "./sheet";
import { inputClass } from "./ui";
import { cutText } from "@/lib/text";

export function defaultsFor(groups: OptionGroup[]): Record<number, number[]> {
  const selected: Record<number, number[]> = {};
  for (const group of groups) {
    const defaults = group.options.filter((o) => o.is_default).map((o) => o.id);
    // A required single choice with no default: pre-pick the first so the customer can add in one tap.
    selected[group.id] =
      defaults.length > 0 ? defaults.slice(0, group.max) : group.min > 0 && group.max === 1 && group.options[0] ? [group.options[0].id] : [];
  }
  return selected;
}

/** What the guest picked in a set: per step the choice id, and per choice its options. */
export type SetPicks = { picks: Record<number, number>; parts: Record<number, Record<number, number[]>> };

export function isSet(item: MenuItem): boolean {
  return item.type === "combo";
}

function soldOut(until: string | null): boolean {
  return !!until && new Date(until).getTime() > Date.now();
}

/** First choice still available in each step, with its default options. */
export function setDefaults(item: MenuItem): SetPicks {
  const picks: Record<number, number> = {};
  const parts: Record<number, Record<number, number[]>> = {};
  for (const step of item.steps ?? []) {
    const first = step.choices.find((c) => !soldOut(c.sold_out_until)) ?? step.choices[0];
    if (first) picks[step.id] = first.id;
    for (const choice of step.choices) parts[choice.id] = defaultsFor(choice.option_groups);
  }
  return { picks, parts };
}

/** The chosen choice of each step, in step order. */
function chosenParts(item: MenuItem, set: SetPicks) {
  return (item.steps ?? []).flatMap((step) => {
    const choice = step.choices.find((c) => c.id === set.picks[step.id]);
    if (!choice) return [];
    const selected = set.parts[choice.id] ?? {};
    const options = choice.option_groups.flatMap((g) => g.options.filter((o) => (selected[g.id] ?? []).includes(o.id)));
    return [{ step, choice, selected, options }];
  });
}

/** "Iced latte (Large, Less ice)" in every language, for the cart. */
function partNames(name: Names, options: Names[]): Names {
  const one = (lang: Lang) => {
    const opts = options.map((o) => pick(o, lang)).join(", ");
    return `${pick(name, lang)}${opts ? ` (${opts})` : ""}`;
  };
  return { km: one("km"), en: one("en"), zh: one("zh") };
}

/** The cart line for an item with the given choices (also used for one-tap adds). */
export function lineFor(item: MenuItem, selected: Record<number, number[]>, quantity: number, note: string, set?: SetPicks): CartLine {
  if (isSet(item) && set) {
    const parts = chosenParts(item, set);
    const extra = parts.reduce((n, p) => n + p.choice.extra_price + p.options.reduce((m, o) => m + o.price_delta, 0), 0);
    const payload = parts.map((p) => ({ choice_id: p.choice.id, option_ids: p.options.map((o) => o.id).sort((a, b) => a - b) }));
    return {
      key: `${item.id}:${payload.map((p) => `${p.choice_id}[${p.option_ids.join(",")}]`).join("+")}:${note.trim()}`,
      itemId: item.id,
      name: item.name,
      unitPrice: item.price + extra,
      optionIds: [],
      optionNames: parts.map((p) => partNames(p.choice.name, p.options.map((o) => o.name))),
      parts: payload,
      quantity,
      note: note.trim(),
    };
  }
  const chosen = item.option_groups.flatMap((g) => g.options.filter((o) => (selected[g.id] ?? []).includes(o.id)));
  const optionIds = chosen.map((o) => o.id).sort((a, b) => a - b);
  return {
    key: `${item.id}:${optionIds.join(",")}:${note.trim()}`,
    itemId: item.id,
    name: item.name,
    unitPrice: item.price + chosen.reduce((n, o) => n + o.price_delta, 0),
    optionIds,
    optionNames: chosen.map((o) => o.name),
    quantity,
    note: note.trim(),
  };
}

/** How much a set saves against buying the picked items alone (0 when it doesn't). */
export function setSaving(item: MenuItem, set: SetPicks): number {
  const parts = chosenParts(item, set);
  const alone = parts.reduce((n, p) => n + p.choice.price, 0);
  const inSet = item.price + parts.reduce((n, p) => n + p.choice.extra_price, 0);
  return Math.max(0, alone - inSet);
}

/** True when the given choices meet every group's minimum (enough to add without the form). */
export function choicesValid(item: MenuItem, selected: Record<number, number[]>, set?: SetPicks): boolean {
  if (isSet(item)) {
    if (!set) return false;
    const parts = chosenParts(item, set);
    return (
      parts.length === (item.steps ?? []).length &&
      parts.every((p) => !soldOut(p.choice.sold_out_until) && p.choice.option_groups.every((g) => (p.selected[g.id] ?? []).length >= g.min))
    );
  }
  return item.option_groups.every((g) => (selected[g.id] ?? []).length >= g.min);
}

/** Items without choices can go straight into the cart; the rest (and every set) open the item sheet. */
export function canQuickAdd(item: MenuItem): boolean {
  return !isSet(item) && item.option_groups.length === 0;
}

/** One option toggle: radio for single choice (optional ones clear on a second tap), ticks up to max. */
function toggled(current: Record<number, number[]>, group: OptionGroup, optionId: number): Record<number, number[]> {
  const picked = current[group.id] ?? [];
  if (group.max === 1) {
    return { ...current, [group.id]: picked[0] === optionId && group.min === 0 ? [] : [optionId] };
  }
  if (picked.includes(optionId)) {
    return { ...current, [group.id]: picked.filter((id) => id !== optionId) };
  }
  if (picked.length >= group.max) return current;
  return { ...current, [group.id]: [...picked, optionId] };
}

/** Choices, quantity and note for one item or set (shared by the item sheet and the staff options panel). */
export function useItemChoices(item: MenuItem) {
  const [selected, setSelected] = useState<Record<number, number[]>>(() => defaultsFor(item.option_groups));
  const [set, setSet] = useState<SetPicks>(() => setDefaults(item));
  const [quantity, setQuantity] = useState(1);
  const [note, setNote] = useState("");

  function toggle(group: OptionGroup, optionId: number) {
    setSelected((current) => toggled(current, group, optionId));
  }

  function pickChoice(stepId: number, choiceId: number) {
    setSet((current) => ({ ...current, picks: { ...current.picks, [stepId]: choiceId } }));
  }

  function togglePart(choiceId: number, group: OptionGroup, optionId: number) {
    setSet((current) => ({ ...current, parts: { ...current.parts, [choiceId]: toggled(current.parts[choiceId] ?? {}, group, optionId) } }));
  }

  const line = useMemo(() => lineFor(item, selected, quantity, note, set), [item, selected, quantity, note, set]);
  const valid = choicesValid(item, selected, set);
  return { selected, toggle, set, pickChoice, togglePart, quantity, setQuantity, note, setNote, line, valid };
}

export type ItemChoices = ReturnType<typeof useItemChoices>;

/** The choices of an item: its option groups, or for a set its steps. */
export function ChoiceFields({
  item,
  lang,
  currency,
  choices,
  compact = false,
}: {
  item: MenuItem;
  lang: Lang;
  currency: "USD" | "KHR";
  choices: ItemChoices;
  compact?: boolean;
}) {
  if (!isSet(item)) {
    return <OptionGroupFields item={item} lang={lang} currency={currency} selected={choices.selected} onToggle={choices.toggle} compact={compact} />;
  }

  const saving = setSaving(item, choices.set);
  return (
    <>
      {saving > 0 && (
        <p className="anim-fade-up flex w-fit items-center gap-1.5 rounded-full bg-[var(--brand-soft)] px-3 py-1 text-sm font-bold text-[var(--brand)]">
          <Sparkles className="size-4" aria-hidden /> {t("setSaves", lang)} {formatMoney(saving, currency)}
        </p>
      )}
      {(item.steps ?? []).map((step, si) => {
        const pickedId = choices.set.picks[step.id];
        const picked = step.choices.find((c) => c.id === pickedId);
        return (
          <fieldset key={step.id} className="anim-fade-up flex flex-col gap-2" style={{ "--i": si + 1 } as React.CSSProperties}>
            <legend className="mb-2 flex w-full items-center justify-between gap-2">
              <span className="font-bold">
                <span className="mr-2 inline-grid size-6 place-items-center rounded-full bg-[var(--brand)] text-xs text-white dark:text-[#06140f]">{si + 1}</span>
                {pick(step.name, lang)}
              </span>
              <span className="rounded-full bg-[var(--accent-soft)] px-2.5 py-0.5 text-xs font-semibold text-[var(--warn)]">{t("pickOne", lang)}</span>
            </legend>
            <div className={`grid gap-2 ${compact ? "grid-cols-2" : "sm:grid-cols-2"}`}>
              {step.choices.map((choice) => {
                const on = choice.id === pickedId;
                const out = soldOut(choice.sold_out_until);
                return (
                  <button
                    key={choice.id}
                    type="button"
                    disabled={out}
                    onClick={() => choices.pickChoice(step.id, choice.id)}
                    aria-pressed={on}
                    className={`flex items-center gap-2.5 rounded-2xl border-2 p-2 text-left transition duration-150 active:scale-[0.98] disabled:opacity-45 ${
                      on ? "border-[var(--brand)] bg-[var(--brand-soft)]" : "border-[var(--line)] hover:border-[var(--muted)]"
                    }`}
                  >
                    {choice.image_url ? (
                      <img src={choice.image_url} alt="" className={`${compact ? "size-9" : "size-11"} shrink-0 rounded-xl object-cover`} />
                    ) : (
                      <span className={`${compact ? "size-9" : "size-11"} grid shrink-0 place-items-center rounded-xl bg-[var(--chip)]`}>
                        <UtensilsCrossed className="size-4 text-[var(--muted)]" aria-hidden />
                      </span>
                    )}
                    <span className={`min-w-0 flex-1 font-medium leading-tight ${compact ? "text-sm" : ""}`}>
                      {pick(choice.name, lang)}
                      {(out || choice.extra_price > 0) && (
                        <span className="block text-xs font-semibold text-[var(--muted)] tabular-nums">
                          {out ? t("soldOut", lang) : `+${formatMoney(choice.extra_price, currency)}`}
                        </span>
                      )}
                    </span>
                    {on && <Check className="anim-scale-in size-4 shrink-0 text-[var(--brand)]" strokeWidth={3} />}
                  </button>
                );
              })}
            </div>
            {picked && picked.option_groups.length > 0 && (
              <div className="mt-1 flex flex-col gap-4 rounded-2xl bg-[var(--chip)] p-3">
                <OptionGroupFields
                  key={picked.id}
                  item={{ ...item, option_groups: picked.option_groups }}
                  lang={lang}
                  currency={currency}
                  selected={choices.set.parts[picked.id] ?? {}}
                  onToggle={(group, optionId) => choices.togglePart(picked.id, group, optionId)}
                  compact={compact}
                />
              </div>
            )}
          </fieldset>
        );
      })}
    </>
  );
}

/** The option groups of an item as tappable cards (radio for single choice, ticks for many). */
export function OptionGroupFields({
  item,
  lang,
  currency,
  selected,
  onToggle,
  compact = false,
}: {
  item: MenuItem;
  lang: Lang;
  currency: "USD" | "KHR";
  selected: Record<number, number[]>;
  onToggle: (group: OptionGroup, optionId: number) => void;
  /** Narrow panel: smaller cards, two per row. */
  compact?: boolean;
}) {
  return (
    <>
      {item.option_groups.map((group, gi) => {
        const multi = group.max > 1;
        return (
          <fieldset key={group.id} className="anim-fade-up flex flex-col gap-2" style={{ "--i": gi + 1 } as React.CSSProperties}>
            <legend className="mb-2 flex w-full items-center justify-between gap-2">
              <span className="font-bold">{pick(group.name, lang)}</span>
              <span
                className={`rounded-full px-2.5 py-0.5 text-xs font-semibold ${
                  group.min > 0 ? "bg-[var(--accent-soft)] text-[var(--warn)]" : "bg-[var(--chip)] text-[var(--muted)]"
                }`}
              >
                {group.min > 0 ? t("required", lang) : t("optional", lang)}
                {multi ? ` · ${t("pickUpTo", lang)} ${group.max}` : ""}
              </span>
            </legend>
            <div className={`grid gap-2 ${compact ? "grid-cols-2" : "sm:grid-cols-2"}`}>
              {group.options.map((option) => {
                const on = (selected[group.id] ?? []).includes(option.id);
                return (
                  <button
                    key={option.id}
                    type="button"
                    onClick={() => onToggle(group, option.id)}
                    aria-pressed={on}
                    className={`flex items-center text-left transition duration-150 active:scale-[0.98] ${
                      compact ? "gap-2 rounded-xl border-2 px-2.5 py-2.5 text-sm" : "gap-3 rounded-2xl border-2 px-3.5 py-3"
                    } ${on ? "border-[var(--brand)] bg-[var(--brand-soft)]" : "border-[var(--line)] hover:border-[var(--muted)]"}`}
                  >
                    <span
                      className={`grid size-5 shrink-0 place-items-center border-2 transition ${multi ? "rounded-md" : "rounded-full"} ${
                        on ? "border-[var(--brand)] bg-[var(--brand)] text-white dark:text-[#06140f]" : "border-[var(--line)]"
                      }`}
                    >
                      {on && <Check className="anim-scale-in size-3.5" strokeWidth={3.5} />}
                    </span>
                    <span className={`min-w-0 flex-1 font-medium ${compact ? "leading-tight" : ""}`}>
                      {pick(option.name, lang)}
                      {compact && option.price_delta !== 0 && (
                        <span className="block text-xs font-semibold text-[var(--muted)] tabular-nums">+{formatMoney(option.price_delta, currency)}</span>
                      )}
                    </span>
                    {!compact && option.price_delta !== 0 && (
                      <span className="text-sm font-semibold text-[var(--muted)] tabular-nums">+{formatMoney(option.price_delta, currency)}</span>
                    )}
                  </button>
                );
              })}
            </div>
          </fieldset>
        );
      })}
    </>
  );
}

/** Most of one line the server takes (OrderPlacer::MAX_QUANTITY). */
export const MAX_QUANTITY = 50;

/** − 3 + stepper for how many of an item (1 to MAX_QUANTITY). */
export function QuantityStepper({ value, onChange }: { value: number; onChange: (q: number) => void }) {
  return (
    <div className="flex items-center gap-1 rounded-2xl bg-[var(--chip)] p-1">
      <button
        type="button"
        className="grid size-10 place-items-center rounded-xl transition hover:bg-[var(--surface)] disabled:opacity-40"
        onClick={() => onChange(Math.max(1, value - 1))}
        disabled={value <= 1}
        aria-label="Less"
      >
        <Minus className="size-4" strokeWidth={2.6} />
      </button>
      <span key={value} className="anim-pop w-7 text-center text-lg font-bold tabular-nums">{value}</span>
      <button type="button" className="grid size-10 place-items-center rounded-xl transition hover:bg-[var(--surface)]" onClick={() => onChange(Math.min(MAX_QUANTITY, value + 1))} disabled={value >= MAX_QUANTITY} aria-label="More">
        <Plus className="size-4" strokeWidth={2.6} />
      </button>
    </div>
  );
}

export default function ItemSheet({
  item,
  lang,
  currency,
  onClose,
  onAdd,
}: {
  item: MenuItem;
  lang: Lang;
  currency: "USD" | "KHR";
  onClose: () => void;
  onAdd: (line: CartLine) => void;
}) {
  const choices = useItemChoices(item);
  const { quantity, setQuantity, note, setNote, line, valid } = choices;
  const other = otherName(item.name, lang);
  const description = pick(item.description, lang);

  return (
    <Sheet onClose={onClose} label={pick(item.name, lang)} size="lg" bare>
      <div className="flex flex-col sm:grid sm:grid-cols-[minmax(0,5fr)_minmax(0,6fr)]">
        <div className="relative sm:sticky sm:top-0 sm:self-start">
          {item.image_url ? (
            <img src={item.image_url} alt="" className="aspect-[4/3] w-full object-cover sm:aspect-square sm:rounded-l-3xl" />
          ) : (
            <div className="grid aspect-[16/9] w-full place-items-center bg-gradient-to-br from-[var(--brand-soft)] to-[var(--accent-soft)] sm:aspect-square sm:rounded-l-3xl">
              <UtensilsCrossed className="size-14 text-[var(--brand)] opacity-60" strokeWidth={1.5} />
            </div>
          )}
        </div>

        <div className="flex min-w-0 flex-col">
          <div className="flex flex-col gap-5 px-5 pt-5 pb-4 sm:px-7 sm:pt-7">
            <div className="anim-fade-up pr-8">
              <h2 className="text-2xl leading-snug font-bold">{pick(item.name, lang)}</h2>
              {other && <p className="text-[var(--muted)]">{other}</p>}
              <p className="mt-2 text-xl font-bold text-[var(--brand)] tabular-nums">{formatMoney(item.price, currency)}</p>
              {description && <p className="mt-2 text-[15px] text-[var(--muted)]">{description}</p>}
            </div>

            <ChoiceFields item={item} lang={lang} currency={currency} choices={choices} />

            <label className="flex flex-col gap-1.5">
              <span className="flex items-center gap-1.5 text-sm font-semibold">
                <StickyNote className="size-4 text-[var(--muted)]" /> {t("note", lang)}
              </span>
              <input id="item-note" value={note} onChange={(e) => setNote(cutText(e.target.value, 120))} className={inputClass} />
            </label>
          </div>

          <div className="sticky bottom-0 mt-auto flex items-center gap-3 border-t border-[var(--line)] bg-[var(--surface)]/95 px-5 py-3.5 pb-[calc(env(safe-area-inset-bottom,0px)+14px)] backdrop-blur sm:rounded-br-3xl sm:px-7">
            <QuantityStepper value={quantity} onChange={setQuantity} />
            <button
              type="button"
              disabled={!valid}
              onClick={() => onAdd(line)}
              className="flex h-12 flex-1 items-center justify-between gap-3 rounded-2xl bg-[var(--brand)] px-5 font-semibold text-white shadow-card transition hover:bg-[var(--brand-strong)] active:scale-[0.98] disabled:opacity-40 dark:text-[#06140f]"
            >
              <span>{t("addToOrder", lang)}</span>
              <span className="tabular-nums">{formatMoney(line.unitPrice * quantity, currency)}</span>
            </button>
          </div>
        </div>
      </div>
    </Sheet>
  );
}
