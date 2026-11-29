"use client";

import { useCallback, useSyncExternalStore } from "react";

/**
 * True while the CSS media query matches, e.g. useMediaQuery("(min-width: 1024px)").
 * Server render and first paint return false, so phones are the safe default.
 */
export function useMediaQuery(query: string): boolean {
  const subscribe = useCallback(
    (onChange: () => void) => {
      const list = window.matchMedia(query);
      list.addEventListener("change", onChange);
      return () => list.removeEventListener("change", onChange);
    },
    [query],
  );
  return useSyncExternalStore(
    subscribe,
    () => window.matchMedia(query).matches,
    () => false,
  );
}
