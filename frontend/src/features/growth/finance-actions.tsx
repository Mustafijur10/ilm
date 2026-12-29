"use client";

import { useState } from "react";
import { useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { SelectField, TextField } from "@/components/ui/field";
import { ActionDialog } from "@/features/action-dialog";
import { apiPost } from "@/lib/api-client";
import { CATEGORIES, CHANNELS, METHODS } from "./types";

export function PrintButton({ label }: { label: string }) {
  return (
    <Button variant="outline" size="sm" className="print:hidden" onClick={() => window.print()}>
      {label}
    </Button>
  );
}

function ExpenseFields({ fields, today, earliest }: { fields: Record<string, string | undefined>; today: string; earliest: string }) {
  const t = useTranslations("finance");
  const channels = useTranslations("marketing.channel");
  const methods = useTranslations("checkout.methods");
  const [category, setCategory] = useState<string>("salaries");
  return (
    <>
      <TextField label={t("day")} name="day" type="date" defaultValue={today} min={earliest} max={today} error={fields.day} />
      <SelectField
        label={t("category")}
        name="category"
        value={category}
        onChange={(event) => setCategory(event.target.value)}
        error={fields.category}
      >
        {CATEGORIES.map((item) => (
          <option key={item} value={item}>
            {t(`categories.${item}`)}
          </option>
        ))}
      </SelectField>
      {category === "marketing" && (
        <SelectField label={t("forChannel")} hint={t("forChannelHint")} name="channel" error={fields.channel}>
          {CHANNELS.map((item) => (
            <option key={item} value={item}>
              {channels(item)}
            </option>
          ))}
        </SelectField>
      )}
      <TextField label={t("note")} name="note" maxLength={200} error={fields.note} />
      <TextField label={t("amount")} name="amount" inputMode="decimal" error={fields.amount_minor} />
      <SelectField label={t("method")} name="method" error={fields.method}>
        {METHODS.map((item) => (
          <option key={item} value={item}>
            {methods(item)}
          </option>
        ))}
      </SelectField>
    </>
  );
}

export function AddExpense({ today, earliest }: { today: string; earliest: string }) {
  const t = useTranslations("finance");
  return (
    <ActionDialog
      label={t("addExpense")}
      submitLabel={t("save")}
      send={({ amount, ...values }) =>
        apiPost("/admin/finance/expenses", { ...values, amount_minor: Math.round(Number(amount) * 100) || null })
      }
    >
      {(fields) => <ExpenseFields fields={fields} today={today} earliest={earliest} />}
    </ActionDialog>
  );
}

export function VoidExpense({ id, reference }: { id: number; reference: string }) {
  const t = useTranslations("finance");
  return (
    <ActionDialog
      label={t("void")}
      name={t("voidOf", { reference })}
      size="sm"
      variant="outline"
      danger
      send={() => apiPost(`/admin/finance/expenses/${id}/void`)}
    >
      <p className="text-sm leading-relaxed">{t("voidText")}</p>
    </ActionDialog>
  );
}
