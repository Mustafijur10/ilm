"use client";

import { useEffect, useState } from "react";
import { useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/display";
import { Checkbox, SelectField, TextArea, TextField } from "@/components/ui/field";
import { ActionDialog } from "@/features/action-dialog";
import { useWeekTime } from "@/features/classes/parts";
import type { Time } from "@/features/classes/types";
import { SaveBar } from "@/features/save-bar";
import { useSave } from "@/features/use-save";
import { formValues } from "@/features/use-submit";
import { apiGet, apiPost, apiSend } from "@/lib/api-client";
import { InZone, PlaceFields, type Country } from "./parts";
import { CURRENCIES, type Prices, type Subscription, type Zones } from "./types";
import { cityOf, clockIn, DHAKA, momentIn } from "./zones";

type Teacher = { id: number; name: string };
type Found = Teacher & { gender: string | null; level: number };

/** Search a verified teacher by name and choose one. */
function TeacherField({ start, gender, error }: { start?: Teacher | null; gender?: string | null; error?: string }) {
  const t = useTranslations("academyAdmin");
  const [search, setSearch] = useState("");
  const [found, setFound] = useState<Found[]>([]);
  const [chosen, setChosen] = useState<Teacher | null>(start ?? null);
  useEffect(() => {
    const wait = setTimeout(async () => {
      const query = new URLSearchParams({ ...(search && { search }), ...(gender && { gender }) });
      // A failed search leaves the old list; the next letter tries again.
      const answer = await apiGet<{ data: Found[] }>(`/admin/academy/teachers?${query}`);
      if (answer) setFound(answer.data);
    }, 250);
    return () => clearTimeout(wait);
  }, [search, gender]);
  const list = chosen && !found.some(({ id }) => id === chosen.id) ? [{ ...chosen, gender: null, level: 0 }, ...found] : found;
  return (
    <div className="flex flex-col gap-2">
      <TextField
        label={t("findTeacher")}
        type="search"
        value={search}
        error={error}
        onChange={({ target }) => setSearch(target.value)}
      />
      <input type="hidden" name="tutor_profile_id" value={chosen?.id ?? ""} />
      <fieldset className="max-h-44 overflow-y-auto rounded-xl border border-line px-3">
        <legend className="sr-only">{t("teacher")}</legend>
        {list.map((item) => (
          <Checkbox
            key={item.id}
            type="radio"
            name="teacher-choice"
            checked={item.id === chosen?.id}
            onChange={() => setChosen(item)}
            label={
              <>
                <b>{item.name}</b>
                {item.level > 0 && <span className="text-muted"> · {t("level", { level: item.level })}</span>}
              </>
            }
          />
        ))}
        {!list.length && <p className="py-3 text-sm text-muted">{t("noTeacher")}</p>}
      </fieldset>
    </div>
  );
}

/** A Dhaka time, with the time of the family next to it. */
function StartField({ zone, start = "", error }: { zone: string; start?: string; error?: string }) {
  const t = useTranslations("academyAdmin");
  const [clock, setClock] = useState(start);
  const moment = momentIn(DHAKA, clock);
  return (
    <TextField
      label={t("starts")}
      name="starts"
      type="datetime-local"
      value={clock}
      onChange={({ target }) => setClock(target.value)}
      error={error}
      hint={
        moment && (
          <>
            {t("family")} <InZone value={moment.toISOString()} zone={zone} />
          </>
        )
      }
    />
  );
}

export type OpenTrial = {
  id: number;
  name: string;
  phone: string;
  email: string | null;
  locale: "en" | "bn";
  country: string;
  timezone: string;
  student_age: number;
  teacher_gender: string | null;
  academy_course_id: number;
  starts_at: string | null;
  meeting_link: string | null;
  teacher: Teacher | null;
};

export function ScheduleTrial({ trial }: { trial: OpenTrial }) {
  const t = useTranslations("academyAdmin");
  const again = trial.starts_at !== null;
  return (
    <ActionDialog
      label={t(again ? "reschedule" : "assign")}
      name={t("assignOf", { name: trial.name })}
      submitLabel={t("save")}
      size="sm"
      variant={again ? "outline" : "primary"}
      send={({ tutor_profile_id, starts, meeting_link }) =>
        apiPost(`/admin/academy/trials/${trial.id}/schedule`, { tutor_profile_id, starts, meeting_link })
      }
    >
      {(fields) => (
        <>
          <TeacherField start={trial.teacher} gender={trial.teacher_gender} error={fields.tutor_profile_id} />
          <StartField
            zone={trial.timezone}
            start={trial.starts_at ? clockIn(DHAKA, trial.starts_at) : ""}
            error={fields.starts}
          />
          <TextField label={t("link")} name="meeting_link" type="url" defaultValue={trial.meeting_link ?? ""} error={fields.meeting_link} />
        </>
      )}
    </ActionDialog>
  );
}

export function FinishTrial({ id, name }: { id: number; name: string }) {
  const t = useTranslations("academyAdmin");
  return (
    <ActionDialog
      label={t("finish")}
      name={t("finishOf", { name })}
      submitLabel={t("save")}
      size="sm"
      variant="outline"
      send={({ status, staff_note }) => apiPost(`/admin/academy/trials/${id}/finish`, { status, staff_note: staff_note || null })}
    >
      {(fields) => (
        <>
          <SelectField label={t("result")} name="status">
            {(["done", "missed", "closed"] as const).map((status) => (
              <option key={status} value={status}>
                {t(`trialStatus.${status}`)}
              </option>
            ))}
          </SelectField>
          <TextArea label={t("note")} name="staff_note" rows={2} maxLength={500} error={fields.staff_note} />
        </>
      )}
    </ActionDialog>
  );
}

/** Weekly times on the clock of the family. */
function TimesField({ start, zone, error }: { start: Time[]; zone: string; error?: string }) {
  const t = useTranslations("academyAdmin");
  const { weekday } = useWeekTime();
  const [times, setTimes] = useState(start.length ? start : [{ weekday: 1, starts_at: "18:00" }]);
  const change = (index: number, change: Partial<Time>) =>
    setTimes(times.map((time, at) => (at === index ? { ...time, ...change } : time)));
  const free = [0, 1, 2, 3, 4, 5, 6].find((day) => !times.some((time) => time.weekday === day));
  return (
    <fieldset className="flex flex-col gap-2.5">
      <legend className="mb-1 text-sm font-bold">{t("times", { city: cityOf(zone) })}</legend>
      <input type="hidden" name="times" value={JSON.stringify(times)} />
      {times.map((time, index) => (
        <div key={index} className="grid grid-cols-[1fr_1fr_auto] items-end gap-2">
          <SelectField
            label={t("day")}
            value={time.weekday}
            onChange={({ target }) => change(index, { weekday: Number(target.value) })}
          >
            {[0, 1, 2, 3, 4, 5, 6].map((day) => (
              <option key={day} value={day}>
                {weekday(day, "long")}
              </option>
            ))}
          </SelectField>
          <TextField
            label={t("time")}
            type="time"
            value={time.starts_at}
            onChange={({ target }) => change(index, { starts_at: target.value })}
          />
          <Button
            variant="ghost"
            aria-label={t("removeTime", { day: weekday(time.weekday, "long") })}
            disabled={times.length === 1}
            onClick={() => setTimes(times.filter((_, at) => at !== index))}
          >
            ✕
          </Button>
        </div>
      ))}
      {error && <p className="text-[13px] font-semibold text-danger">{error}</p>}
      {free !== undefined && (
        <Button
          variant="outline"
          size="sm"
          className="self-start"
          onClick={() => setTimes([...times, { weekday: free, starts_at: times[0].starts_at }])}
        >
          {t("addTime")}
        </Button>
      )}
    </fieldset>
  );
}

const timesError = (fields: Record<string, string | undefined>) =>
  Object.entries(fields).find(([name]) => name.startsWith("times"))?.[1];

export type EnrolLists = {
  countries: Country[];
  zones: Zones;
  courses: { id: number; title: string }[];
  plans: { id: number; name: string; prices: Prices }[];
};

const CURRENCY: Record<string, string> = { GB: "GBP", AE: "AED" };

function EnrolFields({
  trial,
  lists,
  fields,
}: {
  trial?: OpenTrial;
  lists: EnrolLists;
  fields: Record<string, string | undefined>;
}) {
  const t = useTranslations("academyAdmin");
  const [zone, setZone] = useState(trial?.timezone ?? lists.zones.AE[0]);
  return (
    <>
      {!trial && (
        <>
          <TextField label={t("parent")} name="name" error={fields.name} />
          <TextField label={t("phone")} name="phone" type="tel" placeholder="+971 50 123 4567" error={fields.phone} />
          <TextField label={t("email")} name="email" type="email" error={fields.email} />
          <SelectField label={t("language")} name="locale">
            <option value="bn">বাংলা</option>
            <option value="en">English</option>
          </SelectField>
        </>
      )}
      <div className="grid items-start gap-4 sm:grid-cols-2">
        <TextField label={t("student")} name="student_name" error={fields.student_name} />
        <TextField label={t("age")} name="student_age" type="number" defaultValue={trial?.student_age} error={fields.student_age} />
        <PlaceFields countries={lists.countries} zones={lists.zones} start={trial} onZone={setZone} error={fields.country} />
      </div>
      <SelectField label={t("course")} name="academy_course_id" defaultValue={trial?.academy_course_id}>
        {lists.courses.map(({ id, title }) => (
          <option key={id} value={id}>
            {title}
          </option>
        ))}
      </SelectField>
      <div className="grid items-start gap-4 sm:grid-cols-2">
        <SelectField label={t("plan")} name="academy_plan_id" error={fields.academy_plan_id}>
          {lists.plans.map(({ id, name, prices }) => (
            <option key={id} value={id}>
              {name} · ${prices.USD / 100}
            </option>
          ))}
        </SelectField>
        <SelectField label={t("currency")} name="currency" defaultValue={CURRENCY[trial?.country ?? ""] ?? "USD"}>
          {CURRENCIES.map((currency) => (
            <option key={currency}>{currency}</option>
          ))}
        </SelectField>
      </div>
      <TeacherField start={trial?.teacher} gender={trial?.teacher_gender} error={fields.tutor_profile_id} />
      <TimesField start={[]} zone={zone} error={timesError(fields)} />
      <TextField label={t("link")} name="meeting_link" type="url" defaultValue={trial?.meeting_link ?? ""} error={fields.meeting_link} />
      {(fields.name || fields.phone) && trial && (
        <p className="text-[13px] font-semibold text-danger">{fields.name ?? fields.phone}</p>
      )}
    </>
  );
}

export function EnrolStudent({ trial, lists }: { trial?: OpenTrial; lists: EnrolLists }) {
  const t = useTranslations("academyAdmin");
  return (
    <ActionDialog
      label={t("enrol")}
      name={trial && t("enrolOf", { name: trial.name })}
      submitLabel={t("enrolSend")}
      size={trial ? "sm" : "md"}
      send={({ times, ...values }) =>
        apiPost("/admin/academy/students", {
          ...(trial && { academy_trial_id: trial.id, name: trial.name, phone: trial.phone, email: trial.email, locale: trial.locale }),
          ...values,
          email: trial ? trial.email : values.email || null,
          times: JSON.parse(times),
        })
      }
    >
      {(fields) => <EnrolFields trial={trial} lists={lists} fields={fields} />}
    </ActionDialog>
  );
}

export function ChangeStudent({ student }: { student: Subscription }) {
  const t = useTranslations("academyAdmin");
  return (
    <ActionDialog
      label={t("change")}
      name={t("changeOf", { name: student.student_name })}
      submitLabel={t("save")}
      size="sm"
      variant="outline"
      send={({ tutor_profile_id, meeting_link, times }) =>
        apiSend("PUT", `/admin/academy/students/${student.id}`, { tutor_profile_id, meeting_link, times: JSON.parse(times) })
      }
    >
      {(fields) => (
        <>
          <TeacherField start={student.teacher} error={fields.tutor_profile_id} />
          <TimesField start={student.times} zone={student.timezone} error={timesError(fields)} />
          <TextField label={t("link")} name="meeting_link" type="url" defaultValue={student.meeting_link} error={fields.meeting_link} />
          <p className="text-[13px] text-muted">{t("changeText")}</p>
        </>
      )}
    </ActionDialog>
  );
}

export function MoveSession({ id, student, starts, zone }: { id: number; student: string; starts: string; zone: string }) {
  const t = useTranslations("academyAdmin");
  return (
    <ActionDialog
      label={t("move")}
      name={t("moveOf", { name: student })}
      submitLabel={t("save")}
      size="sm"
      variant="outline"
      send={({ starts }) => apiPost(`/admin/academy/classes/${id}/move`, { starts })}
    >
      {(fields) => <StartField zone={zone} start={clockIn(DHAKA, starts)} error={fields.starts} />}
    </ActionDialog>
  );
}

export type AdminPlan = {
  id: number;
  name_en: string;
  name_bn: string;
  days_per_week: number;
  classes: number;
  minutes: number;
  prices: Prices;
  is_popular: boolean;
  is_active: boolean;
};

const whole = (value: string) => (value === "" ? null : Math.round(Number(value)));
const cents = (value: string) => (value === "" ? null : Math.round(Number(value) * 100));

export function PlanForm({ plan }: { plan: AdminPlan }) {
  const t = useTranslations("academyAdmin");
  const form = useSave();
  return (
    <Card>
      <form
        method="post"
        noValidate
        className="flex flex-col gap-4"
        onSubmit={(event) => {
          event.preventDefault();
          const values = formValues(event.currentTarget);
          form.save(() =>
            apiSend("PUT", `/admin/academy/plans/${plan.id}`, {
              name_en: values.name_en,
              name_bn: values.name_bn,
              classes: whole(values.classes),
              minutes: whole(values.minutes),
              prices: Object.fromEntries(CURRENCIES.map((currency) => [currency, cents(values[currency])])),
              is_popular: values.is_popular === "on",
              is_active: values.is_active === "on",
            }),
          );
        }}
      >
        <h3 className="text-[17px] font-extrabold">{plan.name_en}</h3>
        <div className="grid items-start gap-4 sm:grid-cols-2">
          <TextField label={t("nameEn")} name="name_en" defaultValue={plan.name_en} error={form.fields.name_en} />
          <TextField label={t("nameBn")} name="name_bn" defaultValue={plan.name_bn} error={form.fields.name_bn} />
          <TextField label={t("classes")} name="classes" type="number" defaultValue={plan.classes} error={form.fields.classes} />
          <TextField label={t("minutes")} name="minutes" type="number" defaultValue={plan.minutes} error={form.fields.minutes} />
        </div>
        <div className="grid grid-cols-3 items-start gap-3">
          {CURRENCIES.map((currency) => (
            <TextField
              key={currency}
              label={currency}
              name={currency}
              inputMode="decimal"
              defaultValue={plan.prices[currency] / 100}
              error={form.fields[`prices.${currency}`]}
            />
          ))}
        </div>
        <div className="flex flex-wrap gap-x-6">
          <Checkbox name="is_popular" defaultChecked={plan.is_popular} label={t("popular")} />
          <Checkbox name="is_active" defaultChecked={plan.is_active} label={t("active")} />
        </div>
        <SaveBar state={form} />
      </form>
    </Card>
  );
}

export type AdminCourse = {
  id: number;
  title_en: string;
  title_bn: string;
  body_en: string;
  body_bn: string;
  ages_en: string;
  ages_bn: string;
  is_active: boolean;
};

export function CourseForm({ course }: { course: AdminCourse }) {
  const t = useTranslations("academyAdmin");
  return (
    <ActionDialog
      label={t("edit")}
      name={t("editOf", { name: course.title_en })}
      submitLabel={t("save")}
      size="sm"
      variant="outline"
      send={({ is_active, ...values }) =>
        apiSend("PUT", `/admin/academy/courses/${course.id}`, { ...values, is_active: is_active === "on" })
      }
    >
      {(fields) => (
        <>
          {(["en", "bn"] as const).map((language) => (
            <fieldset key={language} className="flex flex-col gap-3">
              <legend className="mb-2 font-extrabold">{language === "en" ? "English" : "বাংলা"}</legend>
              <TextField
                label={t("title")}
                name={`title_${language}`}
                defaultValue={course[`title_${language}`]}
                error={fields[`title_${language}`]}
              />
              <TextArea
                label={t("body")}
                name={`body_${language}`}
                rows={2}
                defaultValue={course[`body_${language}`]}
                error={fields[`body_${language}`]}
              />
              <TextField
                label={t("ages")}
                name={`ages_${language}`}
                defaultValue={course[`ages_${language}`]}
                error={fields[`ages_${language}`]}
              />
            </fieldset>
          ))}
          <Checkbox name="is_active" defaultChecked={course.is_active} label={t("active")} />
        </>
      )}
    </ActionDialog>
  );
}

const RATES = ["usd_rate", "gbp_rate", "aed_rate"] as const;
const RULES = ["trial_minutes", "notice_hours", "renew_days"] as const;
export type AcademyRules = Record<(typeof RATES)[number] | (typeof RULES)[number], number>;

export function RulesForm({ rules }: { rules: AcademyRules }) {
  const t = useTranslations("academyAdmin");
  const form = useSave();
  return (
    <Card>
      <form
        method="post"
        noValidate
        className="flex flex-col gap-4"
        onSubmit={(event) => {
          event.preventDefault();
          const values = formValues(event.currentTarget);
          form.save(() =>
            apiSend("PUT", "/admin/settings/academy", {
              ...Object.fromEntries(RATES.map((name) => [name, cents(values[name])])),
              ...Object.fromEntries(RULES.map((name) => [name, whole(values[name])])),
            }),
          );
        }}
      >
        <h2 className="text-[17px] font-extrabold">{t("rules")}</h2>
        <div className="grid items-start gap-4 sm:grid-cols-2 lg:grid-cols-3">
          {[...RATES, ...RULES].map((name) => (
            <TextField
              key={name}
              label={t(`rule.${name}`)}
              name={name}
              inputMode="decimal"
              defaultValue={name.endsWith("_rate") ? rules[name] / 100 : rules[name]}
              error={form.fields[name]}
            />
          ))}
        </div>
        <SaveBar state={form} />
      </form>
    </Card>
  );
}
