"use client";

import { useEffect, useState, type ReactNode } from "react";
import { useFormatter, useLocale, useTranslations } from "next-intl";
import { AreaOptions } from "@/components/area-options";
import { Chip, SelectField, TextArea, TextField } from "@/components/ui/field";
import { Notice } from "@/features/auth/parts";
import type { AreaNode } from "@/features/auth/register-form";
import type { SubjectOptions } from "@/features/tutors/types";
import { dateOn, SLOTS, WEEK } from "@/features/tutors/week";
import { apiGet } from "@/lib/api-client";
import { formatMoney } from "@/lib/format";

/** What a form holds: every field may have several values. */
export type Values = Record<string, string[]>;

export type FieldsProps = {
  options: SubjectOptions;
  cities: AreaNode[];
  initial?: Values;
  errors: Record<string, string>;
  /** Shows one group of fields and keeps the others in the form. */
  step?: number;
};

type Hints = {
  tutors: number;
  open: boolean;
  salary_from_minor: number | null;
  salary_to_minor: number | null;
};

export function readValues(form: HTMLFormElement): Values {
  const data = new FormData(form);
  return Object.fromEntries(
    [...new Set(data.keys())].map((name) => [name, data.getAll(name).map(String)]),
  );
}

/** The form's fields as the API wants them. */
export function toRequirement(values: Values) {
  const one = (name: string) => values[name]?.[0]?.trim() || null;
  const id = (name: string) => (one(name) ? Number(one(name)) : null);
  const online = one("mode") === "online";
  return {
    subject_ids: (values.subject_ids ?? []).map(Number),
    class_level_id: id("class_level_id"),
    curriculum_id: id("curriculum_id"),
    student_gender: one("student_gender"),
    mode: one("mode"),
    area_id: online ? null : id("area_id"),
    landmark: online ? null : one("landmark"),
    days: (values.days ?? []).map(Number),
    slot: one("slot"),
    tutor_gender: one("tutor_gender"),
    salary_minor: one("salary") ? Math.round(Number(one("salary")) * 100) : null,
    start_date: one("start_date"),
    relation: one("relation"),
    note: one("note"),
  };
}

/** The API names "days.0" when one entry of a list is wrong. */
export function errorOf(errors: Record<string, string>, name: string) {
  return errors[name] ?? Object.entries(errors).find(([key]) => key.startsWith(`${name}.`))?.[1];
}

function Group({ title, hidden, children }: { title: string; hidden: boolean; children: ReactNode }) {
  return (
    <div hidden={hidden} className="flex flex-col gap-[18px]">
      <h2 className="text-xl font-extrabold">{title}</h2>
      {children}
    </div>
  );
}

function Choices({ legend, error, children }: { legend: string; error?: string; children: ReactNode }) {
  return (
    <fieldset>
      <legend className="mb-2 text-sm font-bold">{legend}</legend>
      <div className="flex flex-wrap gap-2">{children}</div>
      {error && (
        <p role="alert" className="mt-1.5 text-[13px] font-semibold text-danger">
          {error}
        </p>
      )}
    </fieldset>
  );
}

export function RequirementFields({ options, cities, initial = {}, errors, step }: FieldsProps) {
  const t = useTranslations("requirement");
  const slots = useTranslations("profile.slots");
  const format = useFormatter();
  const locale = useLocale();
  const start = (name: string, otherwise = "") => initial[name]?.[0] ?? otherwise;
  const has = (name: string, value: number) => initial[name]?.includes(String(value));
  const [category, setCategory] = useState(start("category", String(options.categories[0]?.id)));
  const [city, setCity] = useState(start("city", String(cities[0]?.id)));
  const [mode, setMode] = useState(start("mode", "home"));
  const [area, setArea] = useState(start("area_id"));
  const [subjects, setSubjects] = useState(initial.subject_ids ?? []);
  const [hints, setHints] = useState<Hints | null>(null);
  const home = mode === "home";
  const skills = options.categories.find(({ id }) => String(id) === category)?.skills ?? [];

  const question =
    subjects.length && (!home || area)
      ? new URLSearchParams([
          ...subjects.map((id) => ["subject_ids[]", id]),
          ...(home ? [["area_id", area]] : []),
        ]).toString()
      : null;
  useEffect(() => {
    if (!question) return;
    const stop = new AbortController();
    apiGet<{ data: Hints }>(`/requirement-hints?${question}`, stop.signal).then((answer) => {
      if (!stop.signal.aborted) setHints(answer?.data ?? null);
    });
    return () => stop.abort();
  }, [question]);
  const hint = question ? hints : null;
  const b = (text: ReactNode) => <b>{text}</b>;

  return (
    <>
      <Group title={t("heads.1")} hidden={step !== undefined && step !== 1}>
        <div className="grid gap-4 sm:grid-cols-2">
          <SelectField
            label={t("category")}
            name="category"
            value={category}
            onChange={(event) => {
              setCategory(event.target.value);
              setSubjects([]);
            }}
          >
            {options.categories.map(({ id, name }) => (
              <option key={id} value={id}>
                {name}
              </option>
            ))}
          </SelectField>
          <SelectField
            label={t("class")}
            name="class_level_id"
            defaultValue={start("class_level_id")}
            error={errors.class_level_id}
          >
            <option value="">{t("anyClass")}</option>
            {options.class_levels.map(({ id, name }) => (
              <option key={id} value={id}>
                {name}
              </option>
            ))}
          </SelectField>
          <SelectField
            label={t("curriculum")}
            name="curriculum_id"
            defaultValue={start("curriculum_id")}
            error={errors.curriculum_id}
          >
            <option value="">{t("anyCurriculum")}</option>
            {options.curricula.map(({ id, name }) => (
              <option key={id} value={id}>
                {name}
              </option>
            ))}
          </SelectField>
        </div>
        <Choices legend={t("subjects")} error={errorOf(errors, "subject_ids")}>
          {skills.map(({ id, name }) => (
            <Chip
              key={id}
              label={name}
              name="subject_ids"
              value={id}
              checked={subjects.includes(String(id))}
              onChange={(event) =>
                setSubjects(
                  event.target.checked
                    ? [...subjects, String(id)]
                    : subjects.filter((item) => item !== String(id)),
                )
              }
            />
          ))}
        </Choices>
        <Choices legend={t("student")} error={errors.student_gender}>
          {(["female", "male"] as const).map((gender) => (
            <Chip
              key={gender}
              type="radio"
              label={t(`students.${gender}`)}
              name="student_gender"
              value={gender}
              defaultChecked={start("student_gender", "female") === gender}
            />
          ))}
        </Choices>
      </Group>

      <Group title={t("heads.2")} hidden={step !== undefined && step !== 2}>
        <Choices legend={t("mode")} error={errors.mode}>
          {(["home", "online"] as const).map((item) => (
            <Chip
              key={item}
              type="radio"
              label={t(`modes.${item}`)}
              name="mode"
              value={item}
              checked={mode === item}
              onChange={() => setMode(item)}
            />
          ))}
        </Choices>
        <div className="grid items-start gap-4 sm:grid-cols-2">
          {home && (
            <>
              <SelectField
                label={t("city")}
                name="city"
                value={city}
                onChange={(event) => {
                  setCity(event.target.value);
                  setArea("");
                }}
              >
                {cities.map(({ id, name }) => (
                  <option key={id} value={id}>
                    {name}
                  </option>
                ))}
              </SelectField>
              <SelectField
                label={t("area")}
                name="area_id"
                value={area}
                onChange={(event) => setArea(event.target.value)}
                error={errors.area_id}
              >
                <option value="">{t("choose")}</option>
                <AreaOptions areas={cities.find(({ id }) => String(id) === city)?.children ?? []} />
              </SelectField>
              <TextField
                label={t("landmark")}
                name="landmark"
                maxLength={120}
                placeholder={t("landmarkExample")}
                defaultValue={start("landmark")}
                error={errors.landmark}
              />
            </>
          )}
          <SelectField
            label={t("slot")}
            name="slot"
            defaultValue={start("slot", "evening")}
            error={errors.slot}
          >
            {SLOTS.map((slot) => (
              <option key={slot} value={slot}>
                {slots(slot)}
              </option>
            ))}
          </SelectField>
        </div>
        <Choices legend={t("days")} error={errorOf(errors, "days")}>
          {WEEK.map((day) => (
            <Chip
              key={day}
              label={format.dateTime(dateOn(day), { weekday: "short", timeZone: "UTC" })}
              name="days"
              value={day}
              defaultChecked={has("days", day)}
            />
          ))}
        </Choices>
        {hint && (
          <Notice tone="info">
            {hint.open ? t.rich("hintTutors", { count: hint.tutors, b }) : t("hintClosed")}
          </Notice>
        )}
        {home && <p className="text-[13px] text-muted">{t("addressNote")}</p>}
      </Group>

      <Group title={t("heads.3")} hidden={step !== undefined && step !== 3}>
        <Choices legend={t("tutorGender")} error={errors.tutor_gender}>
          {(["", "female", "male"] as const).map((gender) => (
            <Chip
              key={gender}
              type="radio"
              label={t(`genders.${gender || "any"}`)}
              name="tutor_gender"
              value={gender}
              defaultChecked={start("tutor_gender") === gender}
            />
          ))}
        </Choices>
        <div className="grid items-start gap-4 sm:grid-cols-2">
          <TextField
            label={t("salary")}
            name="salary"
            type="number"
            inputMode="numeric"
            min={500}
            max={1_000_000}
            defaultValue={start("salary")}
            error={errors.salary_minor}
          />
          <TextField
            label={t("startDate")}
            name="start_date"
            type="date"
            defaultValue={start("start_date")}
            error={errors.start_date}
          />
        </div>
        {hint?.salary_from_minor != null && hint.salary_to_minor != null && (
          <Notice tone="info">
            {t.rich("hintSalary", {
              from: formatMoney(hint.salary_from_minor, "BDT", locale),
              to: formatMoney(hint.salary_to_minor, "BDT", locale),
              b,
            })}
          </Notice>
        )}
        <TextArea
          label={t("note")}
          name="note"
          rows={3}
          maxLength={500}
          placeholder={t("noteExample")}
          defaultValue={start("note")}
          error={errors.note}
        />
      </Group>
    </>
  );
}

export function RelationField({ initial, error }: { initial?: string; error?: string }) {
  const t = useTranslations("requirement");
  return (
    <SelectField label={t("relation")} name="relation" defaultValue={initial ?? "mother"} error={error}>
      {(["mother", "father", "other"] as const).map((item) => (
        <option key={item} value={item}>
          {t(`relations.${item}`)}
        </option>
      ))}
    </SelectField>
  );
}

