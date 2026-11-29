import StaffHistory from "@/components/staff/history";
import BranchGate from "@/components/staff/branch-gate";
import { branchParam } from "@/lib/params";

export const metadata = { title: "History · Roumdoul Order" };

export default async function HistoryPage({ searchParams }: PageProps<"/staff/history">) {
  const params = await searchParams;
  const branchId = branchParam(params.branch);

  return (
    <BranchGate branchId={branchId}>
      <StaffHistory key={branchId} branchId={branchId ?? 0} />
    </BranchGate>
  );
}
