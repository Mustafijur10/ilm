"use client";

import { useState, type FormEvent } from "react";
import { useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { SelectField, TextArea, TextField } from "@/components/ui/field";
import { Notice } from "@/features/auth/parts";
import { formValues, useSubmit } from "@/features/use-submit";
import { apiPost } from "@/lib/api-client";
import { PlaceFields, type Country } from "./parts";
import type { Course, Zones } from "./types";

export function TrialForm({
  countries,
  zones,
  courses,
  known,
}: {
  countries: Country[];
  zones: Zones;
  courses: Course[];
  /** The family that is logged in. */
  known: string;
}) {
  const t = useTranslations("academy.form");
  const { submit, ready, pending, error, fields } = useSubmit();
  const [sent, setSent] = useState(false);

  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const values = Object.fromEntries(
      Object.entries(formValues(event.currentTarget)).map(([name, value]) => [name, value || null]),
    );
    submit(async () => {
      await apiPost("/academy/trials", values);
      setSent(true);
    });
  }

  if (sent) {
    return (
      <div role="status" className="flex flex-col gap-2 rounded-3xl border border-line bg-surface p-7">
        <h3 className="text-xl font-extrabold">{t("sent")}</h3>
        <p className="leading-relaxed text-muted">{t("sentText")}</p>
      </div>
    );
  }
  return (
    <form
      method="post"
      noValidate
      onSubmit={onSubmit}
      className="flex min-w-0 flex-col gap-4 rounded-3xl border border-line bg-surface p-5 sm:p-7"
    >
      {error && <Notice tone="error">{error}</Notice>}
      <div className="grid items-start gap-4 sm:grid-cols-2">
        <TextField label={t("parent")} name="name" autoComplete="name" defaultValue={known} error={fields.name} />
        <TextField
          label={t("phone")}
          hint={t("phoneHint")}
          name="phone"
          type="tel"
          autoComplete="tel"
          placeholder="+971 50 123 4567"
          error={fields.phone}
        />
        <PlaceFields countries={countries} zones={zones} error={fields.country ?? fields.timezone} />
        <SelectField label={t("course")} name="academy_course_id" error={fields.academy_course_id}>
          {courses.map(({ id, title }) => (
            <option key={id} value={id}>
              {title}
            </option>
          ))}
        </SelectField>
        <TextField label={t("age")} name="student_age" type="number" min={4} max={90} error={fields.student_age} />
        <SelectField label={t("teacher")} name="teacher_gender">
          <option value="female">{t("female")}</option>
          <option value="male">{t("male")}</option>
          <option value="">{t("any")}</option>
        </SelectField>
      </div>
      <TextArea label={t("message")} name="message" maxLength={500} rows={2} error={fields.message} />
      <Button type="submit" size="lg" loading={pending} disabled={!ready}>
        {t("send")}
      </Button>
    </form>
  );
}
