"use client";

import { useCallback, useState } from "react";

/**
 * Busy + error for a submit button: `run` ignores a second tap while saving and keeps the
 * server's message. Pair with <Button loading={busy}> and <Sheet busy={busy}>.
 */
export function useSave(fallback = "Could not save.") {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const run = useCallback(
    async (work: () => Promise<void>) => {
      if (busy) return;
      setBusy(true);
      setError(null);
      try {
        await work();
      } catch (e) {
        setError(e instanceof Error ? e.message : fallback);
      } finally {
        setBusy(false);
      }
    },
    [busy, fallback],
  );

  return { busy, error, setError, run };
}
