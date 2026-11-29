import ManageOrder from "@/components/staff/manage-order";
import BranchGate from "@/components/staff/branch-gate";
import { branchParam } from "@/lib/params";

export const metadata = { title: "Manage order · Roumdoul Order" };

export default async function ManageOrderPage({ searchParams }: PageProps<"/staff/manage">) {
  const params = await searchParams;
  const branchId = branchParam(params.branch);

  return (
    <BranchGate branchId={branchId}>
      <ManageOrder key={branchId} branchId={branchId ?? 0} />
    </BranchGate>
  );
}
