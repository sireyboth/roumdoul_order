"use client";

import { Check, UserRound } from "lucide-react";
import { useOffice } from "@/components/office/context";
import { TextField, useForm } from "@/components/office/form";
import { Card, PageHeader } from "@/components/office/kit";
import { Alert, Button } from "@/components/ui";
import { officeApi, updateOffice, type OfficeCompanyLink, type OfficeUser } from "@/lib/office";

/** The signed-in person's own name, email, phone and password. */
export default function ProfilePage() {
  const { ctx, notify, refresh } = useOffice();
  const form = useForm({ name: ctx.user.name, email: ctx.user.email, phone: ctx.user.phone ?? "", current_password: "", password: "", password_confirmation: "" });
  const v = form.values;

  return (
    <>
      <PageHeader icon={UserRound} title="My profile" description="Your own sign-in details. They work for this back office and the staff screens." />
      <form
        className="flex max-w-2xl flex-col gap-5"
        onSubmit={async (e) => {
          e.preventDefault();
          const ok = await form.submit(async () => {
            const r = await officeApi<{ user: OfficeUser; companies: OfficeCompanyLink[] }>("profile", { method: "PUT", body: { ...v, phone: v.phone || null, current_password: v.current_password || null, password: v.password || null } });
            updateOffice(r);
          });
          if (ok) {
            notify(v.password ? "Profile and password saved." : "Profile saved.");
            form.setValues((x) => ({ ...x, current_password: "", password: "", password_confirmation: "" }));
            void refresh();
          }
        }}
      >
        {form.error && <Alert>{form.error}</Alert>}
        <Card title="Details">
          <div className="grid gap-4 sm:grid-cols-2">
            <TextField label="Name" required maxLength={120} value={v.name} onChange={(x) => form.set("name", x)} error={form.errors.name} />
            <TextField label="Email" type="email" required value={v.email} onChange={(x) => form.set("email", x)} error={form.errors.email} />
            <TextField label="Phone" type="tel" maxLength={30} value={v.phone} onChange={(x) => form.set("phone", x)} error={form.errors.phone} />
          </div>
        </Card>
        <Card title="Change password" description="Leave empty to keep your password.">
          <div className="grid gap-4 sm:grid-cols-2">
            <TextField label="Current password" type="password" autoComplete="current-password" value={v.current_password} onChange={(x) => form.set("current_password", x)} error={form.errors.current_password} wrapClass="sm:col-span-2 sm:max-w-sm" />
            <TextField label="New password" type="password" autoComplete="new-password" hint="8 or more characters." value={v.password} onChange={(x) => form.set("password", x)} error={form.errors.password} />
            <TextField label="New password again" type="password" autoComplete="new-password" value={v.password_confirmation} onChange={(x) => form.set("password_confirmation", x)} />
          </div>
        </Card>
        <div>
          <Button type="submit" icon={Check} loading={form.busy}>
            Save
          </Button>
        </div>
      </form>
    </>
  );
}
