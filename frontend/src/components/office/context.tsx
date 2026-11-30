"use client";

import { useRouter } from "next/navigation";
import { createContext, useCallback, useContext, useEffect, useRef, useState } from "react";
import Toast from "@/components/toast";
import { useToast, type ToastTone } from "@/hooks/use-toast";
import { OfficeError, OfficeSignedOut, officeApi, type FeatureKey, type OfficeContext as Ctx } from "@/lib/office";

type Notify = (message: string, options?: { tone?: ToastTone; title?: string }) => void;

type Value = {
  slug: string;
  ctx: Ctx;
  /** Re-reads the context (after settings, plan or branch changes). */
  refresh: () => Promise<void>;
  /** Calls /api/office/c/{slug}/{path}. */
  api: <T>(path: string, init?: { method?: string; body?: unknown }) => Promise<T>;
  notify: Notify;
  /** Shows a failed call as a red toast (read-only, plan feature, network). */
  fail: (e: unknown) => void;
  allowed: (feature: FeatureKey) => boolean;
};

const OfficeCtx = createContext<Value | null>(null);

export function useOffice(): Value {
  const value = useContext(OfficeCtx);
  if (!value) throw new Error("useOffice outside the back office");
  return value;
}

/** The message of a failed call, in plain words. */
export function errorText(e: unknown): string {
  if (e instanceof OfficeSignedOut) return "You were signed out. Please sign in again.";
  if (e instanceof Error) return e.message;
  return "Something went wrong. Please try again.";
}

export function OfficeProvider({ slug, ctx, refresh, children }: { slug: string; ctx: Ctx; refresh: () => Promise<void>; children: React.ReactNode }) {
  const { toast, show, dismiss } = useToast();
  const router = useRouter();

  const api = useCallback(<T,>(path: string, init?: { method?: string; body?: unknown }) => officeApi<T>(`c/${slug}/${path.replace(/^\//, "")}`, init), [slug]);

  const fail = useCallback(
    (e: unknown) => {
      if (e instanceof OfficeSignedOut) {
        router.replace("/office");
        return;
      }
      const title = e instanceof OfficeError && e.code === "read_only" ? "Read-only" : e instanceof OfficeError && e.code === "feature_not_in_plan" ? "Not in your plan" : undefined;
      show(errorText(e), { tone: "error", title });
    },
    [show, router],
  );

  const allowed = useCallback((feature: FeatureKey) => Boolean(ctx.features[feature]?.allowed), [ctx]);

  return (
    <OfficeCtx.Provider value={{ slug, ctx, refresh, api, notify: show, fail, allowed }}>
      {children}
      <Toast toast={toast} onClose={dismiss} />
    </OfficeCtx.Provider>
  );
}

/**
 * Loads one back-office API path and keeps it fresh: `reload()` after a save, and the data
 * stays on screen while the next page loads (no flashing). `path` null = wait.
 */
export function useOfficeData<T>(path: string | null, options: { poll?: number } = {}) {
  const { api, fail } = useOffice();
  const [data, setData] = useState<T | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [loading, setLoading] = useState(true);
  const latest = useRef(path);

  const load = useCallback(async () => {
    if (!path) return;
    latest.current = path;
    setLoading(true);
    try {
      const result = await api<T>(path);
      if (latest.current === path) {
        setData(result);
        setError(null);
      }
    } catch (e) {
      if (e instanceof OfficeSignedOut) return fail(e);
      if (latest.current === path) setError(errorText(e));
    } finally {
      if (latest.current === path) setLoading(false);
    }
  }, [api, fail, path]);

  useEffect(() => {
    const first = window.setTimeout(load, 0);
    const timer = options.poll ? window.setInterval(load, options.poll) : null;
    return () => {
      window.clearTimeout(first);
      if (timer) window.clearInterval(timer);
    };
  }, [load, options.poll]);

  return { data, error, loading, reload: load, setData };
}
