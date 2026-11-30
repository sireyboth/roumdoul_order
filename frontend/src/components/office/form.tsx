"use client";

/* eslint-disable @next/next/no-img-element -- pictures come from the restaurant's own storage */

/*
 * Back-office form kit: one `useForm` hook (values, per-field errors from the server, busy)
 * and the fields every screen uses, so a new form is a list of fields, not new markup.
 */

import { Check, ImagePlus, Trash2, X } from "lucide-react";
import { useCallback, useEffect, useId, useMemo, useState } from "react";
import { Alert, Button, inputClass } from "@/components/ui";
import Sheet from "@/components/sheet";
import { OfficeError, LANG_LABELS, fromInput, toInput, type Currency, type Lang, type Names } from "@/lib/office";
import { errorText } from "./context";

/* ------------------------------------------------------------------ useForm */

export type Errors = Record<string, string>;

export function useForm<T extends Record<string, unknown>>(initial: T) {
  const [values, setValues] = useState<T>(initial);
  const [errors, setErrors] = useState<Errors>({});
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const set = useCallback(<K extends keyof T>(key: K, value: T[K]) => {
    setValues((v) => ({ ...v, [key]: value }));
    setErrors((e) => {
      if (!Object.keys(e).some((k) => k === key || k.startsWith(`${String(key)}.`))) return e;
      const next = { ...e };
      for (const k of Object.keys(next)) if (k === key || k.startsWith(`${String(key)}.`)) delete next[k];
      return next;
    });
  }, []);

  /** Runs a save; a 422 fills the field errors, anything else the alert at the top. Returns true when it worked. */
  const submit = useCallback(
    async (work: () => Promise<unknown>): Promise<boolean> => {
      if (busy) return false;
      setBusy(true);
      setError(null);
      setErrors({});
      try {
        await work();
        return true;
      } catch (e) {
        if (e instanceof OfficeError && Object.keys(e.fields).length) {
          setErrors(e.fields);
          setError(Object.keys(e.fields).length > 1 ? "Please check the fields marked in red." : e.message);
        } else {
          setError(errorText(e));
        }
        return false;
      } finally {
        setBusy(false);
      }
    },
    [busy],
  );

  return { values, setValues, set, errors, setErrors, error, setError, busy, submit };
}

/** First error for a field or any of its children ("name" also finds "name.en"). */
export function errorFor(errors: Errors, key: string): string | undefined {
  return errors[key] ?? Object.entries(errors).find(([k]) => k.startsWith(`${key}.`))?.[1];
}

/* ------------------------------------------------------------------ field shell */

export function FieldShell({ label, hint, error, children, className = "", htmlFor }: { label?: React.ReactNode; hint?: React.ReactNode; error?: string; children: React.ReactNode; className?: string; htmlFor?: string }) {
  return (
    <div className={`flex min-w-0 flex-col gap-1.5 ${className}`}>
      {label && (
        <label htmlFor={htmlFor} className="text-sm font-semibold">
          {label}
        </label>
      )}
      {children}
      {error ? (
        <span role="alert" className="anim-fade-in text-xs font-semibold text-[var(--danger)]">
          {error}
        </span>
      ) : (
        hint && <span className="text-xs leading-relaxed text-[var(--muted)]">{hint}</span>
      )}
    </div>
  );
}

const errorRing = "border-[var(--danger)] focus:border-[var(--danger)] focus:ring-[color-mix(in_srgb,var(--danger)_25%,transparent)]";

type InputProps = Omit<React.InputHTMLAttributes<HTMLInputElement>, "onChange" | "value"> & {
  label?: React.ReactNode;
  hint?: React.ReactNode;
  error?: string;
  value: string | number | null | undefined;
  onChange: (value: string) => void;
  prefix?: string;
  suffix?: string;
  wrapClass?: string;
};

export function TextField({ label, hint, error, value, onChange, prefix, suffix, wrapClass = "", className = "", ...props }: InputProps) {
  const id = useId();
  return (
    <FieldShell label={label} hint={hint} error={error} className={wrapClass} htmlFor={id}>
      <div className="relative">
        {prefix && <span className="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-sm font-semibold text-[var(--muted)]">{prefix}</span>}
        <input
          id={id}
          {...props}
          value={value ?? ""}
          onChange={(e) => onChange(e.target.value)}
          aria-invalid={error ? true : undefined}
          className={`${inputClass} ${prefix ? "pl-8" : ""} ${suffix ? "pr-16" : ""} ${error ? errorRing : ""} ${className}`}
        />
        {suffix && <span className="pointer-events-none absolute top-1/2 right-3.5 -translate-y-1/2 text-sm text-[var(--muted)]">{suffix}</span>}
      </div>
    </FieldShell>
  );
}

export function TextArea({ label, hint, error, value, onChange, rows = 3, placeholder, maxLength, wrapClass = "" }: { label?: React.ReactNode; hint?: React.ReactNode; error?: string; value: string | null | undefined; onChange: (v: string) => void; rows?: number; placeholder?: string; maxLength?: number; wrapClass?: string }) {
  const id = useId();
  return (
    <FieldShell label={label} hint={hint} error={error} className={wrapClass} htmlFor={id}>
      <textarea
        id={id}
        rows={rows}
        value={value ?? ""}
        placeholder={placeholder}
        maxLength={maxLength}
        onChange={(e) => onChange(e.target.value)}
        aria-invalid={error ? true : undefined}
        className={`${inputClass} h-auto py-2.5 leading-relaxed ${error ? errorRing : ""}`}
      />
    </FieldShell>
  );
}

/** A price box in dollars or riel; the value is kept as text while typing and read with `fromInput`. */
export function MoneyField({ currency, ...props }: Omit<InputProps, "prefix" | "inputMode"> & { currency: Currency }) {
  return <TextField {...props} prefix={currency === "KHR" ? "៛" : "$"} inputMode="decimal" placeholder={props.placeholder ?? (currency === "KHR" ? "0" : "0.00")} />;
}

export { fromInput, toInput };

export type Option = { value: string | number; label: string; disabled?: boolean };

export function SelectField({ label, hint, error, value, onChange, options, placeholder, wrapClass = "", disabled }: { label?: React.ReactNode; hint?: React.ReactNode; error?: string; value: string | number | null | undefined; onChange: (v: string) => void; options: Option[]; placeholder?: string; wrapClass?: string; disabled?: boolean }) {
  const id = useId();
  return (
    <FieldShell label={label} hint={hint} error={error} className={wrapClass} htmlFor={id}>
      <select
        id={id}
        value={value ?? ""}
        disabled={disabled}
        onChange={(e) => onChange(e.target.value)}
        aria-invalid={error ? true : undefined}
        className={`${inputClass} appearance-none bg-[length:16px] bg-[right_12px_center] bg-no-repeat pr-10 disabled:opacity-60 ${error ? errorRing : ""}`}
        style={{ backgroundImage: "url(\"data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%2366716b' stroke-width='2'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E\")" }}
      >
        {placeholder !== undefined && <option value="">{placeholder}</option>}
        {options.map((o) => (
          <option key={o.value} value={o.value} disabled={o.disabled}>
            {o.label}
          </option>
        ))}
      </select>
    </FieldShell>
  );
}

/** On/off switch with a label and a line of help. */
export function Switch({ label, hint, checked, onChange, disabled, compact = false }: { label?: React.ReactNode; hint?: React.ReactNode; checked: boolean; onChange: (v: boolean) => void; disabled?: boolean; compact?: boolean }) {
  const button = (
    <button
      type="button"
      role="switch"
      aria-checked={checked}
      aria-label={typeof label === "string" ? label : undefined}
      disabled={disabled}
      onClick={() => onChange(!checked)}
      className={`relative inline-flex h-7 w-12 shrink-0 items-center rounded-full transition disabled:opacity-45 ${checked ? "bg-[var(--brand)]" : "bg-[var(--line)]"}`}
    >
      <span className={`inline-block size-5 rounded-full bg-white shadow-soft transition-transform ${checked ? "translate-x-6" : "translate-x-1"}`} />
    </button>
  );
  if (compact || !label) return button;
  return (
    <div className="flex items-start justify-between gap-4 rounded-2xl border border-[var(--line)] bg-[var(--surface-2)] px-4 py-3">
      <div className="min-w-0">
        <p className="text-sm font-semibold">{label}</p>
        {hint && <p className="mt-0.5 text-xs leading-relaxed text-[var(--muted)]">{hint}</p>}
      </div>
      {button}
    </div>
  );
}

export function Checkbox({ label, checked, onChange, disabled }: { label: React.ReactNode; checked: boolean; onChange: (v: boolean) => void; disabled?: boolean }) {
  return (
    <label className={`flex cursor-pointer items-start gap-2.5 text-sm ${disabled ? "opacity-50" : ""}`}>
      <span className={`mt-0.5 grid size-5 shrink-0 place-items-center rounded-md border-2 transition ${checked ? "border-[var(--brand)] bg-[var(--brand)] text-white" : "border-[var(--line)] bg-[var(--surface)]"}`}>
        {checked && <Check className="size-3.5" strokeWidth={3} aria-hidden />}
      </span>
      <input type="checkbox" className="sr-only" checked={checked} disabled={disabled} onChange={(e) => onChange(e.target.checked)} />
      <span className="min-w-0">{label}</span>
    </label>
  );
}

/** Tick boxes for several choices (branches, languages), with "All / None". */
export function CheckList({ label, hint, error, options, value, onChange, columns = 2, toggleAll = true }: { label?: React.ReactNode; hint?: React.ReactNode; error?: string; options: Option[]; value: (string | number)[]; onChange: (v: (string | number)[]) => void; columns?: number; toggleAll?: boolean }) {
  const all = options.filter((o) => !o.disabled).map((o) => o.value);
  const has = (v: string | number) => value.some((x) => String(x) === String(v));
  return (
    <FieldShell label={label} hint={hint} error={error}>
      {toggleAll && options.length > 2 && (
        <div className="flex gap-3 text-xs font-semibold">
          <button type="button" className="text-[var(--brand)] hover:underline" onClick={() => onChange(all)}>
            Select all
          </button>
          <button type="button" className="text-[var(--muted)] hover:underline" onClick={() => onChange([])}>
            Clear
          </button>
        </div>
      )}
      <div className="grid gap-2.5" style={{ gridTemplateColumns: `repeat(auto-fill, minmax(${columns >= 3 ? 140 : 180}px, 1fr))` }}>
        {options.map((o) => (
          <Checkbox key={o.value} label={o.label} disabled={o.disabled} checked={has(o.value)} onChange={(on) => onChange(on ? [...value, o.value] : value.filter((x) => String(x) !== String(o.value)))} />
        ))}
      </div>
    </FieldShell>
  );
}

/** Segmented choice ("One item / A set menu", "Monthly / Yearly"). */
export function Segmented<V extends string>({ label, hint, value, onChange, options }: { label?: React.ReactNode; hint?: React.ReactNode; value: V; onChange: (v: V) => void; options: { value: V; label: string; icon?: React.ComponentType<{ className?: string }>; disabled?: boolean }[] }) {
  return (
    <FieldShell label={label} hint={hint}>
      <div className="flex flex-wrap gap-1 rounded-2xl bg-[var(--chip)] p-1">
        {options.map(({ value: v, label: text, icon: Icon, disabled }) => (
          <button
            key={v}
            type="button"
            disabled={disabled}
            aria-pressed={value === v}
            onClick={() => onChange(v)}
            className={`flex flex-1 items-center justify-center gap-2 rounded-xl px-3 py-2 text-sm font-semibold transition disabled:opacity-40 ${value === v ? "bg-[var(--surface)] text-[var(--fg)] shadow-soft" : "text-[var(--muted)] hover:text-[var(--fg)]"}`}
          >
            {Icon && <Icon className="size-4" />}
            {text}
          </button>
        ))}
      </div>
    </FieldShell>
  );
}

/* ------------------------------------------------------------------ names per language */

/**
 * One box per menu language of the restaurant (the first is required). `field` is the
 * error key prefix ("name", "options.2.name").
 */
export function NamesFields({ languages, value, onChange, errors, field = "name", label = "Name", placeholders = {}, multiline = false, maxLength = 120 }: { languages: Lang[]; value: Names; onChange: (v: Names) => void; errors?: Errors; field?: string; label?: string; placeholders?: Partial<Record<Lang, string>>; multiline?: boolean; maxLength?: number }) {
  return (
    <div className={`grid gap-3 ${languages.length > 1 ? "sm:grid-cols-2" : ""} ${languages.length > 2 ? "lg:grid-cols-3" : ""}`}>
      {languages.map((lang, i) => {
        const text = `${label} (${LANG_LABELS[lang]})`;
        const hint = i === 0 ? undefined : `Empty: guests see the ${LANG_LABELS[languages[0]]} name.`;
        const err = errors?.[`${field}.${lang}`];
        return multiline ? (
          <TextArea key={lang} label={text} rows={2} value={value[lang] ?? ""} onChange={(v) => onChange({ ...value, [lang]: v })} placeholder={placeholders[lang]} maxLength={maxLength} error={err} />
        ) : (
          <TextField key={lang} label={<>{text}{i === 0 && <span className="text-[var(--danger)]"> *</span>}</>} hint={hint} value={value[lang] ?? ""} onChange={(v) => onChange({ ...value, [lang]: v })} placeholder={placeholders[lang]} maxLength={maxLength} error={err} />
        );
      })}
    </div>
  );
}

/* ------------------------------------------------------------------ picture */

/**
 * Picture picker with a preview. `value` = the current picture's URL; `file` = a new one
 * picked (undefined = unchanged, null = removed).
 */
export function ImageField({ label, hint, error, url, file, onChange, aspect = "aspect-square", maxMb = 2 }: { label: string; hint?: string; error?: string; url: string | null | undefined; file: File | null | undefined; onChange: (f: File | null | undefined) => void; aspect?: string; maxMb?: number }) {
  const id = useId();
  const [tooBig, setTooBig] = useState<string | null>(null);
  const preview = useMemo(() => (file ? URL.createObjectURL(file) : null), [file]);
  useEffect(() => () => {
    if (preview) URL.revokeObjectURL(preview);
  }, [preview]);
  const shown = file === null ? null : (preview ?? url ?? null);

  return (
    <FieldShell label={label} hint={hint} error={tooBig ?? error}>
      <div className={`group relative w-full overflow-hidden rounded-2xl border-2 border-dashed border-[var(--line)] bg-[var(--surface-2)] ${aspect}`}>
        {shown ? (
          <img src={shown} alt="" className="absolute inset-0 size-full object-cover" />
        ) : (
          <label htmlFor={id} className="absolute inset-0 grid cursor-pointer place-items-center text-center text-sm text-[var(--muted)] hover:text-[var(--fg)]">
            <span className="flex flex-col items-center gap-2">
              <ImagePlus className="size-7" aria-hidden />
              <span className="font-semibold">Add a picture</span>
              <span className="text-xs">Up to {maxMb} MB</span>
            </span>
          </label>
        )}
        {shown && (
          <div className="absolute inset-x-2 bottom-2 flex justify-end gap-2">
            <label htmlFor={id} className="cursor-pointer rounded-full bg-black/60 px-3 py-1.5 text-xs font-semibold text-white backdrop-blur hover:bg-black/75">
              Change
            </label>
            <button type="button" onClick={() => onChange(null)} className="grid size-8 place-items-center rounded-full bg-black/60 text-white backdrop-blur hover:bg-[var(--danger)]" aria-label="Remove picture">
              <Trash2 className="size-4" aria-hidden />
            </button>
          </div>
        )}
        <input
          id={id}
          type="file"
          accept="image/*"
          className="sr-only"
          onChange={(e) => {
            const f = e.target.files?.[0];
            e.target.value = "";
            if (!f) return;
            if (f.size > maxMb * 1024 * 1024) {
              setTooBig(`This picture is bigger than ${maxMb} MB. Please pick a smaller one.`);
              return;
            }
            setTooBig(null);
            onChange(f);
          }}
        />
      </div>
    </FieldShell>
  );
}

/* ------------------------------------------------------------------ form sheet */

/**
 * Create / edit / view in a sheet (bottom sheet on phones, panel on desktop): title,
 * scrolling fields, an error alert, and Cancel / Save that stay at the bottom.
 * `onSubmit` returns true when saved (the sheet closes).
 */
export function FormSheet({ title, description, onClose, onSubmit, busy, error, children, submitLabel = "Save", size = "lg", readOnly = false, extraActions, danger = false }: { title: string; description?: React.ReactNode; onClose: () => void; onSubmit?: () => Promise<boolean> | void; busy?: boolean; error?: string | null; children: React.ReactNode; submitLabel?: string; size?: "md" | "lg" | "xl"; readOnly?: boolean; extraActions?: React.ReactNode; danger?: boolean }) {
  return (
    <Sheet label={title} onClose={onClose} size={size} busy={busy} busyLabel="Saving...">
      <form
        className="flex flex-col gap-5"
        onSubmit={async (e) => {
          e.preventDefault();
          if (readOnly || !onSubmit) return;
          const ok = await onSubmit();
          if (ok) onClose();
        }}
      >
        <header className="pr-10">
          <h2 className="text-xl font-bold tracking-tight">{title}</h2>
          {description && <p className="mt-1 text-sm text-[var(--muted)]">{description}</p>}
        </header>
        {error && <Alert>{error}</Alert>}
        {children}
        <footer className="sticky -bottom-5 z-10 -mx-5 mt-1 flex flex-wrap items-center justify-end gap-2 border-t border-[var(--line)] bg-[var(--surface)]/95 px-5 py-3 backdrop-blur sm:-bottom-7 sm:-mx-7 sm:px-7">
          {extraActions && <div className="mr-auto flex gap-2">{extraActions}</div>}
          <Button tone="neutral" onClick={onClose} icon={X}>
            {readOnly ? "Close" : "Cancel"}
          </Button>
          {!readOnly && onSubmit && (
            <Button type="submit" tone={danger ? "danger" : "brand"} loading={busy} icon={Check}>
              {submitLabel}
            </Button>
          )}
        </footer>
      </form>
    </Sheet>
  );
}

/** A titled group of fields inside a form. */
export function FormSection({ title, description, children, className = "" }: { title?: string; description?: React.ReactNode; children: React.ReactNode; className?: string }) {
  return (
    <section className={`flex flex-col gap-4 ${className}`}>
      {(title || description) && (
        <div>
          {title && <h3 className="text-sm font-bold tracking-wide text-[var(--muted)] uppercase">{title}</h3>}
          {description && <p className="mt-1 text-sm text-[var(--muted)]">{description}</p>}
        </div>
      )}
      {children}
    </section>
  );
}
