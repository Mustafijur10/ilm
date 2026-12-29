"use client";

import type { FormEvent } from "react";
import { useTranslations } from "next-intl";
import { Card } from "@/components/ui/display";
import { TextField } from "@/components/ui/field";
import { SaveBar } from "@/features/save-bar";
import { useSave } from "@/features/use-save";
import { formValues } from "@/features/use-submit";
import { refreshSite } from "@/lib/actions";
import { apiSend } from "@/lib/api-client";
import type { Company } from "@/lib/site";

const FIELDS = [
  "name",
  "hotline",
  "whatsapp",
  "support_email",
  "safety_line",
  "trade_license",
  "address",
] as const;

export function CompanyForm({ company }: { company: Company }) {
  const t = useTranslations("settings");
  const form = useSave();

  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const values = formValues(event.currentTarget);
    form.save(async () => {
      await apiSend("PUT", "/admin/settings/company", values);
      await refreshSite();
    });
  }

  return (
    <Card>
      <h2 className="mb-4 text-[17px] font-extrabold">{t("companyTitle")}</h2>
      <form onSubmit={onSubmit} noValidate className="flex flex-col gap-4">
        <div className="grid items-start gap-4 sm:grid-cols-2">
          {FIELDS.map((name) => (
            <TextField
              key={name}
              label={t(`company.${name}`)}
              name={name}
              defaultValue={company[name]}
              error={form.fields[name]}
            />
          ))}
        </div>
        <p className="text-[13px] text-muted">{t("companyNote")}</p>
        <SaveBar state={form} />
      </form>
    </Card>
  );
}
