"use client";

import { useState } from "react";
import { useTranslations } from "next-intl";
import { Chip, TextField } from "@/components/ui/field";
import { SaveBar } from "@/features/save-bar";
import { useSave } from "@/features/use-save";
import { formValues } from "@/features/use-submit";
import { apiSend } from "@/lib/api-client";

const METHODS = ["bkash", "nagad", "bank"] as const;

export type PayoutAccount = {
  method: (typeof METHODS)[number];
  name: string;
  number: string;
  bank_name: string | null;
  branch: string | null;
  routing: string | null;
  updated_at: string;
};

export function PayoutAccountForm({ account }: { account: PayoutAccount | null }) {
  const t = useTranslations("earnings.form");
  const methods = useTranslations("checkout.methods");
  const form = useSave();
  const [method, setMethod] = useState(account?.method ?? "bkash");
  const bank = method === "bank";
  return (
    <form
      method="post"
      noValidate
      className="flex flex-col gap-4"
      onSubmit={(event) => {
        event.preventDefault();
        const values = formValues(event.currentTarget);
        form.save(() => apiSend("PUT", "/payout-account", { ...values, method }));
      }}
    >
      {account && (
        <p className="rounded-xl bg-surface-2 p-3.5 text-sm">
          {t("now")}{" "}
          <b>
            {methods(account.method)} {account.number}
          </b>
        </p>
      )}
      <fieldset>
        <legend className="mb-2 text-sm font-bold">{t("method")}</legend>
        <div className="flex flex-wrap gap-2">
          {METHODS.map((item) => (
            <Chip
              key={item}
              type="radio"
              name="method"
              value={item}
              label={methods(item)}
              checked={method === item}
              onChange={() => setMethod(item)}
            />
          ))}
        </div>
      </fieldset>
      <TextField label={t("name")} name="name" defaultValue={account?.name} error={form.fields.name} />
      <TextField
        key={method}
        label={t(bank ? "accountNumber" : "wallet")}
        name="number"
        inputMode="numeric"
        autoComplete="off"
        placeholder={bank ? undefined : "01XXXXXXXXX"}
        error={form.fields.number}
      />
      {bank && (
        <>
          <TextField label={t("bank")} name="bank_name" defaultValue={account?.bank_name ?? ""} error={form.fields.bank_name} />
          <TextField label={t("branch")} name="branch" defaultValue={account?.branch ?? ""} error={form.fields.branch} />
          <TextField
            label={t("routing")}
            hint={t("routingHint")}
            name="routing"
            inputMode="numeric"
            defaultValue={account?.routing ?? ""}
            error={form.fields.routing}
          />
        </>
      )}
      <TextField
        label={t("password")}
        hint={t("passwordHint")}
        name="password"
        type="password"
        autoComplete="current-password"
        error={form.fields.password}
      />
      <SaveBar state={form} />
    </form>
  );
}
