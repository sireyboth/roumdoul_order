"use client";

/* eslint-disable @next/next/no-img-element -- logos come from the restaurant's own storage */

import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import {
  ArrowLeftRight,
  Banknote,
  BookOpen,
  Building2,
  ChartColumn,
  ChartLine,
  ChevronsUpDown,
  Clock,
  CreditCard,
  GitCompareArrows,
  House,
  Layers,
  Lock,
  LogOut,
  Menu,
  Monitor,
  PanelLeft,
  Plus,
  QrCode,
  ReceiptText,
  Settings,
  SlidersHorizontal,
  Star,
  Store,
  UserRound,
  Users,
  X,
  type LucideIcon,
} from "lucide-react";
import { useCallback, useEffect, useRef, useState } from "react";
import ThemeToggle from "@/components/theme-toggle";
import { LogoLoader } from "@/components/logo-loader";
import { Button, buttonClass, IconTile } from "@/components/ui";
import { OfficeError, OfficeSignedOut, loadOffice, officeApi, saveOffice, type OfficeContext, type OfficeSession } from "@/lib/office";
import { OfficeProvider, errorText } from "./context";

type NavItem = { href: string; label: string; icon: LucideIcon; badge?: number; show?: boolean };
type NavGroup = { label: string | null; items: NavItem[] };

function navFor(ctx: OfficeContext): NavGroup[] {
  return [
    { label: null, items: [{ href: "", label: "Today", icon: House }] },
    {
      label: "Sales",
      items: [
        { href: "orders", label: "Orders", icon: ReceiptText },
        { href: "daily-sales", label: "Daily sales", icon: ChartColumn },
        { href: "shifts", label: "Cash shifts", icon: Banknote },
        { href: "feedback", label: "Guest feedback", icon: Star },
        { href: "compare", label: "Compare branches", icon: GitCompareArrows, show: ctx.can.compare_branches },
      ],
    },
    {
      label: "Menu",
      items: [
        { href: "categories", label: "Categories", icon: Layers },
        { href: "menu-items", label: "Menu items", icon: BookOpen },
        { href: "option-groups", label: "Option groups", icon: SlidersHorizontal },
      ],
    },
    {
      label: "Stock",
      items: [
        { href: "stock", label: "Stock dashboard", icon: ChartLine },
        { href: "stock-movements", label: "Stock movements", icon: ArrowLeftRight },
      ],
    },
    {
      label: "Setup",
      items: [
        { href: "settings", label: "Restaurant settings", icon: Settings, show: ctx.is_owner },
        { href: "branches", label: "Branches", icon: Store },
        { href: "tables", label: "Tables & QR codes", icon: QrCode },
        { href: "staff", label: "Staff", icon: Users },
      ],
    },
    {
      label: "Account",
      items: [
        { href: "plan", label: "Your plan", icon: CreditCard, badge: ctx.pending_invoices, show: ctx.is_owner },
        { href: "profile", label: "My profile", icon: UserRound },
      ],
    },
  ];
}

/** Loads the restaurant (context) and draws the back office: sidebar, top bar, banner, page. */
export default function OfficeShell({ slug, children }: { slug: string; children: React.ReactNode }) {
  const router = useRouter();
  const [session, setSession] = useState<OfficeSession | null>(null);
  const [ctx, setCtx] = useState<OfficeContext | null>(null);
  const [error, setError] = useState<string | null>(null);

  const refresh = useCallback(async () => {
    try {
      setCtx(await officeApi<OfficeContext>(`c/${slug}/context`));
      setError(null);
    } catch (e) {
      if (e instanceof OfficeSignedOut) {
        router.replace(`/office?next=${encodeURIComponent(`/office/${slug}`)}`);
        return;
      }
      if (e instanceof OfficeError && e.status === 403) {
        const first = loadOffice()?.companies[0];
        if (first && first.slug !== slug) {
          router.replace(`/office/${first.slug}`);
          return;
        }
      }
      setError(errorText(e));
    }
  }, [router, slug]);

  useEffect(() => {
    const s = loadOffice();
    if (!s) {
      router.replace(`/office?next=${encodeURIComponent(window.location.pathname)}`);
      return;
    }
    const id = window.setTimeout(() => {
      setSession(s);
      void refresh();
    }, 0);
    return () => window.clearTimeout(id);
  }, [refresh, router]);

  if (error && !ctx) {
    return (
      <main className="grid min-h-dvh place-items-center p-6">
        <div className="flex max-w-sm flex-col items-center gap-4 rounded-3xl bg-[var(--surface)] p-8 text-center shadow-card">
          <IconTile icon={Lock} tone="danger" className="size-14" />
          <h1 className="text-xl font-bold">Could not open the back office</h1>
          <p className="text-sm text-[var(--muted)]">{error}</p>
          <div className="flex gap-2">
            <Button tone="neutral" onClick={() => void refresh()}>
              Try again
            </Button>
            <Link href="/office" className={buttonClass("brand")}>
              Sign in
            </Link>
          </div>
        </div>
      </main>
    );
  }

  if (!ctx || !session) {
    return (
      <main className="grid min-h-dvh place-items-center">
        <div className="flex flex-col items-center gap-3">
          <LogoLoader size={88} />
          <p className="text-sm font-semibold text-[var(--muted)]">Opening your back office...</p>
        </div>
      </main>
    );
  }

  return (
    <OfficeProvider slug={slug} ctx={ctx} refresh={refresh}>
      <Frame slug={slug} ctx={ctx} session={session}>
        {children}
      </Frame>
    </OfficeProvider>
  );
}

const COLLAPSE_KEY = "ro-office-sidebar";

function Frame({ slug, ctx, session, children }: { slug: string; ctx: OfficeContext; session: OfficeSession; children: React.ReactNode }) {
  const pathname = usePathname();
  const [drawer, setDrawer] = useState(false);
  const [collapsed, setCollapsed] = useState(false);

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect -- reading a saved preference once
    try { setCollapsed(window.localStorage.getItem(COLLAPSE_KEY) === "1"); } catch { /* storage blocked */ }
  }, []);

  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect -- close the phone menu after a page change
    setDrawer(false);
  }, [pathname]);

  const toggleCollapsed = () => {
    setCollapsed((c) => {
      try { window.localStorage.setItem(COLLAPSE_KEY, c ? "0" : "1"); } catch { /* storage blocked */ }
      return !c;
    });
  };

  const base = `/office/${slug}`;
  const groups = navFor(ctx);
  const current = pathname.replace(base, "").replace(/^\//, "").split("/")[0] ?? "";

  const sidebar = (mobile: boolean) => (
    <nav aria-label="Back office" className="flex h-full flex-col">
      <div className={`flex items-center gap-2 px-3 pt-4 pb-3 ${collapsed && !mobile ? "justify-center" : ""}`}>
        <CompanySwitcher slug={slug} ctx={ctx} session={session} compact={collapsed && !mobile} />
        {mobile && (
          <button type="button" onClick={() => setDrawer(false)} aria-label="Close menu" className="ml-auto grid size-9 place-items-center rounded-full hover:bg-[var(--chip)]">
            <X className="size-5" />
          </button>
        )}
      </div>
      <div className="flex-1 overflow-y-auto px-3 pb-4">
        {groups.map((group) => {
          const items = group.items.filter((i) => i.show !== false);
          if (!items.length) return null;
          return (
            <div key={group.label ?? "top"} className="mt-3 first:mt-0">
              {group.label && (collapsed && !mobile ? <div className="mx-auto my-2 h-px w-6 bg-[var(--line)]" /> : <p className="px-3 pb-1 text-[11px] font-bold tracking-[0.08em] text-[var(--muted)] uppercase">{group.label}</p>)}
              <ul className="flex flex-col gap-0.5">
                {items.map((item) => {
                  const active = current === item.href;
                  const Icon = item.icon;
                  return (
                    <li key={item.href}>
                      <Link
                        href={item.href ? `${base}/${item.href}` : base}
                        title={collapsed && !mobile ? item.label : undefined}
                        aria-current={active ? "page" : undefined}
                        className={`group relative flex items-center gap-3 rounded-xl px-3 py-2 text-sm font-semibold transition ${collapsed && !mobile ? "justify-center" : ""} ${
                          active ? "bg-[var(--brand-soft)] text-[var(--brand-strong)]" : "text-[var(--muted)] hover:bg-[var(--chip)] hover:text-[var(--fg)]"
                        }`}
                      >
                        {active && <span className="absolute top-1.5 bottom-1.5 left-0 w-1 rounded-full bg-[var(--brand)]" aria-hidden />}
                        <Icon className="size-[18px] shrink-0" strokeWidth={2.1} aria-hidden />
                        {!(collapsed && !mobile) && <span className="flex-1 truncate">{item.label}</span>}
                        {!!item.badge && (
                          <span className={`grid min-w-5 place-items-center rounded-full bg-[var(--accent)] px-1.5 text-[11px] font-bold text-[#2b1d06] ${collapsed && !mobile ? "absolute -top-1 -right-1" : ""}`}>{item.badge}</span>
                        )}
                      </Link>
                    </li>
                  );
                })}
              </ul>
            </div>
          );
        })}
      </div>
      <div className={`border-t border-[var(--line)] p-3 ${collapsed && !mobile ? "flex flex-col items-center gap-2" : "flex items-center gap-2"}`}>
        <ThemeToggle />
        {!mobile && (
          <button type="button" onClick={toggleCollapsed} aria-label={collapsed ? "Open the menu" : "Make the menu narrow"} className="grid size-10 place-items-center rounded-full bg-[var(--chip)] text-[var(--fg)] transition hover:bg-[var(--brand-soft)]">
            <PanelLeft className="size-[18px]" />
          </button>
        )}
        <SignOut compact={collapsed && !mobile} />
      </div>
    </nav>
  );

  return (
    <div className="min-h-dvh bg-[var(--bg)] lg:flex">
      {/* Desktop sidebar */}
      <aside className={`sticky top-0 hidden h-dvh shrink-0 border-r border-[var(--line)] bg-[var(--surface)] transition-[width] duration-200 lg:block ${collapsed ? "w-[76px]" : "w-64"}`}>{sidebar(false)}</aside>

      {/* Phone drawer */}
      {drawer && (
        <div className="fixed inset-0 z-50 lg:hidden">
          <div className="anim-fade-in absolute inset-0 bg-black/45 backdrop-blur-[2px]" onClick={() => setDrawer(false)} />
          <aside className="anim-slide-in-left absolute inset-y-0 left-0 w-[min(84vw,300px)] bg-[var(--surface)] shadow-float">{sidebar(true)}</aside>
        </div>
      )}

      <div className="flex min-w-0 flex-1 flex-col">
        <header className="sticky top-0 z-30 flex h-16 items-center gap-3 border-b border-[var(--line)] bg-[var(--surface)]/85 px-4 backdrop-blur-md sm:px-6">
          <button type="button" onClick={() => setDrawer(true)} aria-label="Open menu" className="grid size-10 place-items-center rounded-xl border border-[var(--line)] lg:hidden">
            <Menu className="size-5" />
          </button>
          <p className="min-w-0 truncate font-bold lg:hidden">{ctx.company.name}</p>
          <div className="ml-auto flex items-center gap-2">
            <a href={ctx.staff_url} target="_blank" rel="noopener" className={buttonClass("neutral", "sm", "hidden sm:inline-flex")}>
              <Monitor className="size-4" aria-hidden />
              Staff screens
            </a>
            <Link href={`${base}/profile`} className="flex items-center gap-2 rounded-full py-1 pr-3 pl-1 transition hover:bg-[var(--chip)]" title="My profile">
              <span className="grid size-8 place-items-center rounded-full bg-[var(--brand)] text-sm font-bold text-white dark:text-[#06140f]">{(ctx.user.name || "?").slice(0, 1).toUpperCase()}</span>
              <span className="hidden max-w-36 truncate text-sm font-semibold md:block">{ctx.user.name}</span>
            </Link>
          </div>
        </header>

        {ctx.billing && <BillingBanner slug={slug} ctx={ctx} />}

        <main className="mx-auto flex w-full max-w-[1400px] flex-1 flex-col gap-6 px-4 py-6 sm:px-6 lg:px-8 lg:py-8">{children}</main>
      </div>
    </div>
  );
}

function BillingBanner({ slug, ctx }: { slug: string; ctx: OfficeContext }) {
  const b = ctx.billing!;
  const due = new Date(`${b.due_at}T00:00:00`).toLocaleDateString("en-GB", { day: "numeric", month: "short", year: "numeric" });
  return (
    <div className="px-4 pt-4 sm:px-6 lg:px-8">
      <div role={b.late ? "alert" : "status"} className={`mx-auto flex max-w-[1400px] items-start gap-3 rounded-2xl border-l-4 px-4 py-3 text-sm ${b.late ? "border-[var(--danger)] bg-[var(--danger-bg)] text-[var(--danger)]" : "border-[var(--warn)] bg-[var(--warn-bg)] text-[var(--warn)]"}`}>
        {b.late ? <Lock className="mt-0.5 size-5 shrink-0" /> : <Clock className="mt-0.5 size-5 shrink-0" />}
        <div className="min-w-0 flex-1">
          <p className="font-bold">{b.late ? `Read-only: your plan payment of ${b.amount} was due ${due}.` : `Plan payment of ${b.amount} due ${due}.`}</p>
          <p>{b.late ? "Nothing can be changed here until it is paid. Orders and staff screens still work." : b.proof_sent ? "Thank you, we are checking your payment." : "Please pay to keep everything running."}</p>
        </div>
        {ctx.is_owner ? (
          <Link href={`/office/${slug}/plan`} className={buttonClass(b.late ? "danger" : "accent", "sm")}>
            Pay now
          </Link>
        ) : (
          b.late && <span className="text-xs font-semibold">Please ask the owner to pay.</span>
        )}
      </div>
    </div>
  );
}

function CompanySwitcher({ slug, ctx, session, compact }: { slug: string; ctx: OfficeContext; session: OfficeSession; compact: boolean }) {
  const [open, setOpen] = useState(false);
  const ref = useRef<HTMLDivElement>(null);
  useEffect(() => {
    if (!open) return;
    const close = (e: MouseEvent) => !ref.current?.contains(e.target as Node) && setOpen(false);
    document.addEventListener("mousedown", close);
    return () => document.removeEventListener("mousedown", close);
  }, [open]);

  const logo = ctx.company.logo_url ? (
    <img src={ctx.company.logo_url} alt="" className="size-10 shrink-0 rounded-xl object-cover ring-1 ring-[var(--line)]" />
  ) : (
    <span className="grid size-10 shrink-0 place-items-center rounded-xl bg-[var(--brand)] font-bold text-white dark:text-[#06140f]">{ctx.company.name.slice(0, 1)}</span>
  );

  return (
    <div ref={ref} className="relative min-w-0 flex-1">
      <button type="button" onClick={() => setOpen((o) => !o)} className={`flex w-full min-w-0 items-center gap-3 rounded-2xl p-1.5 text-left transition hover:bg-[var(--chip)] ${compact ? "justify-center" : ""}`} aria-expanded={open} aria-label="Switch restaurant">
        {logo}
        {!compact && (
          <>
            <span className="min-w-0 flex-1">
              <span className="block truncate text-sm font-bold">{ctx.company.name}</span>
              <span className="block truncate text-xs text-[var(--muted)]">{ctx.is_owner ? "Owner" : "Manager"} · Roumdoul Order</span>
            </span>
            <ChevronsUpDown className="size-4 shrink-0 text-[var(--muted)]" />
          </>
        )}
      </button>
      {open && (
        <div className="anim-scale-in absolute top-full left-0 z-40 mt-1 w-64 origin-top-left rounded-2xl border border-[var(--line)] bg-[var(--surface)] p-1 shadow-float">
          <p className="px-3 pt-2 pb-1 text-[11px] font-bold tracking-wide text-[var(--muted)] uppercase">Your restaurants</p>
          {session.companies.map((c) => (
            <Link key={c.slug} href={`/office/${c.slug}`} onClick={() => setOpen(false)} className={`flex items-center gap-2.5 rounded-xl px-3 py-2 text-sm font-semibold hover:bg-[var(--chip)] ${c.slug === slug ? "text-[var(--brand)]" : ""}`}>
              <Building2 className="size-4" />
              <span className="truncate">{c.name}</span>
            </Link>
          ))}
          <Link href="/office/new" className="flex items-center gap-2.5 rounded-xl px-3 py-2 text-sm font-semibold text-[var(--muted)] hover:bg-[var(--chip)] hover:text-[var(--fg)]">
            <Plus className="size-4" />
            Register another restaurant
          </Link>
        </div>
      )}
    </div>
  );
}

function SignOut({ compact }: { compact: boolean }) {
  const router = useRouter();
  const [busy, setBusy] = useState(false);
  return (
    <button
      type="button"
      disabled={busy}
      onClick={async () => {
        setBusy(true);
        try {
          await officeApi("logout", { method: "POST" });
        } catch {
          /* signed out anyway */
        }
        saveOffice(null);
        router.replace("/office");
      }}
      className={`flex h-10 items-center gap-2 rounded-full px-3 text-sm font-semibold text-[var(--muted)] transition hover:bg-[var(--danger-bg)] hover:text-[var(--danger)] ${compact ? "w-10 justify-center px-0" : "ml-auto"}`}
      title="Sign out"
    >
      <LogOut className="size-[18px]" aria-hidden />
      {!compact && "Sign out"}
    </button>
  );
}
