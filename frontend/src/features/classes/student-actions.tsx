"use client";

import { useEffect, useRef, useState, type FormEvent } from "react";
import { useLocale, useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/display";
import { SelectField, TextArea, TextField } from "@/components/ui/field";
import { FileUpload } from "@/components/ui/file-upload";
import { ActionDialog } from "@/features/action-dialog";
import { Notice } from "@/features/auth/parts";
import { SaveBar } from "@/features/save-bar";
import { useSave } from "@/features/use-save";
import { formValues, useSubmit } from "@/features/use-submit";
import { useRouter } from "@/i18n/navigation";
import { apiPost, apiSend } from "@/lib/api-client";
import { cn } from "@/lib/cn";
import { formatMoney, formatNumber } from "@/lib/format";
import { shrinkImage } from "@/lib/image";
import { useWhen } from "./parts";
import type { Seat } from "./types";

export function PayMonth({ seat }: { seat: Seat }) {
  const t = useTranslations("classes.student");
  const locale = useLocale();
  const router = useRouter();
  const { submit, ready, pending, error } = useSubmit();
  return (
    <div className="flex flex-col gap-2">
      {error && <Notice tone="error">{error}</Notice>}
      <Button
        size="sm"
        loading={pending}
        disabled={!ready}
        className="self-start"
        onClick={() =>
          submit(async () => {
            const { data } = await apiPost<{ data: { order: string } }>(`/student/classes/${seat.id}/pay`);
            router.push(`/checkout/${data.order}`);
          })
        }
      >
        {t("payMonth", { fee: formatMoney(seat.fee_minor, "BDT", locale) })}
      </Button>
    </div>
  );
}

export function LeaveClass({ seat }: { seat: Seat }) {
  const t = useTranslations("classes.student");
  return (
    <ActionDialog
      label={t("leave")}
      danger
      variant="ghost"
      size="sm"
      className="self-start"
      send={() => apiPost(`/student/classes/${seat.id}/leave`)}
    >
      <p className="text-sm leading-relaxed">{t("leaveText")}</p>
    </ActionDialog>
  );
}

export function HandInForm({ id, enrolment, again }: { id: number; enrolment: number; again: boolean }) {
  const t = useTranslations("classes.work");
  const locale = useLocale();
  const form = useSave();
  const [round, setRound] = useState(0);

  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const element = event.currentTarget;
    form
      .save(async () => {
        const body = new FormData(element);
        const file = body.get("file");
        body.delete("file");
        if (file instanceof File && file.size) body.set("file", await shrinkImage(file));
        body.set("enrolment", String(enrolment));
        await apiPost(`/student/assignments/${id}/submission`, body);
      })
      .then((done) => done && setRound((count) => count + 1));
  }

  return (
    <form method="post" noValidate key={round} onSubmit={onSubmit} className="flex flex-col gap-4">
      <TextArea label={t("text")} name="text" maxLength={10000} error={form.fields.text} />
      <FileUpload
        label={t("upload")}
        hint={t("uploadHint", { mb: formatNumber(25, locale) })}
        name="file"
        accept="image/*,application/pdf,video/mp4"
      />
      {form.fields.file && <Notice tone="error">{form.fields.file}</Notice>}
      {again && <p className="text-[13px] text-muted">{t("againNote")}</p>}
      <SaveBar state={form} label={t(again ? "again" : "send")} />
    </form>
  );
}

export type TestPaper = {
  id: number;
  title: string;
  classroom: string;
  enrolment: number;
  student: string;
  opens_at: string;
  closes_at: string;
  minutes: number;
  count: number;
  questions: { text: string; options: string[]; answer?: number }[];
  seconds_left: number | null;
  finished: boolean;
  score: number | null;
  answers: (number | null)[] | null;
};

function Clock({ seconds, onEnd }: { seconds: number; onEnd: () => void }) {
  const t = useTranslations("classes.work");
  const locale = useLocale();
  const [left, setLeft] = useState(seconds);
  const end = useRef(onEnd);
  useEffect(() => {
    end.current = onEnd;
  });
  useEffect(() => {
    const last = Date.now() + seconds * 1000;
    const timer = setInterval(() => {
      const now = Math.max(0, Math.ceil((last - Date.now()) / 1000));
      setLeft(now);
      if (now > 0) return;
      clearInterval(timer);
      end.current();
    }, 500);
    return () => clearInterval(timer);
  }, [seconds]);
  const pair = (value: number) => (value < 10 ? formatNumber(0, locale) : "") + formatNumber(value, locale);
  return (
    <p
      role="timer"
      className={cn(
        "sticky top-3 z-10 self-start rounded-full px-4 py-2 text-sm font-extrabold",
        left < 60 ? "bg-danger-soft text-danger-ink" : "bg-primary text-on-primary",
      )}
    >
      {t("left")}: {pair(Math.floor(left / 60))}:{pair(left % 60)}
    </p>
  );
}

export function TestRunner({ paper: initial }: { paper: TestPaper }) {
  const t = useTranslations("classes.work");
  const student = useTranslations("classes.student");
  const locale = useLocale();
  const when = useWhen();
  const [paper, setPaper] = useState(initial);
  const { submit, ready, pending, error } = useSubmit();
  const form = useRef<HTMLFormElement>(null);
  const number = (value: number) => formatNumber(value, locale);
  const send = (action: "start" | "finish", body: object) =>
    submit(
      async () => {
        const { data } = await apiPost<{ data: TestPaper }>(`/student/tests/${paper.id}/${action}`, {
          ...body,
          enrolment: paper.enrolment,
        });
        setPaper(data);
      },
      { stayBusy: false },
    );

  // Answers survive a reload of the page, which happens on weak connections.
  const store = `ilm-test-${paper.id}-${paper.enrolment}`;
  const answering = paper.seconds_left !== null;
  useEffect(() => {
    if (!answering || !form.current) return;
    const kept = JSON.parse(sessionStorage.getItem(store) ?? "{}") as Record<string, string>;
    for (const [name, value] of Object.entries(kept)) {
      const choice = form.current.querySelector<HTMLInputElement>(`input[name="${name}"][value="${value}"]`);
      if (choice) choice.checked = true;
    }
  }, [answering, store]);

  function finish() {
    if (!form.current) return;
    const values = formValues(form.current);
    send("finish", {
      answers: paper.questions.map((_, index) => (values[`q${index}`] ? Number(values[`q${index}`]) : null)),
    });
  }

  const problem = error && <Notice tone="error">{error}</Notice>;
  const running = paper.seconds_left !== null;

  if (!running && !paper.finished) {
    return (
      <Card className="flex flex-col items-start gap-3">
        {problem}
        <p className="font-bold">{t("testInfo", { count: paper.count, minutes: paper.minutes })}</p>
        <p className="text-sm text-muted">
          {t("opens", { from: when(paper.opens_at), to: when(paper.closes_at) })}
        </p>
        <Notice tone="info">{t("testNote")}</Notice>
        <Button size="lg" loading={pending} disabled={!ready} onClick={() => send("start", {})}>
          {t("begin")}
        </Button>
      </Card>
    );
  }

  return (
    <form
      ref={form}
      method="post"
      noValidate
      className="flex flex-col gap-4"
      onChange={(event) => sessionStorage.setItem(store, JSON.stringify(formValues(event.currentTarget)))}
      onSubmit={(event) => {
        event.preventDefault();
        finish();
      }}
    >
      {running && <Clock key={paper.id} seconds={paper.seconds_left!} onEnd={finish} />}
      {paper.finished && (
        <Card className="flex flex-col gap-2" role="status">
          <h2 className="text-[17px] font-extrabold">{t("result")}</h2>
          {paper.score === null ? (
            <p>{t("noResult")}</p>
          ) : (
            <p className="text-[32px] font-extrabold text-primary">
              {student("score", { score: paper.score, total: paper.count })}
            </p>
          )}
          {paper.questions.some(({ answer }) => answer === undefined) && (
            <p className="text-sm text-muted">{t("answersLater", { time: when(paper.closes_at) })}</p>
          )}
        </Card>
      )}
      {paper.questions.map((question, index) => (
        <Card key={index}>
          <fieldset disabled={paper.finished} className="flex min-w-0 flex-col gap-2">
            <legend className="mb-3 font-bold whitespace-pre-line">
              {t("question", { n: number(index + 1) })}: {question.text}
            </legend>
            {question.options.map((option, choice) => {
              const mine = paper.finished && paper.answers?.[index] === choice;
              const right = question.answer === choice;
              return (
                <label
                  key={choice}
                  className={cn(
                    "flex min-h-11 flex-wrap items-center gap-3 rounded-xl border border-line px-3.5 py-2 text-sm has-checked:border-primary has-checked:bg-primary-soft",
                    right && "border-primary!",
                  )}
                >
                  <input
                    type="radio"
                    name={`q${index}`}
                    value={choice}
                    defaultChecked={mine}
                    className="size-5 flex-none accent-primary"
                  />
                  <span className="min-w-0 flex-1">{option}</span>
                  {right && <b className="text-success-ink">✓ {t("right")}</b>}
                  {mine && !right && <b className="text-muted">{t("yours")}</b>}
                </label>
              );
            })}
          </fieldset>
        </Card>
      ))}
      {problem}
      {running && (
        <Button type="submit" size="lg" className="self-start" loading={pending} disabled={!ready}>
          {t("finish")}
        </Button>
      )}
    </form>
  );
}

export type StudentDetails = {
  name: string;
  phone: string;
  email: string | null;
  gender: "female" | "male" | null;
  class_level_id: number | null;
  school: string | null;
  guardian_name: string | null;
  guardian_phone: string | null;
};

export function StudentProfileForm({
  details,
  levels,
}: {
  details: StudentDetails;
  levels: { id: number; name: string }[];
}) {
  const t = useTranslations("classes.profile");
  const join = useTranslations("classes.joinPage");
  const form = useSave();
  const field = (name: keyof StudentDetails) => ({
    name,
    defaultValue: details[name] ?? "",
    error: form.fields[name],
  });
  return (
    <Card>
      <h2 className="mb-4 text-[17px] font-extrabold">{t("title")}</h2>
      <form
        method="post"
        noValidate
        className="flex flex-col gap-4"
        onSubmit={(event) => {
          event.preventDefault();
          const values = Object.entries(formValues(event.currentTarget));
          form.save(() =>
            apiSend("PUT", "/student/profile", Object.fromEntries(values.map(([name, value]) => [name, value || null]))),
          );
        }}
      >
        <div className="grid items-start gap-4 sm:grid-cols-2">
          <TextField label={t("name")} autoComplete="name" {...field("name")} />
          <TextField label={t("phone")} hint={t("phoneHint")} defaultValue={details.phone} readOnly disabled />
          <TextField label={t("email")} type="email" autoComplete="email" {...field("email")} />
          <SelectField label={t("gender")} {...field("gender")}>
            <option value="">{join("choose")}</option>
            <option value="female">{join("female")}</option>
            <option value="male">{join("male")}</option>
          </SelectField>
          <SelectField label={join("level")} {...field("class_level_id")}>
            <option value="">{join("noLevel")}</option>
            {levels.map(({ id, name }) => (
              <option key={id} value={id}>
                {name}
              </option>
            ))}
          </SelectField>
          <TextField label={t("school")} {...field("school")} />
          <TextField label={t("guardianName")} {...field("guardian_name")} />
          <TextField label={t("guardianPhone")} type="tel" {...field("guardian_phone")} />
        </div>
        <SaveBar state={form} />
      </form>
    </Card>
  );
}

export function ChangePasswordForm() {
  const t = useTranslations("classes.profile");
  const form = useSave();
  return (
    <Card>
      <h2 className="mb-4 text-[17px] font-extrabold">{t("password")}</h2>
      <form
        method="post"
        noValidate
        className="flex flex-col gap-4"
        onSubmit={(event) => {
          event.preventDefault();
          const element = event.currentTarget;
          form.save(() => apiSend("PUT", "/auth/password", formValues(element))).then((done) => done && element.reset());
        }}
      >
        <div className="grid items-start gap-4 sm:grid-cols-3">
          <TextField
            label={t("current")}
            name="current_password"
            type="password"
            autoComplete="current-password"
            error={form.fields.current_password}
          />
          <TextField
            label={t("fresh")}
            hint={t("passwordHint")}
            name="password"
            type="password"
            autoComplete="new-password"
            error={form.fields.password}
          />
          <TextField label={t("confirm")} name="password_confirmation" type="password" autoComplete="new-password" />
        </div>
        <SaveBar state={form} />
      </form>
    </Card>
  );
}
