"use client";

import { AlertTriangle, Info, X } from "lucide-react";
import type { ToastData, ToastTone } from "@/hooks/use-toast";

const TONES: Record<ToastTone, { card: string; icon: string; bar: string }> = {
  success: { card: "border-[var(--brand)]", icon: "bg-[var(--brand)] text-white dark:text-[#06140f]", bar: "bg-[var(--brand)]" },
  error: { card: "border-[var(--danger)]", icon: "bg-[var(--danger)] text-white", bar: "bg-[var(--danger)]" },
  info: { card: "border-[var(--line)]", icon: "bg-[var(--chip)] text-[var(--fg)]", bar: "bg-[var(--muted)]" },
};

/**
 * The message from useToast(): a card at the top of the screen, where it can't hide behind
 * a bottom bar or the keyboard. Green with a drawn tick for "saved", red for errors. Tap X to
 * close; the bar shows how long it stays.
 */
export default function Toast({ toast, onClose }: { toast: ToastData | null; onClose: () => void }) {
  if (!toast) return null;
  const tone = TONES[toast.tone];

  return (
    <div className="pointer-events-none fixed inset-x-0 top-0 z-[60] flex justify-center px-4 pt-[calc(env(safe-area-inset-top,0px)+16px)]">
      <div
        key={toast.id}
        role={toast.tone === "error" ? "alert" : "status"}
        aria-live={toast.tone === "error" ? "assertive" : "polite"}
        className={`anim-toast-in pointer-events-auto relative flex w-full max-w-md items-start gap-3 overflow-hidden rounded-3xl border-2 bg-[var(--surface)] p-4 pr-12 shadow-float ${tone.card}`}
      >
        <span className={`anim-pop grid size-10 shrink-0 place-items-center rounded-full ${tone.icon}`}>
          {toast.tone === "success" ? (
            <svg viewBox="0 0 24 24" className="size-5" fill="none" stroke="currentColor" strokeWidth={3} strokeLinecap="round" strokeLinejoin="round" aria-hidden>
              <path d="M5 12.5l4.5 4.5L19 7.5" className="anim-draw" />
            </svg>
          ) : toast.tone === "error" ? (
            <AlertTriangle className="size-5" aria-hidden />
          ) : (
            <Info className="size-5" aria-hidden />
          )}
        </span>
        <span className="min-w-0 flex-1 pt-0.5">
          <span className="block font-bold">{toast.title}</span>
          <span className="block text-sm text-[var(--muted)]">{toast.message}</span>
        </span>
        <button
          type="button"
          onClick={onClose}
          aria-label="Close message"
          className="absolute top-3 right-3 grid size-8 place-items-center rounded-full text-[var(--muted)] hover:bg-[var(--chip)] hover:text-[var(--fg)]"
        >
          <X className="size-4" aria-hidden />
        </button>
        <span
          className={`anim-toast-bar absolute inset-x-0 bottom-0 h-1 origin-left ${tone.bar}`}
          style={{ "--toast-ms": `${toast.ms}ms` } as React.CSSProperties}
          aria-hidden
        />
      </div>
    </div>
  );
}
