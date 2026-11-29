"use client";

import { useCallback, useEffect, useState } from "react";

export type ToastTone = "success" | "error" | "info";

export type ToastData = {
  /** New id per message, so the same text twice restarts the timer and the animation. */
  id: number;
  tone: ToastTone;
  title: string;
  message: string;
  /** How long it stays (ms); the bar at the bottom shows the time left. */
  ms: number;
};

const TITLES: Record<ToastTone, string> = { success: "Done", error: "Not saved", info: "Note" };

/** Errors stay longer: people need time to read what went wrong. */
const DURATION: Record<ToastTone, number> = { success: 4000, error: 7000, info: 5000 };

/**
 * A message that hides by itself, for "saved" moments and errors after a sheet has closed.
 * Pair with <Toast toast={toast} onClose={dismiss} /> from components/toast.tsx.
 *
 *   const { toast, show, dismiss } = useToast();
 *   show("Fresh milk saved.");                       // green, "Done"
 *   show("Could not reach the server.", { tone: "error" });
 */
export function useToast() {
  const [toast, setToast] = useState<ToastData | null>(null);

  useEffect(() => {
    if (!toast) return;
    const id = window.setTimeout(() => setToast(null), toast.ms);
    return () => window.clearTimeout(id);
  }, [toast]);

  const show = useCallback((message: string, options: { tone?: ToastTone; title?: string; ms?: number } = {}) => {
    const tone = options.tone ?? "success";
    setToast({ id: Date.now(), tone, title: options.title ?? TITLES[tone], message, ms: options.ms ?? DURATION[tone] });
    // A short buzz on phones and tablets, so staff notice it without looking (ignored where not supported).
    try {
      navigator.vibrate?.(tone === "error" ? [60, 40, 60] : 30);
    } catch {
      /* some browsers block vibration; the toast still shows */
    }
  }, []);

  const dismiss = useCallback(() => setToast(null), []);

  return { toast, show, dismiss };
}
