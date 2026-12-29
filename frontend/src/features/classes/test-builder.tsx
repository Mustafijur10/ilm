"use client";

import { useState, type FormEvent } from "react";
import { useLocale, useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { Dialog } from "@/components/ui/dialog";
import { TextArea, TextField } from "@/components/ui/field";
import { SaveBar } from "@/features/save-bar";
import { useSave } from "@/features/use-save";
import { formValues } from "@/features/use-submit";
import { apiPost } from "@/lib/api-client";
import { formatNumber } from "@/lib/format";

const OPTIONS = [0, 1, 2, 3];

/** Up to four answers for each question. Empty ones are left out. */
export function TestDialog({ id }: { id: number }) {
  const t = useTranslations("classes.teacher");
  const locale = useLocale();
  const form = useSave();
  const [open, setOpen] = useState(false);
  const [questions, setQuestions] = useState([0]);
  const number = (value: number) => formatNumber(value, locale);

  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const values = formValues(event.currentTarget);
    form
      .save(() =>
        apiPost(`/teacher/classrooms/${id}/tests`, {
          title: values.title,
          opens: values.opens,
          closes: values.closes,
          minutes: Number(values.minutes),
          questions: questions.map((key) => {
            const filled = OPTIONS.filter((option) => values[`q${key}o${option}`]?.trim());
            const answer = filled.indexOf(Number(values[`q${key}answer`] ?? -1));
            return {
              text: values[`q${key}text`],
              options: filled.map((option) => values[`q${key}o${option}`]),
              answer: answer < 0 ? null : answer,
            };
          }),
        }),
      )
      .then((done) => {
        if (!done) return;
        setOpen(false);
        setQuestions([0]);
      });
  }

  return (
    <>
      <Button variant="outline" disabled={!form.ready} onClick={() => setOpen(true)}>
        {t("addTest")}
      </Button>
      <Dialog open={open} title={t("testTitle")} onClose={() => setOpen(false)}>
        {open && (
          <form method="post" noValidate onSubmit={onSubmit} className="flex flex-col gap-4">
            <TextField label={t("materialTitle")} name="title" maxLength={120} error={form.fields.title} />
            <div className="grid items-start gap-4 sm:grid-cols-2">
              <TextField label={t("opens")} name="opens" type="datetime-local" error={form.fields.opens} />
              <TextField label={t("closes")} name="closes" type="datetime-local" error={form.fields.closes} />
            </div>
            <TextField
              label={t("length")}
              name="minutes"
              type="number"
              min={1}
              defaultValue={20}
              error={form.fields.minutes}
            />
            <p className="text-[13px] text-muted">{t("testNote")}</p>
            {questions.map((key, index) => (
              <fieldset key={key} className="flex min-w-0 flex-col gap-3 rounded-2xl bg-surface-2 p-4">
                <TextArea
                  label={t("question", { n: number(index + 1) })}
                  name={`q${key}text`}
                  rows={2}
                  error={form.fields[`questions.${index}.text`]}
                />
                {OPTIONS.map((option) => (
                  <div key={option} className="flex items-center gap-3">
                    <input
                      type="radio"
                      name={`q${key}answer`}
                      value={option}
                      aria-label={t("isRight", { n: number(option + 1) })}
                      className="size-5 flex-none accent-primary"
                    />
                    <input
                      name={`q${key}o${option}`}
                      maxLength={300}
                      aria-label={t("option", { n: number(option + 1) })}
                      placeholder={t("option", { n: number(option + 1) })}
                      className="min-h-11 w-full min-w-0 rounded-xl border border-line-strong bg-surface px-3.5 text-[15px]"
                    />
                  </div>
                ))}
                {questions.length > 1 && (
                  <Button
                    size="sm"
                    variant="ghost"
                    className="self-end"
                    aria-label={t("removeQuestion", { n: number(index + 1) })}
                    onClick={() => setQuestions(questions.filter((other) => other !== key))}
                  >
                    ✕
                  </Button>
                )}
              </fieldset>
            ))}
            <Button
              variant="outline"
              disabled={questions.length >= 100}
              onClick={() => setQuestions([...questions, Math.max(...questions) + 1])}
            >
              {t("addQuestion")}
            </Button>
            <SaveBar state={form} label={t("saveTest")} summary />
          </form>
        )}
      </Dialog>
    </>
  );
}
