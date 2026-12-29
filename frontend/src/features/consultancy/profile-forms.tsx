"use client";

import { useState } from "react";
import { useFormatter, useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { Badge, Card } from "@/components/ui/display";
import { Chip, SelectField, TextArea, TextField } from "@/components/ui/field";
import { FileUpload } from "@/components/ui/file-upload";
import { Notice } from "@/features/auth/parts";
import { useWeekTime } from "@/features/classes/parts";
import type { Time } from "@/features/classes/types";
import { SaveBar } from "@/features/save-bar";
import { useSave } from "@/features/use-save";
import { apiPost, apiSend } from "@/lib/api-client";
import { shrinkImage } from "@/lib/image";
import { ExpertBadge } from "./parts";
import {
  LANGUAGES,
  LENGTHS,
  MODES,
  PAPERS,
  type ConsultantStatus,
  type Credential,
  type Language,
  type Mode,
  type Proof,
} from "./types";

type Hours = Pick<Time, "weekday" | "starts_at"> & { ends_at: string };

export type ExpertProfile = {
  slug: string;
  consult_category_id: number | null;
  title: string | null;
  focus: string | null;
  about: string | null;
  languages: Language[] | null;
  modes: Mode[] | null;
  fee_minor: number | null;
  minutes: number | null;
  status: ConsultantStatus;
  staff_note: string | null;
  gender: "female" | "male" | null;
  credentials: Credential[];
  times: Hours[];
  days_off: string[];
  categories: { id: number; name: string; proof: Proof; commission_percent: number }[];
};

/** The first message for a field that is a list. */
const listError = (fields: Record<string, string>, name: string) =>
  Object.entries(fields).find(([key]) => key === name || key.startsWith(`${name}.`))?.[1];

export function ProfileForm({ profile }: { profile: ExpertProfile }) {
  const t = useTranslations("consultant");
  const all = useTranslations("consult");
  const form = useSave();
  const [category, setCategory] = useState(String(profile.consult_category_id ?? ""));
  const percent = profile.categories.find(({ id }) => String(id) === category)?.commission_percent;
  return (
    <Card>
      <form
        method="post"
        noValidate
        className="flex flex-col gap-4"
        onSubmit={(event) => {
          event.preventDefault();
          const data = new FormData(event.currentTarget);
          const fee = Number(data.get("fee"));
          form.save(() =>
            apiSend("PUT", "/consultant/profile", {
              ...Object.fromEntries(["gender", "title", "focus", "about"].map((name) => [name, data.get(name) || null])),
              consult_category_id: Number(category) || null,
              languages: data.getAll("languages"),
              modes: data.getAll("modes"),
              fee_minor: fee > 0 ? Math.round(fee * 100) : null,
              minutes: Number(data.get("minutes")),
            }),
          );
        }}
      >
        <h2 className="text-[17px] font-extrabold">{t("about")}</h2>
        <div className="grid items-start gap-4 sm:grid-cols-2">
          <SelectField
            label={t("category")}
            name="category"
            value={category}
            onChange={({ target }) => setCategory(target.value)}
            hint={percent !== undefined && t("commission", { percent })}
            error={form.fields.consult_category_id}
          >
            <option value="">{t("choose")}</option>
            {profile.categories.map(({ id, name }) => (
              <option key={id} value={id}>
                {name}
              </option>
            ))}
          </SelectField>
          <SelectField label={t("gender")} name="gender" defaultValue={profile.gender ?? ""} error={form.fields.gender}>
            <option value="">{t("choose")}</option>
            <option value="female">{t("female")}</option>
            <option value="male">{t("male")}</option>
          </SelectField>
          <TextField
            label={t("title")}
            hint={t("titleHint")}
            name="title"
            maxLength={100}
            defaultValue={profile.title ?? ""}
            error={form.fields.title}
          />
          <TextField
            label={t("focus")}
            hint={t("focusHint")}
            name="focus"
            maxLength={160}
            defaultValue={profile.focus ?? ""}
            error={form.fields.focus}
          />
        </div>
        <TextArea
          label={t("aboutYou")}
          name="about"
          rows={5}
          maxLength={1500}
          defaultValue={profile.about ?? ""}
          error={form.fields.about}
        />
        <div className="grid items-start gap-4 sm:grid-cols-2">
          <fieldset>
            <legend className="mb-2 text-sm font-bold">{t("languages")}</legend>
            <div className="flex flex-wrap gap-2">
              {LANGUAGES.map((item) => (
                <Chip
                  key={item}
                  name="languages"
                  value={item}
                  defaultChecked={(profile.languages ?? ["bn"]).includes(item)}
                  label={all(`languages.${item}`)}
                />
              ))}
            </div>
            <Problem text={listError(form.fields, "languages")} />
          </fieldset>
          <fieldset>
            <legend className="mb-2 text-sm font-bold">{t("modes")}</legend>
            <div className="flex flex-wrap gap-2">
              {MODES.map((item) => (
                <Chip
                  key={item}
                  name="modes"
                  value={item}
                  defaultChecked={(profile.modes ?? MODES).includes(item)}
                  label={all(`modes.${item}`)}
                />
              ))}
            </div>
            <Problem text={listError(form.fields, "modes")} />
          </fieldset>
          <TextField
            label={t("fee")}
            hint={t("feeHint")}
            name="fee"
            inputMode="numeric"
            defaultValue={profile.fee_minor === null ? "" : profile.fee_minor / 100}
            error={form.fields.fee_minor}
          />
          <SelectField label={t("minutes")} name="minutes" defaultValue={profile.minutes ?? 45} error={form.fields.minutes}>
            {LENGTHS.map((length) => (
              <option key={length} value={length}>
                {all("minutes", { count: length })}
              </option>
            ))}
          </SelectField>
        </div>
        <SaveBar state={form} />
      </form>
    </Card>
  );
}

function Problem({ text }: { text?: string }) {
  return (
    text && (
      <p role="alert" className="mt-1.5 text-[13px] font-semibold text-danger">
        {text}
      </p>
    )
  );
}

/** Weekly hours and single days off. */
export function TimesForm({ times, daysOff }: { times: Hours[]; daysOff: string[] }) {
  const t = useTranslations("consultant");
  const format = useFormatter();
  const { weekday } = useWeekTime();
  const form = useSave();
  const [rows, setRows] = useState(times.map((time, key) => ({ ...time, key })));
  const [days, setDays] = useState(daysOff);
  const [day, setDay] = useState("");
  const change = (key: number, value: Partial<Hours>) =>
    setRows((old) => old.map((row) => (row.key === key ? { ...row, ...value } : row)));
  const dayName = (value: string) => format.dateTime(new Date(value), { dateStyle: "medium", timeZone: "UTC" });
  return (
    <Card>
      <form
        method="post"
        noValidate
        className="flex flex-col gap-4"
        onSubmit={(event) => {
          event.preventDefault();
          form.save(() =>
            apiSend("PUT", "/consultant/times", {
              times: rows.map(({ weekday, starts_at, ends_at }) => ({ weekday, starts_at, ends_at })),
              days_off: days,
            }),
          );
        }}
      >
        <div>
          <h2 className="text-[17px] font-extrabold">{t("times")}</h2>
          <p className="text-[13px] text-muted">{t("timesText")}</p>
        </div>
        {rows.map((row, index) => (
          <fieldset key={row.key} className="flex flex-wrap items-end gap-2.5 border-b border-line pb-4">
            <legend className="sr-only">{t("timeOf", { number: index + 1 })}</legend>
            <SelectField
              label={t("day")}
              value={row.weekday}
              onChange={({ target }) => change(row.key, { weekday: Number(target.value) })}
            >
              {[6, 0, 1, 2, 3, 4, 5].map((item) => (
                <option key={item} value={item}>
                  {weekday(item, "long")}
                </option>
              ))}
            </SelectField>
            <TextField
              label={t("from")}
              type="time"
              value={row.starts_at}
              onChange={({ target }) => change(row.key, { starts_at: target.value })}
            />
            <TextField
              label={t("to")}
              type="time"
              value={row.ends_at}
              onChange={({ target }) => change(row.key, { ends_at: target.value })}
            />
            <Button
              variant="ghost"
              aria-label={t("removeTime", { number: index + 1 })}
              onClick={() => setRows((old) => old.filter(({ key }) => key !== row.key))}
            >
              {t("remove")}
            </Button>
          </fieldset>
        ))}
        <Problem text={listError(form.fields, "times")} />
        <Button
          variant="outline"
          size="sm"
          className="self-start"
          disabled={rows.length >= 21}
          onClick={() =>
            setRows((old) => {
              const last = old.at(-1);
              const key = Math.max(-1, ...old.map((row) => row.key)) + 1;
              return [
                ...old,
                {
                  key,
                  weekday: last ? (last.weekday + 1) % 7 : 0,
                  starts_at: last?.starts_at ?? "17:00",
                  ends_at: last?.ends_at ?? "21:00",
                },
              ];
            })
          }
        >
          {t("addTime")}
        </Button>
        <div className="flex flex-wrap items-end gap-2.5">
          <TextField
            label={t("dayOff")}
            hint={t("dayOffHint")}
            type="date"
            value={day}
            onChange={({ target }) => setDay(target.value)}
          />
          <Button
            variant="outline"
            className="mb-6"
            disabled={!day || days.includes(day)}
            onClick={() => {
              setDays([...days, day].sort());
              setDay("");
            }}
          >
            {t("addDay")}
          </Button>
        </div>
        {days.length > 0 && (
          <ul className="flex flex-wrap gap-2">
            {days.map((item) => (
              <li key={item} className="inline-flex items-center gap-1 rounded-full bg-surface-2 pl-3.5 text-sm font-semibold">
                {dayName(item)}
                <button
                  type="button"
                  aria-label={t("removeDay", { day: dayName(item) })}
                  onClick={() => setDays(days.filter((other) => other !== item))}
                  className="size-10 rounded-full font-bold"
                >
                  ✕
                </button>
              </li>
            ))}
          </ul>
        )}
        <SaveBar state={form} label={t("saveTimes")} />
      </form>
    </Card>
  );
}

export function CredentialsCard({ profile }: { profile: ExpertProfile }) {
  const t = useTranslations("consultant");
  const all = useTranslations("consult");
  const upload = useSave();
  const send = useSave();
  const [file, setFile] = useState<File | null>(null);
  const { status, credentials } = profile;
  const open = status === "draft" || status === "returned";
  const proof = profile.categories.find(({ id }) => id === profile.consult_category_id)?.proof ?? "none";
  return (
    <Card className="flex flex-col gap-4">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2 className="text-[17px] font-extrabold">{t("papers")}</h2>
          <p className="text-[13px] text-muted">{t("papersText")}</p>
        </div>
        <ExpertBadge status={status} />
      </div>
      {profile.staff_note && <Notice tone="info">{profile.staff_note}</Notice>}
      {proof !== "none" && <Notice tone="info">{t("needed", { paper: all(`papers.${proof}`) })}</Notice>}
      {credentials.length > 0 && (
        <ul className="divide-y divide-line">
          {credentials.map((paper) => (
            <li key={paper.id} className="flex flex-wrap items-center gap-3 py-3 text-sm">
              <Badge tone="primary">{all(`papers.${paper.kind}`)}</Badge>
              <span className="min-w-0 flex-1 break-words">
                <b>{paper.title}</b> {paper.number}
              </span>
              {open && (
                <Button
                  size="sm"
                  variant="ghost"
                  aria-label={t("removePaper", { title: paper.title })}
                  disabled={upload.pending}
                  onClick={() => upload.save(() => apiSend("DELETE", `/consultant/credentials/${paper.id}`))}
                >
                  {t("remove")}
                </Button>
              )}
            </li>
          ))}
        </ul>
      )}
      {credentials.length < 6 && (
        <form
          // A new key empties the form once the paper is on the list above.
          key={credentials.length}
          method="post"
          noValidate
          className="flex flex-col gap-4 border-t border-line pt-4"
          onSubmit={(event) => {
            event.preventDefault();
            const body = new FormData(event.currentTarget);
            upload.save(async () => {
              if (file) body.set("file", await shrinkImage(file));
              else body.delete("file");
              await apiPost("/consultant/credentials", body);
              setFile(null);
            });
          }}
        >
          {upload.error && <Notice tone="error">{upload.error}</Notice>}
          <div className="grid items-start gap-4 sm:grid-cols-3">
            <SelectField label={t("paper")} name="kind" defaultValue={proof === "none" ? "degree" : proof}>
              {PAPERS.map((kind) => (
                <option key={kind} value={kind}>
                  {all(`papers.${kind}`)}
                </option>
              ))}
            </SelectField>
            <TextField label={t("paperTitle")} hint={t("paperTitleHint")} name="title" error={upload.fields.title} />
            <TextField label={t("paperNumber")} name="number" error={upload.fields.number} />
          </div>
          <FileUpload
            label={t("paperFile")}
            hint={t("paperFileHint")}
            accept="image/jpeg,image/png,image/webp,application/pdf"
            onSelect={setFile}
          />
          <Problem text={upload.fields.file} />
          <Button type="submit" variant="outline" className="self-start" loading={upload.pending} disabled={!upload.ready}>
            {t("addPaper")}
          </Button>
        </form>
      )}
      {open && (
        <div className="flex flex-col items-start gap-3 border-t border-line pt-4">
          {send.error && <Notice tone="error">{send.error}</Notice>}
          <Button loading={send.pending} disabled={!send.ready} onClick={() => send.save(() => apiPost("/consultant/submit"))}>
            {t("submit")}
          </Button>
          <p className="text-[13px] text-muted">{t("submitText")}</p>
        </div>
      )}
    </Card>
  );
}
