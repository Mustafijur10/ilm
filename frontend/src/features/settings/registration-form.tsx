"use client";

import type { FormEvent } from "react";
import { useTranslations } from "next-intl";
import { Card } from "@/components/ui/display";
import { Switch, TextField } from "@/components/ui/field";
import { SaveBar } from "@/features/save-bar";
import { useSave } from "@/features/use-save";
import { formValues } from "@/features/use-submit";
import { refreshSite } from "@/lib/actions";
import { apiSend } from "@/lib/api-client";

const RULES = [
  "approve_guardian",
  "approve_tutor",
  "approve_family",
  "auto_approve_guardian",
  "require_email",
  "nid_before_approval",
] as const;

export type RegistrationRules = Record<(typeof RULES)[number], boolean>;
export type AreaGate = { min_tutors: number; min_female_percent: number };

export function RegistrationForm({ rules }: { rules: RegistrationRules }) {
  const t = useTranslations("settings");
  const form = useSave();

  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const values = new FormData(event.currentTarget);
    form.save(async () => {
      await apiSend(
        "PUT",
        "/admin/settings/registration",
        Object.fromEntries(RULES.map((name) => [name, values.has(name)])),
      );
      await refreshSite();
    });
  }

  return (
    <Card>
      <h2 className="mb-2 text-[17px] font-extrabold">{t("registrationTitle")}</h2>
      <form onSubmit={onSubmit} className="flex flex-col gap-4">
        <div className="divide-y divide-line">
          {RULES.map((name) => (
            <Switch
              key={name}
              name={name}
              label={t(`registration.${name}.label`)}
              note={t(`registration.${name}.note`)}
              defaultChecked={rules[name]}
              className="py-3"
            />
          ))}
        </div>
        <SaveBar state={form} summary />
      </form>
    </Card>
  );
}

export function AreaGateForm({ gate }: { gate: AreaGate }) {
  const t = useTranslations("settings");
  const form = useSave();

  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const { min_tutors, min_female_percent } = formValues(event.currentTarget);
    form.save(() =>
      apiSend("PUT", "/admin/settings/areas", { min_tutors, min_female_percent }),
    );
  }

  return (
    <Card>
      <h2 className="mb-1 text-[17px] font-extrabold">{t("gateTitle")}</h2>
      <p className="mb-4 text-[13px] text-muted">{t("gateText")}</p>
      <form onSubmit={onSubmit} noValidate className="flex flex-col gap-4">
        <div className="grid items-start gap-4 sm:grid-cols-2">
          {(["min_tutors", "min_female_percent"] as const).map((name) => (
            <TextField
              key={name}
              label={t(`gate.${name}`)}
              name={name}
              type="number"
              min={0}
              defaultValue={gate[name]}
              error={form.fields[name]}
            />
          ))}
        </div>
        <SaveBar state={form} />
      </form>
    </Card>
  );
}
