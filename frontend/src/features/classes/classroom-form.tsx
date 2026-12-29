"use client";

import { useState, type FormEvent } from "react";
import { useLocale, useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/display";
import { Chip, SelectField, Switch, TextArea, TextField } from "@/components/ui/field";
import { Notice } from "@/features/auth/parts";
import type { SubjectOptions } from "@/features/tutors/types";
import { formValues, useSubmit } from "@/features/use-submit";
import { useRouter } from "@/i18n/navigation";
import { apiSend } from "@/lib/api-client";
import { formatMoney, formatNumber } from "@/lib/format";
import { useWeekTime } from "./parts";
import type { Audience, ClassroomStatus, Time } from "./types";

export type TeachingRules = { teacher_percent: number; listing_fee_minor: number; payout_day: number };

export type EditableClassroom = {
  id: number;
  title: string;
  about: string | null;
  audience: Audience;
  is_recorded: boolean;
  seats: number;
  fee_minor: number;
  starts_on: string;
  status: ClassroomStatus;
  chapters: number | null;
  chapters_done: number;
  category_id: number;
  class_level_id: number | null;
  times: Time[];
};

type Row = Time & { key: number };

const AUDIENCES = ["mixed", "girls", "boys"] as const;

/** Opens a classroom, or changes one. A running class keeps what students paid for. */
export function ClassroomForm({
  classroom,
  subjects,
  rules,
  girls,
}: {
  classroom?: EditableClassroom;
  subjects: SubjectOptions;
  rules: TeachingRules;
  /** Girls-only classes need a female teacher. */
  girls: boolean;
}) {
  const t = useTranslations("classes.form");
  const audiences = useTranslations("classes.audience");
  const locale = useLocale();
  const router = useRouter();
  const { weekday } = useWeekTime();
  const { submit, ready, pending, error, fields } = useSubmit();
  const running = classroom?.status === "live" || classroom?.status === "paused";
  const [seats, setSeats] = useState(String(classroom?.seats ?? 25));
  const [fee, setFee] = useState(classroom ? String(classroom.fee_minor / 100) : "");
  const [times, setTimes] = useState<Row[]>(() =>
    (classroom?.times ?? [{ weekday: 0, starts_at: "19:00", minutes: 60 }]).map((time, key) => ({ ...time, key })),
  );
  const number = (value: number) => formatNumber(value, locale);
  const earn = Math.floor(((Number(seats) || 0) * (Number(fee) || 0) * rules.teacher_percent) / 100);
  const timesError = Object.entries(fields).find(([name]) => name.startsWith("times"))?.[1];

  const change = (key: number, values: Partial<Time>) =>
    setTimes(times.map((time) => (time.key === key ? { ...time, ...values } : time)));

  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const values = formValues(event.currentTarget);
    submit(async () => {
      const body = {
        title: values.title,
        about: values.about || null,
        category_id: running ? classroom!.category_id : Number(values.category_id) || null,
        class_level_id: running ? classroom!.class_level_id : Number(values.class_level_id) || null,
        audience: running ? classroom!.audience : values.audience,
        is_recorded: values.is_recorded === "on",
        seats: Number(seats),
        fee_minor: Math.round(Number(fee) * 100),
        starts_on: running ? classroom!.starts_on : values.starts_on,
        chapters: values.chapters ? Number(values.chapters) : null,
        chapters_done: values.chapters_done ? Number(values.chapters_done) : 0,
        times: times.map(({ weekday, starts_at, minutes }) => ({ weekday, starts_at, minutes })),
      };
      const answer = await apiSend<{ data: { id: number } } | undefined>(
        classroom ? "PUT" : "POST",
        `/teacher/classrooms${classroom ? `/${classroom.id}` : ""}`,
        body,
      );
      router.push(`/teacher/classrooms/${classroom?.id ?? answer!.data.id}`);
      router.refresh();
    });
  }

  return (
    <form
      method="post"
      noValidate
      onSubmit={onSubmit}
      className="grid items-start gap-5 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]"
    >
      <div className="flex min-w-0 flex-col gap-5">
        {running && <Notice tone="info">{t("fixed")}</Notice>}
        <Card className="flex flex-col gap-4">
          <h2 className="text-[17px] font-extrabold">{t("topic")}</h2>
          <TextField
            label={t("title")}
            hint={t("titleHint")}
            name="title"
            maxLength={120}
            defaultValue={classroom?.title}
            error={fields.title}
          />
          <TextArea
            label={t("about")}
            name="about"
            rows={5}
            maxLength={3000}
            defaultValue={classroom?.about ?? ""}
            error={fields.about}
          />
          <div className="grid items-start gap-4 sm:grid-cols-2">
            <SelectField
              label={t("subject")}
              name="category_id"
              defaultValue={classroom?.category_id ?? ""}
              disabled={running}
              error={fields.category_id}
            >
              <option value="" />
              {subjects.categories.map((category) => (
                <optgroup key={category.id} label={category.name}>
                  {category.skills.map(({ id, name }) => (
                    <option key={id} value={id}>
                      {name}
                    </option>
                  ))}
                </optgroup>
              ))}
            </SelectField>
            <SelectField
              label={t("level")}
              name="class_level_id"
              defaultValue={classroom?.class_level_id ?? ""}
              disabled={running}
              error={fields.class_level_id}
            >
              <option value="" />
              {subjects.class_levels.map(({ id, name }) => (
                <option key={id} value={id}>
                  {name}
                </option>
              ))}
            </SelectField>
            <TextField
              label={t("chapters")}
              name="chapters"
              type="number"
              min={1}
              defaultValue={classroom?.chapters ?? ""}
              error={fields.chapters}
            />
            {classroom && (
              <TextField
                label={t("done")}
                name="chapters_done"
                type="number"
                min={0}
                defaultValue={classroom.chapters_done}
                error={fields.chapters_done}
              />
            )}
          </div>
          <fieldset>
            <legend className="mb-2 text-sm font-bold">{t("audience")}</legend>
            <div className="flex flex-wrap gap-2">
              {AUDIENCES.map((audience) => (
                <Chip
                  key={audience}
                  type="radio"
                  name="audience"
                  value={audience}
                  label={audiences(audience)}
                  defaultChecked={(classroom?.audience ?? "mixed") === audience}
                  disabled={running || (audience === "girls" && !girls)}
                />
              ))}
            </div>
            <p className="mt-2 text-[13px] text-muted">{t("audienceNote")}</p>
          </fieldset>
        </Card>
        <Card className="flex flex-col gap-4">
          <h2 className="text-[17px] font-extrabold">{t("when")}</h2>
          <TextField
            label={t("starts")}
            name="starts_on"
            type="date"
            className="sm:max-w-60"
            defaultValue={classroom?.starts_on}
            disabled={running}
            error={fields.starts_on}
          />
          <h3 className="text-sm font-bold">{t("times")}</h3>
          {times.map((time, index) => (
            <div
              key={time.key}
              role="group"
              aria-label={`${t("time")} ${number(index + 1)}`}
              className="grid grid-cols-2 items-end gap-3 sm:grid-cols-[1.3fr_1fr_1fr_auto]"
            >
              <SelectField
                label={t("day")}
                value={time.weekday}
                onChange={(event) => change(time.key, { weekday: Number(event.target.value) })}
              >
                {[6, 0, 1, 2, 3, 4, 5].map((day) => (
                  <option key={day} value={day}>
                    {weekday(day, "long")}
                  </option>
                ))}
              </SelectField>
              <TextField
                label={t("time")}
                type="time"
                value={time.starts_at}
                onChange={(event) => change(time.key, { starts_at: event.target.value })}
              />
              <TextField
                label={t("minutes")}
                type="number"
                min={20}
                max={240}
                value={time.minutes || ""}
                onChange={(event) => change(time.key, { minutes: Number(event.target.value) })}
              />
              <Button
                variant="ghost"
                className="min-h-12"
                aria-label={t("removeTime", { n: number(index + 1) })}
                disabled={times.length === 1}
                onClick={() => setTimes(times.filter(({ key }) => key !== time.key))}
              >
                ✕
              </Button>
            </div>
          ))}
          {timesError && <Notice tone="error">{timesError}</Notice>}
          <Button
            variant="outline"
            size="sm"
            className="self-start"
            disabled={times.length >= 14}
            onClick={() =>
              setTimes([
                ...times,
                { ...times[times.length - 1], weekday: (times[times.length - 1].weekday + 2) % 7, key: Math.max(...times.map(({ key }) => key)) + 1 },
              ])
            }
          >
            {t("addTime")}
          </Button>
        </Card>
      </div>
      <Card className="flex flex-col gap-4 xl:sticky xl:top-5">
        <h2 className="text-[17px] font-extrabold">{t("price")}</h2>
        <TextField
          label={t("seats")}
          type="number"
          min={1}
          max={100}
          value={seats}
          onChange={(event) => setSeats(event.target.value)}
          error={fields.seats}
        />
        <TextField
          label={t("fee")}
          type="number"
          min={100}
          value={fee}
          disabled={running}
          onChange={(event) => setFee(event.target.value)}
          error={fields.fee_minor}
        />
        <Switch
          name="is_recorded"
          label={t("recorded")}
          note={t("recordedNote")}
          defaultChecked={classroom?.is_recorded ?? true}
        />
        <div className="rounded-2xl bg-primary-soft p-4 text-primary-ink" aria-live="polite">
          <p className="text-[13px] font-bold">{t("earn")}</p>
          <p className="text-[28px] font-extrabold">{formatMoney(earn * 100, "BDT", locale)}</p>
          <p className="text-[13px]">
            {t("earnNote", { percent: number(rules.teacher_percent), rest: number(100 - rules.teacher_percent) })}
          </p>
        </div>
        {!running && rules.listing_fee_minor > 0 && (
          <p className="text-[13px] text-muted">
            {t("listing", { fee: formatMoney(rules.listing_fee_minor, "BDT", locale) })}
          </p>
        )}
        {error && <Notice tone="error">{error}</Notice>}
        <Button type="submit" size="lg" loading={pending} disabled={!ready}>
          {t(classroom ? "update" : "save")}
        </Button>
      </Card>
    </form>
  );
}
