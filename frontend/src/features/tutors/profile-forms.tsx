"use client";

import { useState, type FormEvent } from "react";
import { useFormatter, useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { Badge, Card } from "@/components/ui/display";
import { Checkbox, Chip, SelectField, TextArea, TextField } from "@/components/ui/field";
import type { AreaNode } from "@/features/auth/register-form";
import { Notice } from "@/features/auth/parts";
import { SaveBar } from "@/features/save-bar";
import { useSave } from "@/features/use-save";
import { formValues } from "@/features/use-submit";
import { apiPost, apiSend } from "@/lib/api-client";
import { shrinkImage } from "@/lib/image";
import type { Mode, Option, Profile, Slot, SubjectOptions } from "./types";
import { dateOn, WEEK } from "./week";

const MODES: Mode[] = ["home", "online", "both"];
const SLOTS: Slot[] = ["morning", "afternoon", "evening"];

export function PhotoForm({ profile }: { profile: Profile }) {
  const t = useTranslations("profile");
  const form = useSave();

  async function send(file: File | undefined) {
    if (!file) return;
    form.save(async () => {
      const body = new FormData();
      body.append("photo", await shrinkImage(file, 1200));
      await apiPost("/tutor/photo", body);
    });
  }

  return (
    <div className="flex items-center gap-4">
      {profile.photo_url ? (
        // eslint-disable-next-line @next/next/no-img-element -- already small and square
        <img
          src={profile.photo_url}
          alt={t("photoOf", { name: profile.name })}
          className="size-20 rounded-full object-cover"
        />
      ) : (
        <span aria-hidden="true" className="size-20 rounded-full bg-surface-2" />
      )}
      <div className="flex flex-col gap-1.5">
        <label className="inline-flex min-h-11 cursor-pointer items-center self-start rounded-xl border border-line-strong px-4 text-[15px] font-bold focus-within:outline-3 focus-within:outline-accent has-disabled:opacity-50">
          <input
            type="file"
            accept="image/jpeg,image/png,image/webp"
            className="sr-only"
            disabled={form.pending || !form.ready}
            onChange={(event) => {
              send(event.target.files?.[0]);
              event.target.value = "";
            }}
          />
          {t(form.pending ? "uploading" : profile.photo_url ? "changePhoto" : "addPhoto")}
        </label>
        <p role="status" className="text-[13px] text-muted">
          {form.error ?? form.fields.photo ?? t("photoHint")}
        </p>
      </div>
    </div>
  );
}

export function BasicsForm({ profile }: { profile: Profile }) {
  const t = useTranslations("profile");
  const form = useSave();
  const [teacher, setTeacher] = useState(profile.is_school_teacher);

  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const { declaration, is_school_teacher, ...values } = formValues(event.currentTarget);
    form.save(() =>
      apiSend("PUT", "/tutor/profile", {
        ...values,
        is_school_teacher: is_school_teacher === "on",
        declaration: declaration === "on",
      }),
    );
  }

  return (
    <Card id="basics" className="flex scroll-mt-24 flex-col gap-5">
      <h2 className="text-[17px] font-extrabold">{t("steps.basic")}</h2>
      <PhotoForm profile={profile} />
      <form onSubmit={onSubmit} noValidate className="flex flex-col gap-4">
        <TextField
          label={t("headline")}
          name="headline"
          maxLength={120}
          placeholder={t("headlineExample")}
          defaultValue={profile.headline ?? ""}
          error={form.fields.headline}
        />
        <TextArea
          label={t("about")}
          name="about"
          hint={t("aboutHint")}
          maxLength={1500}
          defaultValue={profile.about ?? ""}
          error={form.fields.about}
        />
        <div className="grid items-start gap-4 sm:grid-cols-2">
          <TextField
            label={t("institution")}
            name="institution"
            defaultValue={profile.institution ?? ""}
            error={form.fields.institution}
          />
          <TextField
            label={t("qualification")}
            name="qualification"
            defaultValue={profile.qualification ?? ""}
            error={form.fields.qualification}
          />
          <TextField
            label={t("experience")}
            name="experience_years"
            type="number"
            min={0}
            max={60}
            defaultValue={profile.experience_years ?? ""}
            error={form.fields.experience_years}
          />
          <SelectField
            label={t("teachMode")}
            name="teach_mode"
            defaultValue={profile.teach_mode ?? ""}
            error={form.fields.teach_mode}
          >
            <option value="" disabled>
              {t("choose")}
            </option>
            {MODES.map((mode) => (
              <option key={mode} value={mode}>
                {t(`modes.${mode}`)}
              </option>
            ))}
          </SelectField>
        </div>
        <div>
          <Checkbox
            name="is_school_teacher"
            label={t("schoolTeacher")}
            checked={teacher}
            onChange={(event) => setTeacher(event.target.checked)}
          />
          {teacher && (
            <Checkbox
              name="declaration"
              label={t("declaration")}
              defaultChecked={profile.declaration_signed}
            />
          )}
          {form.fields.declaration && (
            <p role="alert" className="text-[13px] font-semibold text-danger">
              {form.fields.declaration}
            </p>
          )}
        </div>
        <SaveBar state={form} />
      </form>
    </Card>
  );
}

type SubjectRow = {
  category_id: number;
  name: string;
  salary: string;
  class_level_ids: number[];
  curriculum_ids: number[];
};

const flip = (ids: number[], id: number) =>
  ids.includes(id) ? ids.filter((item) => item !== id) : [...ids, id];

export function SubjectsForm({
  profile,
  options,
}: {
  profile: Profile;
  options: SubjectOptions;
}) {
  const t = useTranslations("profile");
  const form = useSave();
  const [rows, setRows] = useState<SubjectRow[]>(() =>
    profile.subjects.map((subject) => ({
      category_id: subject.category_id,
      name: subject.name,
      salary: subject.salary_minor === null ? "" : String(subject.salary_minor / 100),
      class_level_ids: subject.class_levels.map(({ id }) => id),
      curriculum_ids: subject.curricula.map(({ id }) => id),
    })),
  );
  const change = (id: number, values: Partial<SubjectRow>) =>
    setRows(rows.map((row) => (row.category_id === id ? { ...row, ...values } : row)));

  function add(id: number) {
    const skill = options.categories.flatMap(({ skills }) => skills).find((item) => item.id === id);
    if (!skill) return;
    setRows([
      ...rows,
      { category_id: id, name: skill.name, salary: "", class_level_ids: [], curriculum_ids: [] },
    ]);
  }

  function onSubmit(event: FormEvent) {
    event.preventDefault();
    form.save(() =>
      apiSend("PUT", "/tutor/subjects", {
        subjects: rows.map(({ category_id, salary, class_level_ids, curriculum_ids }) => ({
          category_id,
          salary_minor: salary.trim() === "" ? null : Math.round(Number(salary) * 100),
          class_level_ids,
          curriculum_ids,
        })),
      }),
    );
  }

  return (
    <Card id="subjects" className="scroll-mt-24">
      <h2 className="mb-4 text-[17px] font-extrabold">{t("steps.subjects")}</h2>
      <form onSubmit={onSubmit} noValidate className="flex flex-col gap-5">
        {rows.map((row) => (
          <fieldset
            key={row.category_id}
            className="flex flex-col gap-4 rounded-2xl border border-line p-4"
          >
            <legend className="px-1 font-extrabold">{row.name}</legend>
            <Choices
              label={t("classes")}
              options={options.class_levels}
              chosen={row.class_level_ids}
              onChange={(class_level_ids) => change(row.category_id, { class_level_ids })}
            />
            <Choices
              label={t("curricula")}
              options={options.curricula}
              chosen={row.curriculum_ids}
              onChange={(curriculum_ids) => change(row.category_id, { curriculum_ids })}
            />
            <div className="flex flex-wrap items-end justify-between gap-3">
              <TextField
                label={t("salary")}
                inputMode="numeric"
                placeholder="6000"
                value={row.salary}
                onChange={(event) => change(row.category_id, { salary: event.target.value })}
              />
              <Button
                variant="ghost"
                aria-label={t("removeSubject", { name: row.name })}
                onClick={() =>
                  setRows(rows.filter(({ category_id }) => category_id !== row.category_id))
                }
              >
                {t("remove")}
              </Button>
            </div>
          </fieldset>
        ))}
        {rows.length < 15 && (
          <SelectField
            label={t("addSubject")}
            value=""
            onChange={(event) => add(Number(event.target.value))}
          >
            <option value="">{t("choose")}</option>
            {options.categories.map((category) => (
              <optgroup key={category.id} label={category.name}>
                {category.skills
                  .filter(({ id }) => !rows.some((row) => row.category_id === id))
                  .map(({ id, name }) => (
                    <option key={id} value={id}>
                      {name}
                    </option>
                  ))}
              </optgroup>
            ))}
          </SelectField>
        )}
        <SaveBar state={form} summary />
      </form>
    </Card>
  );
}

function Choices({
  label,
  options,
  chosen,
  onChange,
}: {
  label: string;
  options: Option[];
  chosen: number[];
  onChange: (ids: number[]) => void;
}) {
  return (
    <div role="group" aria-label={label} className="flex flex-col gap-2">
      <span className="text-sm font-bold">{label}</span>
      <div className="flex flex-wrap gap-2">
        {options.map(({ id, name }) => (
          <Chip
            key={id}
            label={name}
            checked={chosen.includes(id)}
            onChange={() => onChange(flip(chosen, id))}
          />
        ))}
      </div>
    </div>
  );
}

export function ScheduleForm({ profile, cities }: { profile: Profile; cities: AreaNode[] }) {
  const t = useTranslations("profile");
  const format = useFormatter();
  const form = useSave();
  const [areaIds, setAreaIds] = useState(() => profile.areas.map(({ id }) => id));
  const [free, setFree] = useState(
    () => new Set(profile.availability.map(({ weekday, slot }) => `${weekday}-${slot}`)),
  );
  // 4 January 2026 was a Sunday.
  const day = (weekday: number) =>
    format.dateTime(dateOn(weekday), {
      weekday: "short",
      timeZone: "UTC",
    });

  function flipSlot(key: string) {
    const next = new Set(free);
    if (!next.delete(key)) next.add(key);
    setFree(next);
  }

  function onSubmit(event: FormEvent) {
    event.preventDefault();
    form.save(() =>
      apiSend("PUT", "/tutor/schedule", {
        area_ids: areaIds,
        availability: [...free].map((key) => {
          const [weekday, slot] = key.split("-");
          return { weekday: Number(weekday), slot };
        }),
      }),
    );
  }

  return (
    <Card id="schedule" className="scroll-mt-24">
      <h2 className="mb-1 text-[17px] font-extrabold">{t("steps.schedule")}</h2>
      <p className="mb-4 text-[13px] text-muted">{t("areasHint")}</p>
      <form onSubmit={onSubmit} noValidate className="flex flex-col gap-5">
        {profile.teach_mode !== "online" &&
          cities.map((city) => (
            <details key={city.id} open={city.children.some(contains(areaIds)) || undefined}>
              <summary className="min-h-11 py-2 font-extrabold">{city.name}</summary>
              <div className="flex flex-col gap-4 pt-2">
                {city.children.map((area) =>
                  area.children.length ? (
                    <Choices
                      key={area.id}
                      label={area.name}
                      options={area.children}
                      chosen={areaIds}
                      onChange={setAreaIds}
                    />
                  ) : null,
                )}
                <Choices
                  label={t("otherAreas")}
                  options={city.children.filter(({ children }) => !children.length)}
                  chosen={areaIds}
                  onChange={setAreaIds}
                />
              </div>
            </details>
          ))}
        <div className="relative overflow-x-auto">
          <table className="w-full min-w-[420px] text-center text-sm">
            <caption className="mb-2 text-left font-bold">{t("freeTimes")}</caption>
            <thead>
              <tr>
                <td />
                {WEEK.map((weekday) => (
                  <th key={weekday} scope="col" className="pb-2 font-bold">
                    {day(weekday)}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {SLOTS.map((slot) => (
                <tr key={slot}>
                  <th scope="row" className="pr-3 text-left font-semibold text-muted">
                    {t(`slots.${slot}`)}
                  </th>
                  {WEEK.map((weekday) => {
                    const key = `${weekday}-${slot}`;
                    return (
                      <td key={weekday} className="p-1">
                        <label className="mx-auto flex size-11 cursor-pointer items-center justify-center rounded-lg border border-line-strong has-checked:border-primary has-checked:bg-primary has-checked:text-on-primary has-focus-visible:outline-3 has-focus-visible:outline-accent">
                          <input
                            type="checkbox"
                            className="sr-only"
                            aria-label={`${day(weekday)}, ${t(`slots.${slot}`)}`}
                            checked={free.has(key)}
                            onChange={() => flipSlot(key)}
                          />
                          <span aria-hidden="true">{free.has(key) ? "✓" : ""}</span>
                        </label>
                      </td>
                    );
                  })}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        <SaveBar state={form} summary />
      </form>
    </Card>
  );
}

const contains = (ids: number[]) =>
  function check(area: AreaNode): boolean {
    return ids.includes(area.id) || area.children.some(check);
  };

export function ReferencesForm({ profile }: { profile: Profile }) {
  const t = useTranslations("profile");
  const form = useSave();
  const removal = useSave();

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const target = event.currentTarget;
    const done = await form.save(() => apiPost("/tutor/references", formValues(target)));
    if (done) target.reset();
  }

  return (
    <Card id="references" className="flex scroll-mt-24 flex-col gap-4">
      <div>
        <h2 className="text-[17px] font-extrabold">{t("references")}</h2>
        <p className="mt-1 text-[13px] text-muted">{t("referencesHint")}</p>
      </div>
      {removal.error && <Notice tone="error">{removal.error}</Notice>}
      {profile.references.map((person) => (
        <div key={person.id} className="flex items-center justify-between gap-3 text-sm">
          <span>
            <b>{person.name}</b> · {person.relation} · <span dir="ltr">{person.phone}</span>
          </span>
          {person.called ? (
            <Badge tone="success">{t("called")}</Badge>
          ) : (
            <Button
              size="sm"
              variant="ghost"
              disabled={removal.pending}
              aria-label={t("removeReference", { name: person.name })}
              onClick={() =>
                removal.save(() => apiSend("DELETE", `/tutor/references/${person.id}`))
              }
            >
              {t("remove")}
            </Button>
          )}
        </div>
      ))}
      <form onSubmit={onSubmit} noValidate className="flex flex-col gap-4">
        <div className="grid items-start gap-4 sm:grid-cols-3">
          <TextField label={t("referenceName")} name="name" error={form.fields.name} />
          <TextField
            label={t("referencePhone")}
            name="phone"
            type="tel"
            placeholder="01XXXXXXXXX"
            error={form.fields.phone}
          />
          <TextField
            label={t("relation")}
            name="relation"
            placeholder={t("relationExample")}
            error={form.fields.relation}
          />
        </div>
        <SaveBar state={form} label={t("addReference")} />
      </form>
    </Card>
  );
}
