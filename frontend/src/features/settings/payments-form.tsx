"use client";

import type { FormEvent } from "react";
import { useTranslations } from "next-intl";
import { Card } from "@/components/ui/display";
import { TextField } from "@/components/ui/field";
import { SaveBar } from "@/features/save-bar";
import { useSave } from "@/features/use-save";
import { formValues } from "@/features/use-submit";
import { apiSend } from "@/lib/api-client";

const TEXTS = ["bank_name", "bank_account_name", "bank_account_number", "bank_routing"] as const;
const FEES = ["bkash_fee_basis_points", "nagad_fee_basis_points", "card_fee_basis_points"] as const;

export type PaymentRules = Record<(typeof TEXTS)[number], string> &
  Record<(typeof FEES)[number] | "matching_hours", number>;

/** The API counts fees in hundredths of a percent; people type percent. */
export function PaymentsForm({ rules }: { rules: PaymentRules }) {
  const t = useTranslations("settings");
  const form = useSave();

  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const values = formValues(event.currentTarget);
    form.save(() =>
      apiSend("PUT", "/admin/settings/payments", {
        ...values,
        ...Object.fromEntries(FEES.map((name) => [name, Math.round(Number(values[name]) * 100)])),
        matching_hours: Number(values.matching_hours),
      }),
    );
  }

  return (
    <Card>
      <h2 className="mb-4 text-[17px] font-extrabold">{t("paymentsTitle")}</h2>
      <form onSubmit={onSubmit} noValidate className="flex flex-col gap-4">
        <div className="grid items-start gap-4 sm:grid-cols-2">
          {TEXTS.map((name) => (
            <TextField
              key={name}
              label={t(`payments.${name}`)}
              name={name}
              defaultValue={rules[name]}
              error={form.fields[name]}
            />
          ))}
          {FEES.map((name) => (
            <TextField
              key={name}
              label={t(`payments.${name}`)}
              name={name}
              type="number"
              step="0.01"
              defaultValue={rules[name] / 100}
              error={form.fields[name]}
            />
          ))}
          <TextField
            label={t("payments.matching_hours")}
            name="matching_hours"
            type="number"
            defaultValue={rules.matching_hours}
            error={form.fields.matching_hours}
          />
        </div>
        <p className="text-[13px] text-muted">{t("paymentsNote")}</p>
        <SaveBar state={form} />
      </form>
    </Card>
  );
}
