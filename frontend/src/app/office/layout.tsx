import type { Metadata } from "next";

export const metadata: Metadata = {
  title: { default: "Back office · Roumdoul Order", template: "%s · Roumdoul Order" },
  robots: { index: false, follow: false },
};

export default function OfficeLayout({ children }: LayoutProps<"/office">) {
  return children;
}
