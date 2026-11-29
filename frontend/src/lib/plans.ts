import "server-only";
import type { Plan } from "./types";
import { API_URL } from "./backend";

export type PlanList = { plans: Plan[]; trialDays: number | null };

/** Active price plans, as set in /admin > Plans, plus the free-trial length (backend TRIAL_DAYS). Read on every visit (not cached at build time), so a price change shows at once; an empty list and no trial length if the server can't be reached. */
export async function getPlans(): Promise<PlanList> {
  try {
    const res = await fetch(`${API_URL}/api/public/plans`, {
      cache: "no-store",
      headers: { Accept: "application/json" },
    });
    if (!res.ok) return { plans: [], trialDays: null };
    const body = (await res.json()) as { data: Plan[]; meta?: { trial_days?: number } };
    return { plans: body.data, trialDays: body.meta?.trial_days ?? null };
  } catch {
    return { plans: [], trialDays: null };
  }
}
