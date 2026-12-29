"use client";

import { useState, type FormEvent } from "react";
import { useLocale, useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { Checkbox, SelectField, TextField } from "@/components/ui/field";
import { Notice, TextLink } from "@/features/auth/parts";
import { formValues, useSubmit } from "@/features/use-submit";
import { useRouter } from "@/i18n/navigation";
import { apiPost } from "@/lib/api-client";
import { cn } from "@/lib/cn";
import { formatMoney, formatNumber } from "@/lib/format";
import type { PublicClassroom } from "./class-page";

export function JoinForm({
  classroom,
  levels,
  account,
  student,
  startWithTrial,
}: {
  classroom: PublicClassroom;
  levels: { id: number; name: string }[];
  /** The name of the person who is logged in. */
  account: string | null;
  /** Filled in for students, not for guardians who enrol a child. */
  student: string;
  startWithTrial: boolean;
}) {
  const t = useTranslations("classes.joinPage");
  const locale = useLocale();
  const router = useRouter();
  const { submit, ready, pending, error, fields } = useSubmit();
  const { rules, audience } = classroom;
  const full = classroom.taken >= classroom.seats;
  const mayTry = rules.trial_lessons > 0 && classroom.next_lesson !== null;
  const [trial, setTrial] = useState((startWithTrial || full) && mayTry);

  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const { terms, ...values } = formValues(event.currentTarget);
    submit(async () => {
      const { data } = await apiPost<{ data: { next: "verify" | "open"; path?: string } }>(
        `/classrooms/${classroom.slug}/join`,
        {
          ...Object.fromEntries(Object.entries(values).map(([name, value]) => [name, value || null])),
          trial,
          terms: terms === "on",
        },
      );
      router.push(data.path ?? "/verify");
    });
  }

  return (
    <form method="post" noValidate onSubmit={onSubmit} className="flex flex-col gap-4">
      {error && <Notice tone="error">{error}</Notice>}
      {account ? (
        <Notice tone="info">{t("as", { name: account })}</Notice>
      ) : (
        <TextLink href="/login" className="self-start text-sm">
          {t("known")}
        </TextLink>
      )}
      <TextField
        label={t("student")}
        hint={t("studentHint")}
        name="student_name"
        autoComplete="name"
        defaultValue={student}
        error={fields.student_name}
      />
      <div className="grid items-start gap-4 sm:grid-cols-2">
        <SelectField label={t("level")} name="class_level_id" error={fields.class_level_id}>
          <option value="">{t("noLevel")}</option>
          {levels.map(({ id, name }) => (
            <option key={id} value={id}>
              {name}
            </option>
          ))}
        </SelectField>
        <SelectField
          label={t("gender")}
          name="gender"
          defaultValue={audience === "girls" ? "female" : audience === "boys" ? "male" : ""}
          error={fields.gender}
        >
          <option value="">{t("choose")}</option>
          <option value="female">{t("female")}</option>
          <option value="male">{t("male")}</option>
        </SelectField>
      </div>
      {!account && (
        <>
          <TextField
            label={t("phone")}
            hint={t("phoneHint")}
            name="phone"
            type="tel"
            autoComplete="tel"
            placeholder="01XXXXXXXXX"
            error={fields.phone}
          />
          <div className="grid items-start gap-4 sm:grid-cols-2">
            <TextField
              label={t("guardian")}
              hint={t("guardianHint")}
              name="guardian_phone"
              type="tel"
              error={fields.guardian_phone}
            />
            <TextField label={t("email")} name="email" type="email" autoComplete="email" error={fields.email} />
          </div>
        </>
      )}
      {mayTry && (
        <fieldset className="flex flex-col gap-2.5">
          <legend className="mb-1.5 text-sm font-bold">{t("how")}</legend>
          {[false, true].map((option) => (
            <label
              key={String(option)}
              className={cn(
                "flex gap-3 rounded-2xl border p-4",
                trial === option ? "border-primary bg-primary-soft" : "border-line-strong",
                !option && full && "opacity-50",
              )}
            >
              <input
                type="radio"
                name="start"
                className="mt-0.5 size-5 flex-none accent-primary"
                checked={trial === option}
                disabled={!option && full}
                onChange={() => setTrial(option)}
              />
              <span>
                <b className="block">{t(option ? "trial" : "pay")}</b>
                <span className="text-[13px] text-muted">
                  {option
                    ? t("trialNote", { count: rules.trial_lessons })
                    : t("payNote", {
                        fee: formatMoney(classroom.fee_minor, "BDT", locale),
                        minutes: formatNumber(rules.hold_minutes, locale),
                      })}
                </span>
              </span>
            </label>
          ))}
        </fieldset>
      )}
      <Checkbox
        name="terms"
        label={t.rich("terms", {
          terms: (text) => (
            <TextLink href="/terms" target="_blank">
              {text}
            </TextLink>
          ),
          refund: (text) => (
            <TextLink href="/refund-policy" target="_blank">
              {text}
            </TextLink>
          ),
        })}
      />
      {fields.terms && <p className="text-[13px] font-semibold text-danger">{fields.terms}</p>}
      <Button type="submit" size="lg" loading={pending} disabled={!ready || (full && !trial)}>
        {t("submit")}
      </Button>
    </form>
  );
}
