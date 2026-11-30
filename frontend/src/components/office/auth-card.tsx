"use client";

import Link from "next/link";
import ThemeToggle from "@/components/theme-toggle";

/** Frame for the back-office sign-in pages: brand on the left (desktop), the form on the right. */
export default function AuthCard({ title, subtitle, children, footer }: { title: string; subtitle?: React.ReactNode; children: React.ReactNode; footer?: React.ReactNode }) {
  return (
    <main className="grid min-h-dvh bg-[var(--bg)] lg:grid-cols-[1.05fr_1fr]">
      <section className="relative hidden overflow-hidden bg-gradient-to-br from-[var(--hero-from)] via-[var(--hero-via)] to-[var(--hero-to)] p-12 text-white lg:flex lg:flex-col">
        <Link href="/" className="flex items-center gap-3 text-lg font-bold">
          <span className="logo-mask block size-10 bg-white" aria-hidden />
          Roumdoul Order
        </Link>
        <div className="mt-auto max-w-md">
          <p className="text-sm font-semibold tracking-[0.12em] text-white/70 uppercase">Back office</p>
          <h2 className="mt-3 text-4xl leading-tight font-bold">Your menu, tables, staff and sales in one place.</h2>
          <ul className="mt-8 flex flex-col gap-3 text-white/85">
            <li>· Change prices and photos, guests see it at once</li>
            <li>· Print a QR code for every table</li>
            <li>· Daily sales, cash shifts and guest ratings</li>
          </ul>
        </div>
      </section>
      <section className="flex flex-col px-5 py-6 sm:px-10">
        <div className="flex items-center justify-between">
          <Link href="/" className="flex items-center gap-2 font-bold lg:invisible">
            <span className="logo-mask block size-8 bg-[var(--brand)]" aria-hidden />
            Roumdoul Order
          </Link>
          <ThemeToggle />
        </div>
        <div className="mx-auto flex w-full max-w-md flex-1 flex-col justify-center py-10">
          <div className="anim-fade-up">
            <h1 className="text-3xl font-bold tracking-tight">{title}</h1>
            {subtitle && <p className="mt-2 text-[var(--muted)]">{subtitle}</p>}
          </div>
          <div className="anim-fade-up mt-8 flex flex-col gap-4" style={{ "--i": 1 } as React.CSSProperties}>
            {children}
          </div>
          {footer && <div className="mt-8 text-center text-sm text-[var(--muted)]">{footer}</div>}
        </div>
      </section>
    </main>
  );
}
