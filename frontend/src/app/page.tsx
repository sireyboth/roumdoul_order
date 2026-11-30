import type { Metadata, Viewport } from "next";
import Image from "next/image";
import Link from "next/link";
import { ArrowRight, Check, ChevronDown, Phone, Plus, X } from "lucide-react";
import logo from "@/app/images/logo-roumdoul.png";
import Pricing from "@/components/landing/pricing";
import { HOME_TEXT, type HomeLang } from "@/components/landing/home-text";
import SiteFooter, { PHONES } from "@/components/site-footer";
import { buttonClass } from "@/components/ui";
import { getPlans } from "@/lib/plans";
import { LIGHT_FIRST_SCRIPT } from "@/lib/theme";

export const metadata: Metadata = {
  title: "តុ Roumdoul · ប្រព័ន្ធកុម្ម៉ង់តាម QR សម្រាប់ហាងកាហ្វេ និងភោជនីយដ្ឋាន",
  description:
    "ភ្ញៀវស្កេន QR ហើយកុម្ម៉ង់ខ្លួនឯង ផ្ទះបាយឃើញភ្លាម លុយមិនបាត់។ ម៉ឺនុយ QR ផ្ទះបាយ អ្នករត់តុ គិតលុយ ស្តុក និងរបាយការណ៍ ក្នុងប្រព័ន្ធតែមួយ។ QR ordering for cafés and restaurants in Cambodia.",
};

export const viewport: Viewport = { themeColor: "#f8f2ef" };

/* Owners sign up for a free trial in the back office (Filament registration on Laravel). */
/** Free trial sign-up: the back office (/office) makes the account, then the restaurant. */
const SIGNUP = "/office/signup";

/* Optional: a real demo table link (e.g. https://tok.roumdoul.com/t/xxxx) so visitors can order as a guest. Server-only env. */
const DEMO_MENU_URL = process.env.DEMO_MENU_URL || null;

const KM_DIGITS = ["១", "២", "៣", "៤", "៥", "៦"];

const call = (phone: string) => `tel:${phone.replace(/\s/g, "")}`;

export default async function Home({ searchParams }: PageProps<"/">) {
  const lang: HomeLang = (await searchParams).lang === "en" ? "en" : "km";
  const tx = HOME_TEXT[lang];
  const { plans, trialDays } = await getPlans();
  const km = lang === "km";
  const num = (i: number) => (km ? KM_DIGITS[i] : String(i + 1));
  /* Khmer needs taller lines for stacked letters. */
  const display = km ? "leading-[1.45]" : "leading-[1.12] tracking-tight";
  const heading = `text-2xl font-bold sm:text-[2rem] ${km ? "leading-[1.5]" : "leading-tight tracking-tight"}`;

  return (
    <div lang={lang} className="palette-roumdoul flex min-h-dvh flex-col bg-[var(--bg)] text-[var(--fg)]">
      {/* Light first on this page, whatever the phone is set to; the footer button still switches. */}
      <script dangerouslySetInnerHTML={{ __html: LIGHT_FIRST_SCRIPT }} />

      <header className="sticky top-0 z-30 border-b border-[var(--line)] bg-[var(--bg)]/95 backdrop-blur">
        <div className="mx-auto flex h-16 w-full max-w-[1160px] items-center gap-6 px-4 sm:px-6">
          <Link href={km ? "/" : "/?lang=en"} className="flex shrink-0 items-center gap-2">
            <Image src={logo} alt="" className="h-8 w-auto" sizes="36px" priority />
            <span className="text-lg font-bold text-[var(--rose-strong)]">តុ Roumdoul</span>
          </Link>
          <nav className="hidden items-center gap-6 text-[15px] text-[var(--muted)] lg:flex">
            <a href="#problems" className="hover:text-[var(--fg)]">{tx.nav.problems}</a>
            <a href="#start" className="hover:text-[var(--fg)]">{tx.nav.how}</a>
            <a href="#pricing" className="hover:text-[var(--fg)]">{tx.nav.pricing}</a>
            <a href="#faq" className="hover:text-[var(--fg)]">{tx.nav.faq}</a>
          </nav>
          <div className="ml-auto flex items-center gap-4 text-[15px]">
            <Link href={km ? "/?lang=en" : "/"} hrefLang={km ? "en" : "km"} className="font-semibold text-[var(--brand)] underline-offset-4 hover:underline">
              {tx.otherLanguage}
            </Link>
            {/* Plain link: staff screens follow their own theme, so leave this page fully. */}
            <a href="/staff" className="hidden text-[var(--muted)] hover:text-[var(--fg)] md:inline">
              {tx.nav.staff}
            </a>
            <a href={SIGNUP} className={buttonClass("brand", "sm", "hidden sm:inline-flex")}>
              {tx.trial}
            </a>
          </div>
        </div>
      </header>

      <main className="flex-1">
        {/* Hero: the promise, one action, and why trying costs nothing */}
        <section className="mx-auto grid w-full max-w-[1160px] gap-12 px-4 pt-12 pb-14 sm:px-6 lg:grid-cols-[1.15fr_1fr] lg:items-center lg:gap-8 lg:pt-16 lg:pb-20">
          <div className="flex flex-col items-start gap-6">
            <p className="text-[15px] font-semibold text-[var(--rose-strong)]">{tx.hero.kicker}</p>
            <h1 className={`text-[2rem] font-bold sm:text-5xl ${display}`}>{tx.hero.title}</h1>
            <p className="max-w-[52ch] text-lg leading-relaxed text-[var(--muted)]">{tx.hero.text}</p>
            <div className="flex w-full flex-col gap-3 pt-1 sm:w-auto sm:flex-row sm:items-center">
              <a href={SIGNUP} className={buttonClass("brand", "lg", "w-full sm:w-auto")}>
                {tx.trialDays(trialDays)}
                <ArrowRight className="size-[18px]" aria-hidden />
              </a>
              {DEMO_MENU_URL ? (
                <a href={DEMO_MENU_URL} target="_blank" rel="noopener" className={buttonClass("neutral", "lg", "w-full sm:w-auto")}>
                  {tx.hero.demo}
                </a>
              ) : (
                <a href={call(PHONES[0])} className={buttonClass("neutral", "lg", "w-full sm:w-auto")}>
                  <Phone className="size-[18px] text-[var(--brand)]" aria-hidden />
                  {PHONES[0]}
                </a>
              )}
            </div>
            <ul className="flex flex-wrap gap-x-5 gap-y-2 text-[15px]">
              {tx.hero.promises.map((text) => (
                <li key={text} className="flex items-center gap-1.5">
                  <Check className="size-4 text-[var(--brand)]" strokeWidth={2.8} aria-hidden />
                  {text}
                </li>
              ))}
            </ul>
            <p className="border-l-2 border-[var(--accent)] pl-3 text-sm text-[var(--muted)]">{tx.hero.guest}</p>
          </div>
          <HeroPicture lang={lang} />
        </section>

        {/* What it fits: local facts, not fake logos */}
        <div className="border-y border-[var(--line)] bg-[var(--surface)]">
          <ul className="mx-auto flex w-full max-w-[1160px] flex-wrap justify-center gap-x-8 gap-y-2 px-4 py-4 text-sm font-semibold text-[var(--muted)] sm:px-6 md:justify-between">
            {tx.strip.map((text) => (
              <li key={text}>{text}</li>
            ))}
          </ul>
        </div>

        {/* Pain, then the fix */}
        <section id="problems" className="scroll-mt-16">
          <div className="mx-auto w-full max-w-[1160px] px-4 py-16 sm:px-6 lg:py-24">
            <h2 className={`max-w-3xl ${heading}`}>{tx.problems.title}</h2>
            <p className="mt-3 max-w-2xl text-lg text-[var(--muted)]">{tx.problems.text}</p>
            <div className="mt-10 overflow-hidden rounded-xl border border-[var(--line)] bg-[var(--surface)]">
              <div className="hidden grid-cols-2 border-b border-[var(--line)] text-sm font-bold md:grid">
                <span className="px-6 py-3 text-[var(--muted)]">{tx.problems.before}</span>
                <span className="border-l border-[var(--line)] bg-[var(--brand-soft)] px-6 py-3 text-[var(--brand-strong)]">{tx.problems.after}</span>
              </div>
              <ul className="divide-y divide-[var(--line)]">
                {tx.problems.items.map(([before, after]) => (
                  <li key={before} className="grid md:grid-cols-2">
                    <p className="flex gap-3 px-6 pt-5 pb-2 text-[var(--muted)] md:py-5">
                      <X className="mt-1 size-4 shrink-0 text-[var(--danger)]" strokeWidth={2.6} aria-hidden />
                      {before}
                    </p>
                    <p className="flex gap-3 px-6 pt-1 pb-5 font-medium md:border-l md:border-[var(--line)] md:bg-[var(--brand-soft)]/40 md:py-5">
                      <Check className="mt-1 size-4 shrink-0 text-[var(--brand)]" strokeWidth={2.8} aria-hidden />
                      {after}
                    </p>
                  </li>
                ))}
              </ul>
            </div>
          </div>
        </section>

        {/* Selling more: the reason an owner pays */}
        <section className="border-t border-[var(--line)] bg-[var(--rose-soft)]">
          <div className="mx-auto w-full max-w-[1160px] px-4 py-16 sm:px-6 lg:py-24">
            <h2 className={`max-w-3xl ${heading}`}>{tx.grow.title}</h2>
            <p className="mt-3 max-w-2xl text-lg text-[var(--muted)]">{tx.grow.text}</p>
            <div className="mt-10 grid gap-x-10 gap-y-10 md:grid-cols-3">
              {tx.grow.items.map(([title, text], i) => (
                <div key={title} className="flex flex-col gap-3 border-t-2 border-[var(--rose-strong)] pt-5">
                  <span className="text-sm font-bold text-[var(--rose-strong)]">{num(i)}</span>
                  <h3 className={`text-xl font-bold ${km ? "leading-[1.5]" : ""}`}>{title}</h3>
                  <p className="leading-relaxed">{text}</p>
                </div>
              ))}
            </div>
          </div>
        </section>

        {/* Getting started: it's quick */}
        <section id="start" className="scroll-mt-16 border-t border-[var(--line)]">
          <div className="mx-auto grid w-full max-w-[1160px] gap-10 px-4 py-16 sm:px-6 lg:grid-cols-[1fr_1.6fr] lg:py-24">
            <div>
              <h2 className={heading}>{tx.start.title}</h2>
              <p className="mt-3 text-lg text-[var(--muted)]">{tx.start.text}</p>
              <a href={SIGNUP} className={buttonClass("brand", "lg", "mt-7")}>
                {tx.trialDays(trialDays)}
                <ArrowRight className="size-[18px]" aria-hidden />
              </a>
            </div>
            <ol className="flex flex-col">
              {tx.start.steps.map(([title, text], i) => (
                <li key={title} className="grid grid-cols-[3.5rem_1fr] gap-4 border-b border-[var(--line)] py-6 first:pt-0">
                  <span className="grid size-12 place-items-center rounded-full bg-[var(--fg)] text-xl font-bold text-[var(--bg)]">{num(i)}</span>
                  <div className="flex flex-col gap-1">
                    <h3 className="text-lg font-bold">{title}</h3>
                    <p className="leading-relaxed text-[var(--muted)]">{text}</p>
                  </div>
                </li>
              ))}
            </ol>
          </div>
        </section>

        {/* Everything in the box */}
        <section className="border-t border-[var(--line)] bg-[var(--surface)]">
          <div className="mx-auto grid w-full max-w-[1160px] gap-10 px-4 py-16 sm:px-6 lg:grid-cols-[1fr_2fr] lg:py-24">
            <div>
              <h2 className={heading}>{tx.features.title}</h2>
              <p className="mt-3 text-[var(--muted)]">{tx.features.text}</p>
            </div>
            <dl className="grid gap-x-10 sm:grid-cols-2">
              {tx.features.items.map(([title, text]) => (
                <div key={title} className="flex flex-col gap-1 border-t border-[var(--line)] py-5">
                  <dt className="font-bold">{title}</dt>
                  <dd className="leading-relaxed text-[var(--muted)]">{text}</dd>
                </div>
              ))}
            </dl>
          </div>
        </section>

        {/* Pricing */}
        <section id="pricing" className="scroll-mt-16 border-t border-[var(--line)]">
          <div className="mx-auto w-full max-w-[1160px] px-4 py-16 sm:px-6 lg:py-24">
            <div className="flex flex-col justify-between gap-4 md:flex-row md:items-end">
              <div>
                <h2 className={heading}>{tx.pricing.title}</h2>
                <p className="mt-3 max-w-2xl text-lg text-[var(--muted)]">{tx.pricing.text}</p>
              </div>
              <p className="flex items-center gap-2 font-semibold text-[var(--brand-strong)]">
                <Check className="size-5" strokeWidth={2.8} aria-hidden />
                {tx.trialDays(trialDays)} · {tx.hero.promises[0]}
              </p>
            </div>
            <div className="mt-10">
              <Pricing plans={plans} phone={PHONES[0]} signupUrl={SIGNUP} lang={lang} />
            </div>
          </div>
        </section>

        {/* Objections, answered */}
        <section id="faq" className="scroll-mt-16 border-t border-[var(--line)] bg-[var(--surface)]">
          <div className="mx-auto grid w-full max-w-[1160px] gap-10 px-4 py-16 sm:px-6 lg:grid-cols-[1fr_2fr] lg:py-24">
            <h2 className={heading}>{tx.faq.title}</h2>
            <div className="border-b border-[var(--line)]">
              {tx.faq.items.map(([q, a]) => (
                <details key={q} className="group border-t border-[var(--line)]">
                  <summary className="flex cursor-pointer list-none items-center justify-between gap-4 py-5 text-lg font-semibold [&::-webkit-details-marker]:hidden">
                    {q}
                    <ChevronDown className="size-5 shrink-0 text-[var(--muted)] transition group-open:rotate-180" aria-hidden />
                  </summary>
                  <p className="-mt-1 max-w-[60ch] pb-5 leading-relaxed text-[var(--muted)]">{a}</p>
                </details>
              ))}
            </div>
          </div>
        </section>

        {/* Last push */}
        <section className="bg-[var(--fg)] text-[var(--bg)]">
          <div className="mx-auto flex w-full max-w-[1160px] flex-col gap-8 px-4 py-16 sm:px-6 lg:flex-row lg:items-center lg:justify-between lg:py-20">
            <div className="max-w-2xl">
              <h2 className={heading}>{tx.close.title}</h2>
              <p className="mt-3 text-lg opacity-75">{tx.close.text}</p>
            </div>
            <div className="flex flex-col gap-4 lg:items-end">
              <a href={SIGNUP} className={buttonClass("accent", "lg", "self-start lg:self-end")}>
                {tx.trialDays(trialDays)}
                <ArrowRight className="size-[18px]" aria-hidden />
              </a>
              <p className="flex flex-wrap items-center gap-x-4 gap-y-1 text-[15px]">
                <span className="opacity-70">{tx.close.call}</span>
                {PHONES.map((phone) => (
                  <a key={phone} href={call(phone)} className="inline-flex items-center gap-1.5 font-semibold underline-offset-4 hover:underline">
                    <Phone className="size-4" aria-hidden />
                    {phone}
                  </a>
                ))}
              </p>
            </div>
          </div>
        </section>
      </main>

      <SiteFooter />
    </div>
  );
}

/* The guest's phone menu and the printed receipt, drawn. Not real data. */
function HeroPicture({ lang }: { lang: HomeLang }) {
  const km = lang === "km";
  const items: [string, string, string][] = [
    [km ? "កាហ្វេទឹកដោះគោទឹកកក" : "Iced latte", "$2.50", "var(--accent-soft)"],
    [km ? "បាយឆាសាច់ជ្រូក" : "Pork fried rice", "$3.75", "var(--rose-soft)"],
    [km ? "តែក្រូចឆ្មា" : "Lemon tea", "$1.50", "var(--brand-soft)"],
  ];
  return (
    <div className="relative mx-auto flex w-full max-w-[30rem] items-start justify-center pb-6" aria-hidden>
      {/* Phone */}
      <div className="relative z-10 w-[15.5rem] shrink-0 rounded-[2.2rem] border-[7px] border-[var(--fg)] bg-[var(--bg)] shadow-[0_20px_40px_-20px_rgb(0_0_0/0.35)]">
        <div className="overflow-hidden rounded-[1.7rem]">
          <div className="bg-[var(--brand)] px-4 pt-6 pb-4 text-[var(--surface)]">
            <p className="text-[11px] opacity-80">{km ? "តុ T3" : "Table T3"}</p>
            <p className="text-base font-bold">Demo Café</p>
          </div>
          <div className="flex gap-1.5 px-3 pt-3 text-[11px] font-semibold">
            <span className="rounded-full bg-[var(--fg)] px-2.5 py-1 text-[var(--bg)]">{km ? "កាហ្វេ" : "Coffee"}</span>
            <span className="rounded-full bg-[var(--chip)] px-2.5 py-1">{km ? "តែ" : "Tea"}</span>
            <span className="rounded-full bg-[var(--chip)] px-2.5 py-1">{km ? "ម្ហូប" : "Food"}</span>
          </div>
          <ul className="flex flex-col gap-2 p-3">
            {items.map(([name, cost, tint]) => (
              <li key={name} className="flex items-center gap-2.5 rounded-xl bg-[var(--surface)] p-2">
                <span className="size-10 shrink-0 rounded-lg" style={{ background: tint }} />
                <span className="flex min-w-0 flex-1 flex-col">
                  <span className="truncate text-[12px] font-semibold">{name}</span>
                  <span className="text-[12px] text-[var(--muted)]">{cost}</span>
                </span>
                <span className="grid size-6 place-items-center rounded-full bg-[var(--brand)] text-[var(--surface)]">
                  <Plus className="size-3.5" strokeWidth={3} />
                </span>
              </li>
            ))}
          </ul>
          <div className="mx-3 mb-4 flex items-center justify-between rounded-xl bg-[var(--brand)] px-3 py-2.5 text-[12px] font-bold text-[var(--surface)]">
            <span>{km ? "ផ្ញើការកុម្ម៉ង់ · 3" : "Send order · 3"}</span>
            <span>$7.75</span>
          </div>
        </div>
      </div>

      {/* Receipt, tucked behind on the right */}
      <div className="mt-16 -ml-10 hidden w-[13.5rem] shrink-0 drop-shadow-[0_8px_18px_rgb(0_0_0/0.12)] sm:block">
        <div className="receipt-paper bg-[var(--surface)] px-4 pt-4 pb-6 pl-12 text-[11px]">
          <p className="text-center text-[13px] font-bold">Demo Café</p>
          <div className="my-2 flex justify-between border-y border-dashed border-[var(--line)] py-1.5">
            <span>T3</span>
            <span className="tabular-nums">12:41</span>
          </div>
          <ul className="flex flex-col gap-1">
            {items.map(([name, cost]) => (
              <li key={name} className="flex justify-between gap-2">
                <span className="truncate">{name}</span>
                <span className="tabular-nums">{cost}</span>
              </li>
            ))}
          </ul>
          <div className="mt-2 border-t border-dashed border-[var(--line)] pt-2">
            <p className="flex justify-between text-[13px] font-bold">
              <span>{km ? "សរុប" : "Total"}</span>
              <span className="tabular-nums">$7.75</span>
            </p>
            <p className="flex justify-between text-[var(--muted)]">
              <span>{km ? "រៀល" : "Riel"}</span>
              <span className="tabular-nums">31,000៛</span>
            </p>
          </div>
          <div className="mt-3 flex flex-col items-center gap-0.5">
            <FakeQr />
            <span className="text-[10px] font-semibold">KHQR</span>
          </div>
        </div>
      </div>
    </div>
  );
}

/* A QR-looking square (not scannable): three corner finders and a fixed pattern. */
function FakeQr() {
  const n = 21;
  const cells: [number, number][] = [];
  const finder = (x: number, y: number) => (x < 8 && y < 8) || (x > n - 9 && y < 8) || (x < 8 && y > n - 9);
  for (let y = 0; y < n; y++) {
    for (let x = 0; x < n; x++) {
      if (!finder(x, y) && (x * 7 + y * 13 + x * y * 3) % 5 < 2) cells.push([x, y]);
    }
  }
  const corner = (x: number, y: number) => (
    <g key={`${x}-${y}`}>
      <rect x={x} y={y} width={7} height={7} fill="currentColor" />
      <rect x={x + 1} y={y + 1} width={5} height={5} fill="var(--surface)" />
      <rect x={x + 2} y={y + 2} width={3} height={3} fill="currentColor" />
    </g>
  );
  return (
    <svg viewBox={`0 0 ${n} ${n}`} className="size-16 text-[var(--fg)]" shapeRendering="crispEdges">
      {cells.map(([x, y]) => (
        <rect key={`${x}.${y}`} x={x} y={y} width={1} height={1} fill="currentColor" />
      ))}
      {corner(0, 0)}
      {corner(n - 7, 0)}
      {corner(0, n - 7)}
    </svg>
  );
}
