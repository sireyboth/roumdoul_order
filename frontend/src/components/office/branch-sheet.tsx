"use client";

import { MapPin, Monitor, Printer, Store } from "lucide-react";
import { useState } from "react";
import Sheet from "@/components/sheet";
import { Alert, Button, Tabs } from "@/components/ui";
import { useOffice, useOfficeData } from "./context";
import { FormSheet, Switch, TextArea, TextField, useForm } from "./form";
import { Locked } from "./kit";

type Detail = {
  id: number;
  name: string;
  code: string | null;
  phone: string | null;
  address: string | null;
  is_active: boolean;
  day_ends_at: string;
  receipt_header: string | null;
  receipt_footer: string | null;
  auto_print_kitchen: boolean;
  uses_kitchen_screen: boolean;
  uses_bar_screen: boolean;
  latitude: number | null;
  longitude: number | null;
  require_location: boolean;
  order_radius_m: number;
};

/** Create / edit a branch: Details, Printing, Screens, Location tabs. */
export function BranchSheet({ id, onClose, onSaved }: { id: number | null; onClose: () => void; onSaved: () => void }) {
  const detail = useOfficeData<Detail>(id ? `branches/${id}` : null);
  if (id && !detail.data) {
    return (
      <Sheet label="Branch" onClose={onClose} size="lg">
        {detail.error ? <Alert>{detail.error}</Alert> : <div className="skeleton h-96 rounded-3xl" />}
      </Sheet>
    );
  }
  return <BranchForm detail={detail.data} onClose={onClose} onSaved={onSaved} />;
}

type TabKey = "details" | "printing" | "screens" | "location";

function BranchForm({ detail, onClose, onSaved }: { detail: Detail | null; onClose: () => void; onSaved: () => void }) {
  const { ctx, api, notify, allowed } = useOffice();
  const [tab, setTab] = useState<TabKey>("details");
  const [link, setLink] = useState("");
  const [linkMsg, setLinkMsg] = useState<string | null>(null);
  const [locating, setLocating] = useState(false);
  const form = useForm({
    name: detail?.name ?? "",
    code: detail?.code ?? "",
    phone: detail?.phone ?? "",
    address: detail?.address ?? "",
    day_ends_at: detail?.day_ends_at ?? "04:00",
    is_active: detail?.is_active ?? true,
    receipt_header: detail?.receipt_header ?? "",
    receipt_footer: detail?.receipt_footer ?? "",
    auto_print_kitchen: detail?.auto_print_kitchen ?? false,
    uses_kitchen_screen: detail?.uses_kitchen_screen ?? true,
    uses_bar_screen: detail?.uses_bar_screen ?? true,
    latitude: detail?.latitude !== null && detail?.latitude !== undefined ? String(detail.latitude) : "",
    longitude: detail?.longitude !== null && detail?.longitude !== undefined ? String(detail.longitude) : "",
    require_location: detail?.require_location ?? false,
    order_radius_m: String(detail?.order_radius_m ?? 150),
  });
  const v = form.values;
  const tabFor = (key: string): TabKey => (["receipt_header", "receipt_footer", "auto_print_kitchen"].includes(key) ? "printing" : ["latitude", "longitude", "require_location", "order_radius_m"].includes(key) ? "location" : key.startsWith("uses_") ? "screens" : "details");
  const bad = new Set(Object.keys(form.errors).map(tabFor));

  const readLink = async (value: string) => {
    setLink(value);
    setLinkMsg(null);
    if (value.trim().length < 6) return;
    try {
      const p = await api<{ lat: number; lng: number }>("branches/map-link", { method: "POST", body: { link: value } });
      form.set("latitude", String(p.lat));
      form.set("longitude", String(p.lng));
      setLinkMsg("Position found. Check it on the map.");
    } catch (e) {
      setLinkMsg(e instanceof Error ? e.message : "No position found.");
    }
  };

  const useMyLocation = () => {
    if (!navigator.geolocation) {
      setLinkMsg("This browser cannot share its location.");
      return;
    }
    setLocating(true);
    navigator.geolocation.getCurrentPosition(
      (pos) => {
        form.set("latitude", pos.coords.latitude.toFixed(7));
        form.set("longitude", pos.coords.longitude.toFixed(7));
        setLinkMsg(`Your location was used (about ${Math.round(pos.coords.accuracy)} m accurate).`);
        setLocating(false);
      },
      () => {
        setLinkMsg("Location not shared. Allow location for this site, or paste the map link. (Browsers only share it on https.)");
        setLocating(false);
      },
      { enableHighAccuracy: true, timeout: 15000 },
    );
  };

  return (
    <FormSheet
      title={detail ? `Edit ${detail.name}` : "New branch"}
      size="lg"
      busy={form.busy}
      error={form.error}
      onClose={onClose}
      onSubmit={() =>
        form.submit(async () => {
          const body = { ...v, latitude: v.latitude === "" ? null : Number(v.latitude), longitude: v.longitude === "" ? null : Number(v.longitude), order_radius_m: Number(v.order_radius_m) || 150 };
          try {
            await api(detail ? `branches/${detail.id}` : "branches", { method: detail ? "PUT" : "POST", body });
          } catch (e) {
            const first = Object.keys((e as { fields?: Record<string, string> }).fields ?? {})[0];
            if (first) setTab(tabFor(first));
            throw e;
          }
          notify(detail ? "Branch saved." : "Branch added. It starts with the whole company menu.");
          onSaved();
        })
      }
    >
      <Tabs
        label="Branch settings"
        value={tab}
        onChange={setTab}
        tabs={[
          { key: "details" as const, label: "Details", icon: Store },
          { key: "printing" as const, label: "Printing", icon: Printer },
          { key: "screens" as const, label: "Screens", icon: Monitor },
          { key: "location" as const, label: "Location", icon: MapPin },
        ].map((t) => (bad.has(t.key) ? { ...t, dot: "bg-[var(--danger)]" } : t))}
      />
      {tab === "details" && (
        <div className="grid gap-4 sm:grid-cols-2">
          <TextField label="Name" required maxLength={120} value={v.name} onChange={(x) => form.set("name", x)} error={form.errors.name} />
          <TextField label="Code" maxLength={20} hint="Short code for reports, e.g. BKK1." value={v.code} onChange={(x) => form.set("code", x)} error={form.errors.code} />
          <TextField label="Phone" type="tel" maxLength={30} value={v.phone} onChange={(x) => form.set("phone", x)} error={form.errors.phone} />
          <TextField label="Address" maxLength={255} value={v.address} onChange={(x) => form.set("address", x)} error={form.errors.address} />
          <TextField label="Business day ends at" type="time" value={v.day_ends_at} onChange={(x) => form.set("day_ends_at", x)} hint="Sales after midnight and before this time count toward the previous day." error={form.errors.day_ends_at} />
          <div className="sm:pt-7">
            <Switch label="Open for orders" checked={v.is_active} onChange={(x) => form.set("is_active", x)} />
          </div>
        </div>
      )}
      {tab === "printing" && (
        <div className="flex flex-col gap-4">
          <Locked feature="printing" />
          <p className="text-sm text-[var(--muted)]">Receipts and kitchen tickets print from the staff screens on an 80 mm printer.</p>
          <fieldset disabled={!allowed("printing")} className="grid gap-4 sm:grid-cols-2">
            <TextArea label="Receipt header" maxLength={500} placeholder="e.g. VAT TIN K001-123456789, Wi-Fi: demo-cafe" value={v.receipt_header} onChange={(x) => form.set("receipt_header", x)} />
            <TextArea label="Receipt footer" maxLength={500} placeholder="e.g. សូមអរគុណ! Thank you, see you again!" value={v.receipt_footer} onChange={(x) => form.set("receipt_footer", x)} />
            <div className="sm:col-span-2">
              <Switch label="Print kitchen tickets automatically" hint="The kitchen and bar screens print a ticket for each new order. For printing without a dialog, start Chrome with --kiosk-printing on that device." checked={v.auto_print_kitchen} onChange={(x) => form.set("auto_print_kitchen", x)} disabled={!allowed("printing")} />
            </div>
          </fieldset>
        </div>
      )}
      {tab === "screens" && (
        <div className="flex flex-col gap-4">
          <p className="text-sm text-[var(--muted)]">Switch a screen off if this branch makes those items at the counter. Its items then skip the screen, and an order with nothing for a screen goes straight to the cashier as finished. Only the owner can change this.</p>
          <div className="grid gap-3 md:grid-cols-2">
            <Switch label="Use the Kitchen screen" checked={v.uses_kitchen_screen} onChange={(x) => form.set("uses_kitchen_screen", x)} disabled={!ctx.is_owner} />
            <Switch label="Use the Bar screen" checked={v.uses_bar_screen} onChange={(x) => form.set("uses_bar_screen", x)} disabled={!ctx.is_owner} />
          </div>
        </div>
      )}
      {tab === "location" && (
        <div className="flex flex-col gap-4">
          <p className="text-sm text-[var(--muted)]">Only take orders from inside the shop. Stops orders from someone who took a photo of the QR code home: the customer&apos;s phone shares its location once, and the order is only accepted near this point. Staff do nothing.</p>
          <div className="flex flex-col gap-2">
            <TextField label="Paste the shop's Google Maps link" placeholder="https://maps.app.goo.gl/... or 11.5564, 104.9282" value={link} onChange={(x) => void readLink(x)} hint="In Google Maps: find the shop → Share → Copy link, then paste here. Or, standing in the shop, tap “Use my current location”." />
            <div className="flex flex-wrap items-center gap-2">
              <Button tone="neutral" size="sm" icon={MapPin} loading={locating} onClick={useMyLocation}>
                Use my current location
              </Button>
              {v.latitude && v.longitude && (
                <a href={`https://www.google.com/maps?q=${v.latitude},${v.longitude}`} target="_blank" rel="noopener" className="text-sm font-semibold text-[var(--brand)] hover:underline">
                  Check on map ↗
                </a>
              )}
              {linkMsg && <span className="text-xs text-[var(--muted)]">{linkMsg}</span>}
            </div>
          </div>
          <div className="grid gap-4 sm:grid-cols-2">
            <TextField label="Latitude" inputMode="decimal" value={v.latitude} onChange={(x) => form.set("latitude", x)} error={form.errors.latitude} />
            <TextField label="Longitude" inputMode="decimal" value={v.longitude} onChange={(x) => form.set("longitude", x)} error={form.errors.longitude} />
          </div>
          <Switch label="Only accept QR orders from inside the shop" hint="Customers far away cannot order or call a waiter. Waiters can still type orders on the staff screen." checked={v.require_location} onChange={(x) => form.set("require_location", x)} />
          <TextField label="Allowed distance" type="number" min={30} max={2000} suffix="metres" value={v.order_radius_m} onChange={(x) => form.set("order_radius_m", x)} hint="150 m suits most shops. Phone GPS indoors can be off by 50 m or more, so do not go much lower." error={form.errors.order_radius_m} wrapClass="sm:max-w-xs" />
        </div>
      )}
    </FormSheet>
  );
}
