"use client";

/* The Roumdoul footer under every staff screen, except the 80 mm print pages and Manage order. */

import { usePathname } from "next/navigation";
import SiteFooter from "../site-footer";

export default function StaffFooter() {
  const pathname = usePathname();
  // Print pages, and Manage order / History (full-screen tools with their own one-line footer that must fit without scrolling).
  if (pathname.startsWith("/staff/print") || pathname === "/staff/manage" || pathname === "/staff/history") return null;

  // The new-order cart bar is fixed to the bottom on phones: keep it from covering the footer.
  const underCartBar = pathname === "/staff/waiter/order" ? "pb-36 lg:pb-0" : "";

  return <SiteFooter className={`no-print ${underCartBar}`} />;
}
