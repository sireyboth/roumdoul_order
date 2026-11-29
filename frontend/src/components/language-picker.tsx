"use client";

import { Check, Languages } from "lucide-react";
import { useEffect, useRef, useState } from "react";
import { LANGUAGES, t } from "@/lib/i18n";
import type { Lang } from "@/lib/types";

const pill =
  "flex h-10 items-center gap-2 rounded-full bg-white/15 px-4 text-sm font-semibold text-white ring-1 ring-white/25 backdrop-blur-md transition hover:bg-white/25";

/**
 * The guest's language. Two languages: one tap switches (shows the other one's name).
 * Three or more: a small list. Nothing at all when the restaurant writes in one language.
 */
export default function LanguagePicker({ languages, lang, onChange }: { languages: Lang[]; lang: Lang; onChange: (lang: Lang) => void }) {
  const [open, setOpen] = useState(false);
  const box = useRef<HTMLDivElement>(null);

  useEffect(() => {
    if (!open) return;
    const close = (e: PointerEvent | KeyboardEvent) => {
      if (e instanceof KeyboardEvent ? e.key === "Escape" : !box.current?.contains(e.target as Node)) setOpen(false);
    };
    document.addEventListener("pointerdown", close);
    document.addEventListener("keydown", close);
    return () => {
      document.removeEventListener("pointerdown", close);
      document.removeEventListener("keydown", close);
    };
  }, [open]);

  if (languages.length < 2) return null;

  if (languages.length === 2) {
    const next = languages.find((code) => code !== lang) ?? languages[0];
    return (
      <button type="button" onClick={() => onChange(next)} className={pill} aria-label={t("language", lang)}>
        <Languages className="size-4" />
        {LANGUAGES[next]}
      </button>
    );
  }

  return (
    <div ref={box} className="relative">
      <button type="button" onClick={() => setOpen((v) => !v)} className={pill} aria-haspopup="listbox" aria-expanded={open} aria-label={t("language", lang)}>
        <Languages className="size-4" />
        {LANGUAGES[lang]}
      </button>
      {open && (
        <ul
          role="listbox"
          aria-label={t("language", lang)}
          className="anim-pop absolute right-0 z-30 mt-2 min-w-40 overflow-hidden rounded-2xl bg-[var(--surface)] p-1 text-[var(--fg)] shadow-float ring-1 ring-[var(--line)]"
        >
          {languages.map((code) => (
            <li key={code}>
              <button
                type="button"
                role="option"
                aria-selected={code === lang}
                onClick={() => {
                  onChange(code);
                  setOpen(false);
                }}
                className={`flex w-full items-center justify-between gap-3 rounded-xl px-3 py-2.5 text-left font-semibold transition hover:bg-[var(--chip)] ${
                  code === lang ? "text-[var(--brand)]" : ""
                }`}
              >
                {LANGUAGES[code]}
                {code === lang && <Check className="size-4" />}
              </button>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
