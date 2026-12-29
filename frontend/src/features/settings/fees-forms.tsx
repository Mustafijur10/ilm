"use client";

import { useState, type FormEvent } from "react";
import { useLocale, useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/display";
import { Switch, TextField } from "@/components/ui/field";
import { SaveBar } from "@/features/save-bar";
import { useSave } from "@/features/use-save";
import { formValues } from "@/features/use-submit";
import { apiSend } from "@/lib/api-client";
import { formatNumber } from "@/lib/format";

export type FeeRules = {
  trusted_discount_points: number;
  due_days: number;
  reminder_days: number[];
  pause_days: number;
  replacement_days: number;
  trusted_payments: number;
  academy_share_percent: number;
};

export type Pricing = {
  slabs: { up_to_minor: number | null; rate_percent: number; cap_minor: number | null }[];
  packages: {
    id: number;
    name_en: string;
    name_bn: string;
    price_minor: number;
    currency: string;
    is_active: boolean;
  }[];
};

type Slab = { key: number; upTo: string; rate: string; cap: string };

const toMinor = (text: string) => (text.trim() === "" ? null : Math.round(Number(text) * 100));
const toText = (minor: number | null) => (minor === null ? "" : String(minor / 100));

export function SlabsForm({ slabs }: { slabs: Pricing["slabs"] }) {
  const t = useTranslations("settings");
  const locale = useLocale();
  const form = useSave();
  const [rows, setRows] = useState<Slab[]>(() =>
    slabs.map((slab, key) => ({
      key,
      upTo: toText(slab.up_to_minor),
      rate: String(slab.rate_percent),
      cap: toText(slab.cap_minor),
    })),
  );

  const change = (key: number, values: Partial<Slab>) =>
    setRows(rows.map((row) => (row.key === key ? { ...row, ...values } : row)));

  function add() {
    const key = Math.max(...rows.map((row) => row.key)) + 1;
    setRows([...rows.slice(0, -1), { key, upTo: "", rate: "", cap: "" }, ...rows.slice(-1)]);
  }

  function onSubmit(event: FormEvent) {
    event.preventDefault();
    form.save(() =>
      apiSend("PUT", "/admin/fee-slabs", {
        slabs: rows.map((row, index) => ({
          up_to_minor: index === rows.length - 1 ? null : toMinor(row.upTo),
          rate_percent: row.rate === "" ? null : Number(row.rate),
          cap_minor: toMinor(row.cap),
        })),
      }),
    );
  }

  return (
    <Card>
      <form onSubmit={onSubmit} noValidate className="flex flex-col gap-4">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <h2 className="text-[17px] font-extrabold">{t("slabsTitle")}</h2>
          <Button size="sm" variant="outline" onClick={add} disabled={rows.length >= 10}>
            {t("addSlab")}
          </Button>
        </div>
        {rows.map((row, index) => {
          const last = index === rows.length - 1;
          const from = index === 0 ? 0 : Number(rows[index - 1].upTo || 0) + 1;
          return (
            <div
              key={row.key}
              role="group"
              aria-label={t("from", { amount: formatNumber(from, locale) })}
              className="grid grid-cols-2 items-end gap-3 border-t border-line pt-3 xs:grid-cols-[1fr_1fr_1fr_auto]"
            >
              <p className="col-span-full text-[13px] font-semibold text-muted">
                {t("from", { amount: formatNumber(from, locale) })}
              </p>
              {last ? (
                <TextField label={t("upTo")} value={t("noLimit")} disabled readOnly />
              ) : (
                <TextField
                  label={t("upTo")}
                  inputMode="numeric"
                  value={row.upTo}
                  onChange={(event) => change(row.key, { upTo: event.target.value })}
                />
              )}
              <TextField
                label={t("rate")}
                inputMode="numeric"
                value={row.rate}
                onChange={(event) => change(row.key, { rate: event.target.value })}
              />
              <TextField
                label={t("cap")}
                inputMode="numeric"
                placeholder="—"
                value={row.cap}
                onChange={(event) => change(row.key, { cap: event.target.value })}
              />
              <Button
                variant="ghost"
                aria-label={t("removeSlab", { n: formatNumber(index + 1, locale) })}
                disabled={last}
                onClick={() => setRows(rows.filter(({ key }) => key !== row.key))}
              >
                ✕
              </Button>
            </div>
          );
        })}
        <SaveBar state={form} summary />
      </form>
    </Card>
  );
}

const RULES = [
  "trusted_discount_points",
  "due_days",
  "pause_days",
  "replacement_days",
  "trusted_payments",
  "academy_share_percent",
] as const;

export function FeeRulesForm({ rules }: { rules: FeeRules }) {
  const t = useTranslations("settings");
  const form = useSave();

  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const { reminder_days, ...values } = formValues(event.currentTarget);
    form.save(() =>
      apiSend("PUT", "/admin/settings/fees", {
        ...Object.fromEntries(
          Object.entries(values).map(([key, value]) => [key, value === "" ? null : Number(value)]),
        ),
        reminder_days: reminder_days.split(/[,\s]+/).filter(Boolean).map(Number),
      }),
    );
  }

  return (
    <Card>
      <h2 className="mb-4 text-[17px] font-extrabold">{t("rulesTitle")}</h2>
      <form onSubmit={onSubmit} noValidate className="flex flex-col gap-4">
        <div className="grid items-start gap-4 sm:grid-cols-2">
          {RULES.map((name) => (
            <TextField
              key={name}
              label={t(`rules.${name}`)}
              name={name}
              type="number"
              min={0}
              defaultValue={rules[name]}
              error={form.fields[name]}
            />
          ))}
          <TextField
            label={t("rules.reminder_days")}
            name="reminder_days"
            hint={t("reminderHint")}
            defaultValue={rules.reminder_days.join(", ")}
            error={form.fields.reminder_days ?? form.fields["reminder_days.0"]}
          />
        </div>
        <SaveBar state={form} summary />
      </form>
    </Card>
  );
}

export function PackagesForm({ packages }: { packages: Pricing["packages"] }) {
  const t = useTranslations("settings");
  const locale = useLocale();
  const form = useSave();

  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const values = new FormData(event.currentTarget);
    form.save(() =>
      apiSend("PUT", "/admin/packages", {
        packages: packages.map(({ id }) => ({
          id,
          price_minor: toMinor(String(values.get(`price-${id}`))),
          is_active: values.has(`active-${id}`),
        })),
      }),
    );
  }

  return (
    <Card>
      <h2 className="mb-4 text-[17px] font-extrabold">{t("packagesTitle")}</h2>
      <form onSubmit={onSubmit} noValidate className="flex flex-col gap-4">
        {packages.map((item) => {
          const name = locale === "bn" ? item.name_bn : item.name_en;
          return (
            <div key={item.id} className="flex items-end gap-4">
              <div className="flex-1">
                <TextField
                  label={`${name} (${item.currency})`}
                  name={`price-${item.id}`}
                  inputMode="decimal"
                  defaultValue={toText(item.price_minor)}
                />
              </div>
              <Switch
                label={t("onSale", { name })}
                hideLabel
                name={`active-${item.id}`}
                defaultChecked={item.is_active}
              />
            </div>
          );
        })}
        <p className="text-[13px] text-muted">{t("packagesNote")}</p>
        <SaveBar state={form} summary />
      </form>
    </Card>
  );
}

const REWARDS = ["tutor_reward_minor", "guardian_credit_minor"] as const;
export type ReferralRules = Record<(typeof REWARDS)[number], number>;

export function ReferralForm({ rules }: { rules: ReferralRules }) {
  const t = useTranslations("settings");
  const form = useSave();
  return (
    <Card>
      <h2 className="mb-4 text-[17px] font-extrabold">{t("referralsTitle")}</h2>
      <form
        noValidate
        className="flex flex-col gap-4"
        onSubmit={(event: FormEvent<HTMLFormElement>) => {
          event.preventDefault();
          const values = formValues(event.currentTarget);
          form.save(() =>
            apiSend(
              "PUT",
              "/admin/settings/referrals",
              Object.fromEntries(REWARDS.map((name) => [name, toMinor(values[name])])),
            ),
          );
        }}
      >
        {REWARDS.map((name) => (
          <TextField
            key={name}
            label={t(`referrals.${name}`)}
            name={name}
            inputMode="decimal"
            defaultValue={toText(rules[name])}
            error={form.fields[name]}
          />
        ))}
        <p className="text-[13px] text-muted">{t("referralsNote")}</p>
        <SaveBar state={form} />
      </form>
    </Card>
  );
}
