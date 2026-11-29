"use client";

/* Price columns on the start page. Plans and prices come from /admin > Plans, feature names from /admin > Plan features, "Coming soon" from the code (backend App\Enums\Feature::isBuilt()). */

import { useState } from "react";
import { ArrowRight, Check, Clock, Phone } from "lucide-react";
import type { Plan } from "@/lib/types";
import { buttonClass } from "../ui";
import type { HomeLang } from "./home-text";

/** $19 for whole dollars, $19.50 otherwise; riel as 75,000៛. */
function price(minor: number, currency: string) {
  if (currency === "KHR") return `${minor.toLocaleString("en-US")}៛`;
  const dollars = minor / 100;
  return `$${Number.isInteger(dollars) ? dollars : dollars.toFixed(2)}`;
}

const WORDS = {
  km: {
    period: "រយៈពេលបង់ប្រាក់",
    monthly: "ប្រចាំខែ",
    yearly: "ប្រចាំឆ្នាំ",
    save: (n: number) => `សន្សំ ${n}%`,
    perMonth: "/ ខែ",
    perYear: "/ ឆ្នាំ",
    aboutMonth: (p: string) => `ប្រហែល ${p} ក្នុងមួយខែ`,
    trial: "សាកល្បងឥតគិតថ្លៃ",
    popular: "ហាងភាគច្រើនជ្រើសរើស",
    unlimited: (what: string) => `${what}មិនកំណត់`,
    count: (n: number, what: string) => `${n} ${what}`,
    branches: "សាខា",
    tables: "តុ",
    staff: "គណនីបុគ្គលិក",
    screens: "ម៉ឺនុយ QR អេក្រង់ផ្ទះបាយ អ្នករត់តុ និងគិតលុយ",
    soon: "ឆាប់ៗនេះ",
    from: "ចាប់ពី",
    perOrder: "/ ការកុម្ម៉ង់",
    noMonthly: "មិនបង់ប្រចាំខែ។ បង់តែពេលភ្ញៀវកុម្ម៉ង់។",
    call: "ហៅមកយើង",
    noPlans: "ហៅមកយើង ដើម្បីដឹងតម្លៃថ្ងៃនេះ។ យើងនឹងរកគម្រោងដែលសមនឹងហាងរបស់អ្នក។",
  },
  en: {
    period: "Billing period",
    monthly: "Monthly",
    yearly: "Yearly",
    save: (n: number) => `Save ${n}%`,
    perMonth: "/ month",
    perYear: "/ year",
    aboutMonth: (p: string) => `About ${p} a month`,
    trial: "Start free trial",
    popular: "What most shops pick",
    unlimited: (what: string) => `Unlimited ${what}`,
    count: (n: number, what: string) => `${n} ${what}`,
    branches: "branches",
    tables: "tables",
    staff: "staff accounts",
    screens: "QR menu, kitchen, waiter and cashier screens",
    soon: "Coming soon",
    from: "From",
    perOrder: "/ order",
    noMonthly: "No monthly fee. Pay only when guests order.",
    call: "Call us",
    noPlans: "Call us for today's prices. We'll find the right plan for your shop.",
  },
};

export default function Pricing({
  plans: all,
  phone,
  signupUrl,
  lang = "km",
}: {
  plans: Plan[];
  phone: string;
  signupUrl: string;
  lang?: HomeLang;
}) {
  const [yearly, setYearly] = useState(false);
  const w = WORDS[lang];
  const call = `tel:${phone.replace(/\s/g, "")}`;
  const plans = all.filter((p) => p.price_per_order === null);
  const perOrder = all.filter((p) => p.price_per_order !== null);
  const limit = (value: number | null, what: string) => (value === null ? w.unlimited(what) : w.count(value, what));

  // Best saving across plans, shown on the "Yearly" switch.
  const saving = Math.max(
    0,
    ...plans
      .filter((p) => p.price_monthly > 0 && p.price_yearly > 0)
      .map((p) => Math.round((1 - p.price_yearly / (p.price_monthly * 12)) * 100)),
  );

  if (all.length === 0) {
    return (
      <div className="flex max-w-xl flex-col items-start gap-4 border-l-2 border-[var(--brand)] pl-5">
        <p className="text-[var(--muted)]">{w.noPlans}</p>
        <a href={call} className={buttonClass("brand", "lg")}>
          <Phone className="size-[18px]" aria-hidden />
          {phone}
        </a>
      </div>
    );
  }

  // The middle plan of an odd list is the one we recommend.
  const featured = plans.length >= 3 && plans.length % 2 === 1 ? Math.floor(plans.length / 2) : -1;

  return (
    <div className="flex flex-col gap-8">
      {plans.length > 0 && (
        <div role="radiogroup" aria-label={w.period} className="flex items-center gap-1 self-start rounded-lg bg-[var(--chip)] p-1">
          {[false, true].map((isYearly) => (
            <button
              key={String(isYearly)}
              type="button"
              role="radio"
              aria-checked={yearly === isYearly}
              onClick={() => setYearly(isYearly)}
              className={`flex h-9 items-center gap-2 rounded-md px-4 text-sm font-semibold transition ${
                yearly === isYearly ? "bg-[var(--surface)] text-[var(--fg)] shadow-soft" : "text-[var(--muted)] hover:text-[var(--fg)]"
              }`}
            >
              {isYearly ? w.yearly : w.monthly}
              {isYearly && saving > 0 && <span className="text-xs text-[var(--brand)]">{w.save(saving)}</span>}
            </button>
          ))}
        </div>
      )}

      {plans.length > 0 && (
        <div
          className={`grid overflow-hidden rounded-xl border border-[var(--line)] bg-[var(--surface)] max-md:divide-y md:divide-x divide-[var(--line)] ${
            plans.length === 1 ? "max-w-sm" : plans.length === 2 ? "max-w-3xl md:grid-cols-2" : plans.length === 3 ? "md:grid-cols-3" : "md:grid-cols-2 lg:grid-cols-4"
          }`}
        >
          {plans.map((plan, i) => {
            const isFeatured = i === featured;
            const amount = yearly ? plan.price_yearly : plan.price_monthly;
            return (
              <article
                key={plan.code}
                className={`flex flex-col gap-5 p-6 ${isFeatured ? "border-t-4 border-t-[var(--brand)] bg-[var(--brand-soft)]/40" : "border-t-4 border-t-transparent"}`}
              >
                <div className="flex flex-col gap-1">
                  <h3 className="text-xl font-bold">{plan.name}</h3>
                  {isFeatured && <p className="text-sm font-semibold text-[var(--brand)]">{w.popular}</p>}
                  {plan.description && <p className="text-sm text-[var(--muted)]">{plan.description}</p>}
                </div>

                <div>
                  <p className="flex items-baseline gap-1.5">
                    <span className="text-4xl font-bold tabular-nums">{price(amount, plan.currency)}</span>
                    <span className="text-[var(--muted)]">{yearly ? w.perYear : w.perMonth}</span>
                  </p>
                  <p className="h-5 text-sm text-[var(--muted)]">
                    {yearly && plan.price_yearly > 0 ? w.aboutMonth(price(Math.round(plan.price_yearly / 12), plan.currency)) : " "}
                  </p>
                </div>

                <a href={signupUrl} className={buttonClass(isFeatured ? "brand" : "neutral", "md", "w-full")}>
                  {w.trial}
                  <ArrowRight className="size-4" aria-hidden />
                </a>

                <ul className="flex flex-col gap-2.5 border-t border-[var(--line)] pt-5 text-[15px]">
                  {[limit(plan.max_branches, w.branches), limit(plan.max_tables, w.tables), limit(plan.max_staff, w.staff), w.screens].map((text) => (
                    <li key={text} className="flex gap-2.5">
                      <Check className="mt-1 size-4 shrink-0 text-[var(--brand)]" strokeWidth={2.6} aria-hidden />
                      {text}
                    </li>
                  ))}
                  {plan.features.map((feature) => (
                    <li key={feature.key} className={`flex gap-2.5 ${feature.coming_soon ? "text-[var(--muted)]" : ""}`}>
                      {feature.coming_soon ? (
                        <Clock className="mt-1 size-4 shrink-0" strokeWidth={2.2} aria-hidden />
                      ) : (
                        <Check className="mt-1 size-4 shrink-0 text-[var(--brand)]" strokeWidth={2.6} aria-hidden />
                      )}
                      <span>
                        {feature.name}
                        {feature.coming_soon && <span className="ml-1.5 text-xs whitespace-nowrap">({w.soon})</span>}
                      </span>
                    </li>
                  ))}
                </ul>
              </article>
            );
          })}
        </div>
      )}

      {/* Pay-per-order plans: only the starting price, on purpose (details on the phone). */}
      {perOrder.map((plan) => (
        <article
          key={plan.code}
          className="flex flex-col gap-4 rounded-xl border border-[var(--line)] bg-[var(--surface)] p-6 md:flex-row md:items-center md:gap-8"
        >
          <div className="flex flex-1 flex-col gap-1">
            <h3 className="text-xl font-bold">{plan.name}</h3>
            <p className="text-[var(--muted)]">{plan.description ?? w.noMonthly}</p>
          </div>
          <p className="flex items-baseline gap-1.5">
            <span className="text-sm text-[var(--muted)]">{w.from}</span>
            <span className="text-3xl font-bold tabular-nums">{price(plan.price_per_order ?? 0, plan.currency)}</span>
            <span className="text-[var(--muted)]">{w.perOrder}</span>
          </p>
          <a href={call} className={buttonClass("neutral", "md")}>
            <Phone className="size-4" aria-hidden />
            {w.call}
          </a>
        </article>
      ))}
    </div>
  );
}
