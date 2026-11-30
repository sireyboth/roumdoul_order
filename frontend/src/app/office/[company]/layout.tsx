import OfficeShell from "@/components/office/shell";

/** Every back-office page of one restaurant: /office/{company-slug}/... */
export default async function CompanyLayout({ children, params }: LayoutProps<"/office/[company]">) {
  const { company } = await params;
  return <OfficeShell slug={company}>{children}</OfficeShell>;
}
