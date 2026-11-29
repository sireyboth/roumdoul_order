"use client";

import { useCallback, useEffect, useRef, useState } from "react";
import { SignedOut, staffApi } from "@/lib/staff";

/**
 * Loads one staff API path (and polls it when `pollMs` is set). Handles the sign-out case so
 * screens can show <SignedOutScreen />. `path` null = wait (nothing loaded yet).
 * Changing `path` (a filter or page) loads again; the old data stays until the new arrives.
 */
export function useStaffData<T>(path: string | null, { pollMs, errorText = "Can't load. Please try again." }: { pollMs?: number; errorText?: string } = {}) {
  const [data, setData] = useState<T | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [signedOut, setSignedOut] = useState(false);
  const [loading, setLoading] = useState(false);
  const latest = useRef(path);

  const reload = useCallback(async (): Promise<T | null> => {
    if (!path) return null;
    latest.current = path;
    setLoading(true);
    try {
      const result = await staffApi<T>(path);
      // A slower answer for an older path (filter changed meanwhile) is dropped.
      if (latest.current !== path) return null;
      setData(result);
      setError(null);
      return result;
    } catch (e) {
      if (e instanceof SignedOut) setSignedOut(true);
      else if (latest.current === path) setError(e instanceof Error ? e.message : errorText);
      return null;
    } finally {
      if (latest.current === path) setLoading(false);
    }
  }, [path, errorText]);

  useEffect(() => {
    const first = window.setTimeout(() => void reload(), 0);
    const poll = pollMs ? window.setInterval(() => void reload(), pollMs) : null;
    return () => {
      window.clearTimeout(first);
      if (poll) window.clearInterval(poll);
    };
  }, [reload, pollMs]);

  return { data, error, signedOut, loading, reload };
}
