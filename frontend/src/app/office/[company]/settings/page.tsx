"use client";

import { Banknote, BellRing, Check, Image as ImageIcon, Languages, Settings, Store } from "lucide-react";
import { useState } from "react";
import { useOffice, useOfficeData } from "@/components/office/context";
import { CheckList, ImageField, SelectField, Switch, TextField, useForm } from "@/components/office/form";
import { Card, LoadError, Locked, PageHeader, Skeleton } from "@/components/office/kit";
import { Alert, Button, Tabs } from "@/components/ui";
import { bpToPercent, officeUpload, percentToBp, type Lang } from "@/lib/office";

type Settings = {
  name: string;
  phone: string | null;
  email: string | null;
  contact_telegram: string | null;
  tagline: string | null;
  google_review_url: string | null;
  main_language: Lang;
  more_languages: Lang[];
  language_options: Record<Lang, string>;
  logo_url: string | null;
  cover_url: string | null;
  khqr_url: string | null;
  currency: "USD" | "KHR";
  khr_per_usd: number;
  vat_bp: number;
  service_charge_bp: number;
  prices_include_vat: boolean;
  telegram_chat_id: string | null;
  stock_warn_days: number;
  stock_notice_days: number;
};

export default function SettingsPage() {
  const { ctx } = useOffice();
  const { data, error, reload } = useOfficeData<Settings>(ctx.is_owner ? "settings" : null);

  if (!ctx.is_owner) {
    return (
      <>
        <PageHeader icon={Settings} title="Restaurant settings" />
        <Alert tone="warn">Only the restaurant owner can change these settings.</Alert>
      </>
    );
  }

  return (
    <>
      <PageHeader icon={Settings} title="Restaurant settings" description="Your restaurant's name, pictures, menu languages, money and alerts." />
      {error && !data && <LoadError error={error} onRetry={reload} />}
      {data ? <SettingsForm data={data} onSaved={reload} /> : !error && <Skeleton className="h-[480px]" />}
    </>
  );
}

type TabKey = "profile" | "languages" | "pictures" | "money" | "alerts";
const TAB_OF: Record<string, TabKey> = {
  main_language: "languages",
  more_languages: "languages",
  logo: "pictures",
  cover: "pictures",
  khqr: "pictures",
  currency: "money",
  khr_per_usd: "money",
  vat_bp: "money",
  service_charge_bp: "money",
  telegram_chat_id: "alerts",
  stock_warn_days: "alerts",
  stock_notice_days: "alerts",
};

function SettingsForm({ data, onSaved }: { data: Settings; onSaved: () => void }) {
  const { slug, notify, refresh, allowed } = useOffice();
  const [tab, setTab] = useState<TabKey>("profile");
  const [logo, setLogo] = useState<File | null | undefined>(undefined);
  const [cover, setCover] = useState<File | null | undefined>(undefined);
  const [khqr, setKhqr] = useState<File | null | undefined>(undefined);
  const form = useForm({
    name: data.name,
    phone: data.phone ?? "",
    email: data.email ?? "",
    contact_telegram: data.contact_telegram ?? "",
    tagline: data.tagline ?? "",
    google_review_url: data.google_review_url ?? "",
    main_language: data.main_language,
    more_languages: data.more_languages as string[],
    currency: data.currency,
    khr_per_usd: String(data.khr_per_usd),
    vat: bpToPercent(data.vat_bp),
    service: bpToPercent(data.service_charge_bp),
    prices_include_vat: data.prices_include_vat,
    telegram_chat_id: data.telegram_chat_id ?? "",
    stock_warn_days: String(data.stock_warn_days),
    stock_notice_days: String(data.stock_notice_days),
  });
  const v = form.values;
  const bad = new Set(Object.keys(form.errors).map((k) => TAB_OF[k.split(".")[0]] ?? "profile"));
  const langOptions = Object.entries(data.language_options).map(([value, label]) => ({ value, label }));

  const save = () =>
    form.submit(async () => {
      try {
        await officeUpload(
          `c/${slug}/settings`,
          {
            ...v,
            vat_bp: percentToBp(v.vat),
            service_charge_bp: percentToBp(v.service),
            khr_per_usd: Number(v.khr_per_usd),
            stock_warn_days: Number(v.stock_warn_days),
            stock_notice_days: Number(v.stock_notice_days),
          },
          { logo, cover, khqr },
        );
      } catch (e) {
        const first = Object.keys((e as { fields?: Record<string, string> }).fields ?? {})[0];
        if (first) setTab(TAB_OF[first.split(".")[0]] ?? "profile");
        throw e;
      }
      notify("Restaurant settings saved.");
      setLogo(undefined);
      setCover(undefined);
      setKhqr(undefined);
      onSaved();
      void refresh();
    });

  return (
    <form
      className="flex flex-col gap-5"
      onSubmit={(e) => {
        e.preventDefault();
        void save();
      }}
    >
      <Tabs
        label="Settings"
        value={tab}
        onChange={setTab}
        tabs={(
          [
            { key: "profile", label: "Profile", icon: Store },
            { key: "languages", label: "Menu languages", icon: Languages },
            { key: "pictures", label: "Pictures", icon: ImageIcon },
            { key: "money", label: "Money & tax", icon: Banknote },
            { key: "alerts", label: "Alerts", icon: BellRing },
          ] as const
        ).map((t) => ({ ...t, dot: bad.has(t.key) ? "bg-[var(--danger)]" : undefined }))}
      />
      {form.error && <Alert>{form.error}</Alert>}
      <Card>
        {tab === "profile" && (
          <div className="grid gap-4 md:grid-cols-2">
            <TextField label="Restaurant name" required maxLength={120} value={v.name} onChange={(x) => form.set("name", x)} error={form.errors.name} />
            <TextField label="Phone" type="tel" maxLength={30} value={v.phone} onChange={(x) => form.set("phone", x)} error={form.errors.phone} />
            <TextField label="Your Telegram" placeholder="@username or phone" maxLength={64} hint="So the Roumdoul team can reach you about your plan and payments." value={v.contact_telegram} onChange={(x) => form.set("contact_telegram", x)} />
            <TextField label="Email" type="email" maxLength={255} value={v.email} onChange={(x) => form.set("email", x)} error={form.errors.email} />
            <TextField label="Short description" placeholder="e.g. Coffee & brunch in BKK1" maxLength={120} value={v.tagline} onChange={(x) => form.set("tagline", x)} wrapClass="md:col-span-2" />
            <div className="flex flex-col gap-3 md:col-span-2">
              <Locked feature="feedback" />
              <TextField
                label="Google review link"
                type="url"
                maxLength={500}
                placeholder="https://g.page/r/.../review"
                disabled={!allowed("feedback")}
                hint='Happy guests (4–5 stars) are asked to review you on Google. In Google Business Profile, tap "Ask for reviews" and copy the link.'
                value={v.google_review_url}
                onChange={(x) => form.set("google_review_url", x)}
                error={form.errors.google_review_url}
              />
            </div>
          </div>
        )}
        {tab === "languages" && (
          <div className="grid gap-5 md:grid-cols-2">
            <SelectField label="Main language" value={v.main_language} onChange={(x) => form.set("main_language", x as Lang)} options={langOptions} hint="Every menu name needs this one. Guests see it when a name has no translation." error={form.errors.main_language} />
            <CheckList label="Also write the menu in" options={langOptions.map((o) => ({ ...o, disabled: o.value === v.main_language }))} value={v.more_languages} onChange={(x) => form.set("more_languages", x.map(String))} columns={3} toggleAll={false} hint="Guests pick their language on the menu. Each name gets an extra box for these." />
          </div>
        )}
        {tab === "pictures" && (
          <div className="grid gap-5 md:grid-cols-3">
            <ImageField label="Logo" hint="Shown at the top of your customer menu." url={data.logo_url} file={logo} onChange={setLogo} error={form.errors.logo} />
            <ImageField label="Cover photo" hint="A wide photo of your shop or food, shown behind your name on the menu." url={data.cover_url} file={cover} onChange={setCover} aspect="aspect-[16/10]" maxMb={4} error={form.errors.cover} />
            <ImageField label="KHQR code (picture)" hint="The KHQR your bank gave the shop. It is printed on bills so customers can scan and pay." url={data.khqr_url} file={khqr} onChange={setKhqr} error={form.errors.khqr} />
          </div>
        )}
        {tab === "money" && (
          <div className="grid gap-4 md:grid-cols-2">
            <p className="text-sm text-[var(--muted)] md:col-span-2">Prices on the menu are entered in this currency. Riel amounts are shown next to dollar totals.</p>
            <SelectField label="Currency" value={v.currency} onChange={(x) => form.set("currency", x as "USD" | "KHR")} options={[{ value: "USD", label: "US Dollar ($)" }, { value: "KHR", label: "Khmer Riel (៛)" }]} hint="Changing this does not convert existing prices." />
            <TextField label="Exchange rate (៛ per $1)" type="number" min={1000} max={10000} value={v.khr_per_usd} onChange={(x) => form.set("khr_per_usd", x)} error={form.errors.khr_per_usd} />
            <TextField label="VAT" inputMode="decimal" suffix="%" value={v.vat} onChange={(x) => form.set("vat", x)} error={form.errors.vat_bp} />
            <TextField label="Service charge" inputMode="decimal" suffix="%" value={v.service} onChange={(x) => form.set("service", x)} error={form.errors.service_charge_bp} />
            <div className="md:col-span-2">
              <Switch label="Menu prices already include VAT" checked={v.prices_include_vat} onChange={(x) => form.set("prices_include_vat", x)} />
            </div>
          </div>
        )}
        {tab === "alerts" && (
          <div className="flex flex-col gap-6">
            <section className="flex flex-col gap-3">
              <h3 className="font-bold">Telegram</h3>
              <Locked feature="telegram" />
              <TextField label="Telegram chat ID" maxLength={64} disabled={!allowed("telegram")} hint="Where new orders, unhappy ratings and the day-end sales summary are sent." value={v.telegram_chat_id} onChange={(x) => form.set("telegram_chat_id", x)} wrapClass="md:max-w-md" />
            </section>
            <section className="flex flex-col gap-3">
              <h3 className="font-bold">Stock alerts</h3>
              <p className="text-sm text-[var(--muted)]">High = expired or out of stock. Medium and Low warn before a use-by date.</p>
              <Locked feature="inventory" />
              <div className="grid gap-4 md:max-w-xl md:grid-cols-2">
                <TextField label='"Medium" when it expires within' type="number" min={1} max={60} suffix="days" disabled={!allowed("inventory")} value={v.stock_warn_days} onChange={(x) => form.set("stock_warn_days", x)} error={form.errors.stock_warn_days} />
                <TextField label='"Low" when it expires within' type="number" min={1} max={90} suffix="days" disabled={!allowed("inventory")} value={v.stock_notice_days} onChange={(x) => form.set("stock_notice_days", x)} error={form.errors.stock_notice_days} />
              </div>
            </section>
          </div>
        )}
      </Card>
      <div className="sticky bottom-4 z-10 flex justify-end">
        <Button type="submit" size="lg" icon={Check} loading={form.busy} className="shadow-float">
          Save settings
        </Button>
      </div>
    </form>
  );
}
