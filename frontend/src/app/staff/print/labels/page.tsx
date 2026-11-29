import PrintLabels from "@/components/staff/print-labels";

export const metadata = { title: "Use-by labels · Roumdoul Order" };

export default async function LabelsPage({ searchParams }: PageProps<"/staff/print/labels">) {
  const params = await searchParams;

  return <PrintLabels receiptId={Number(params.receipt)} auto={params.auto === "1"} />;
}
