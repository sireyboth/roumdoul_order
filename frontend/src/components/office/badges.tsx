import { Badge } from "@/components/ui";

const ORDER_TONES: Record<string, "warn" | "brand" | "neutral" | "danger" | "solid"> = {
  placed: "warn",
  accepted: "brand",
  preparing: "brand",
  ready: "solid",
  served: "neutral",
  completed: "neutral",
  cancelled: "danger",
};

export function OrderStatusBadge({ status }: { status: string }) {
  return <Badge tone={ORDER_TONES[status] ?? "neutral"}>{status.charAt(0).toUpperCase() + status.slice(1)}</Badge>;
}

/** "Company" or the branch a menu row belongs to. */
export function OwnerBadge({ branch }: { branch: string | null | undefined }) {
  return branch ? <Badge tone="warn">{branch}</Badge> : <Badge>Company</Badge>;
}

export function Stars({ rating }: { rating: number }) {
  const tone = rating <= 2 ? "text-[var(--danger)]" : rating === 3 ? "text-[var(--warn)]" : "text-[var(--brand)]";
  return (
    <span className={`font-bold tracking-tight whitespace-nowrap ${tone}`} aria-label={`${rating} of 5 stars`}>
      {"★".repeat(rating)}
      <span className="opacity-25">{"★".repeat(5 - rating)}</span>
    </span>
  );
}
