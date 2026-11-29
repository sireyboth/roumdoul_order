import StockBoard from "@/components/staff/stock/stock-board";
import BranchGate from "@/components/staff/branch-gate";
import { branchParam } from "@/lib/params";

export const metadata = { title: "Stock · Roumdoul Order" };

export default async function StockPage({ searchParams }: PageProps<"/staff/stock">) {
  const params = await searchParams;
  const branchId = branchParam(params.branch);

  return (
    <BranchGate branchId={branchId}>
      <StockBoard key={branchId} branchId={branchId ?? 0} />
    </BranchGate>
  );
}
