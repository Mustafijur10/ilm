"use client";

import { useRef, useState, useSyncExternalStore, type FormEvent } from "react";
import { useLocale, useTranslations } from "next-intl";
import { Button, ButtonLink } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/display";
import { Checkbox } from "@/components/ui/field";
import { Notice } from "@/features/auth/parts";
import { useSubmit } from "@/features/use-submit";
import { Link } from "@/i18n/navigation";
import { apiPost } from "@/lib/api-client";
import { cn } from "@/lib/cn";
import { formatNumber } from "@/lib/format";
import { clearDraft, readDraft, saveDraft } from "./draft";
import {
  errorOf,
  readValues,
  RelationField,
  RequirementFields,
  toRequirement,
  type FieldsProps,
} from "./requirement-fields";
import type { RequirementStatus } from "./types";

type Person = { name: string; guardian: boolean; waiting: boolean } | null;
type Props = Pick<FieldsProps, "options" | "cities"> & { person: Person };
type Posted = { id: number; status: RequirementStatus };

const STEPS = [1, 2, 3, 4] as const;
const STEP_OF: Record<string, 1 | 2 | 3> = {
  subject_ids: 1,
  class_level_id: 1,
  curriculum_id: 1,
  student_gender: 1,
  mode: 2,
  area_id: 2,
  landmark: 2,
  days: 2,
  slot: 2,
  tutor_gender: 3,
  salary_minor: 3,
  start_date: 3,
  note: 3,
};

const never = () => () => {};

function Done({ posted, waiting }: { posted: Posted; waiting: boolean }) {
  const t = useTranslations("requirement.done");
  return (
    <div role="status" className="flex flex-col items-center gap-3 py-6 text-center">
      <span
        aria-hidden="true"
        className="flex size-16 items-center justify-center rounded-full bg-primary-soft text-3xl font-extrabold text-primary"
      >
        ✓
      </span>
      <h2 className="text-2xl font-extrabold">{t("title")}</h2>
      <p className="max-w-[440px] text-[15px] leading-relaxed text-muted">
        {t(posted.status === "waitlisted" ? "waitlisted" : waiting ? "waiting" : "open")}
      </p>
      <ButtonLink href={`/guardian/requirements/${posted.id}`}>{t("view")}</ButtonLink>
      <Link href="/tutors" className="font-bold text-primary-ink">
        {t("browse")} →
      </Link>
    </div>
  );
}

function Steps({ options, cities, person }: Props) {
  const t = useTranslations("requirement");
  const locale = useLocale();
  const { submit, pending, error, fields } = useSubmit();
  const form = useRef<HTMLFormElement>(null);
  const [draft] = useState(readDraft);
  const [step, setStep] = useState(draft?.step ?? 1);
  const [missing, setMissing] = useState<Record<string, string>>({});
  const [posted, setPosted] = useState<Posted>();
  const errors = { ...fields, ...missing };

  function check(): Record<string, string> {
    const wanted = toRequirement(readValues(form.current!));
    const need = (name: "subject_ids" | "area_id" | "days" | "salary_minor") => ({
      [name]: t(`need.${name}`),
    });
    if (step === 1) return wanted.subject_ids.length ? {} : need("subject_ids");
    if (step === 2) {
      return {
        ...(wanted.mode === "home" && !wanted.area_id && need("area_id")),
        ...(!wanted.days.length && need("days")),
      };
    }
    return step === 3 && !((wanted.salary_minor ?? 0) >= 50_000) ? need("salary_minor") : {};
  }

  function go(next: number) {
    setStep(next);
    saveDraft(next, readValues(form.current!));
    form.current!.scrollIntoView({ block: "nearest" });
  }

  async function onSubmit(event: FormEvent) {
    event.preventDefault();
    const found = check();
    const values = readValues(form.current!);
    if (step === 4 && !values.agree) found.agree = t("need.agree");
    setMissing(found);
    if (Object.keys(found).length) return;
    if (step < 4) return go(step + 1);
    await submit(
      async () => {
        const { data } = await apiPost<{ data: Posted }>("/guardian/requirements", toRequirement(values));
        clearDraft();
        setPosted(data);
      },
      { stayBusy: false },
    );
  }

  // A refusal can be about an earlier step: show the first one that needs a change.
  const wrong = Object.keys(fields)
    .map((name) => STEP_OF[name.split(".")[0]])
    .filter(Boolean);
  const shown = step === 4 && wrong.length ? Math.min(...wrong) : undefined;

  if (posted) return <Done posted={posted} waiting={person?.waiting ?? false} />;
  return (
    <>
      <ol aria-label={t("stepsLabel")} className="grid grid-cols-4 gap-2">
        {STEPS.map((item) => (
          <li
            key={item}
            aria-current={item === step ? "step" : undefined}
            className="flex min-w-0 flex-col gap-2"
          >
            <span className={cn("h-1.5 rounded-full", item <= step ? "bg-primary" : "bg-line-strong")} />
            <span
              className={cn(
                "text-[13px] font-bold",
                item > step && "text-muted",
                item !== step && "max-sm:hidden",
              )}
            >
              {formatNumber(item, locale)}. {t(`steps.${item}`)}
            </span>
          </li>
        ))}
      </ol>
      <form
        ref={form}
        method="post"
        noValidate
        onSubmit={onSubmit}
        onChange={() => saveDraft(step, readValues(form.current!))}
        className="flex flex-col gap-[18px] rounded-[20px] border border-line bg-surface p-5 sm:p-7"
      >
        {error && <Notice tone="error">{error}</Notice>}
        <RequirementFields
          options={options}
          cities={cities}
          initial={draft?.values}
          errors={errors}
          step={step}
        />
        <div hidden={step !== 4} className="flex flex-col gap-[18px]">
          <h2 className="text-xl font-extrabold">{t("heads.4")}</h2>
          {shown && (
            <Notice tone="error">
              {Object.values(fields)[0]}{" "}
              <button type="button" className="underline" onClick={() => go(shown)}>
                {t(`steps.${shown as 1 | 2 | 3}`)}
              </button>
            </Notice>
          )}
          {!person ? (
            <>
              <Notice tone="info">{t("account.visitor")}</Notice>
              <div className="flex flex-wrap gap-2.5">
                <ButtonLink href="/register" size="lg">
                  {t("account.register")}
                </ButtonLink>
                <ButtonLink href="/login" size="lg" variant="outline">
                  {t("account.login")}
                </ButtonLink>
              </div>
            </>
          ) : !person.guardian ? (
            <Notice tone="error">{t("account.other", { name: person.name })}</Notice>
          ) : (
            <>
              <p className="text-sm">
                {t.rich("account.as", { name: person.name, b: (text) => <b>{text}</b> })}
              </p>
              <RelationField initial={draft?.values.relation?.[0]} error={errorOf(errors, "relation")} />
              <div>
                <Checkbox
                  name="agree"
                  label={t.rich("agree", {
                    terms: (text) => (
                      <Link href="/terms" target="_blank" className="font-bold text-primary underline">
                        {text}
                      </Link>
                    ),
                  })}
                />
                {errors.agree && (
                  <p role="alert" className="text-[13px] font-semibold text-danger">
                    {errors.agree}
                  </p>
                )}
              </div>
            </>
          )}
        </div>
        <div className="flex justify-between gap-3 border-t border-line pt-[18px]">
          <Button
            variant="outline"
            className={cn(step === 1 && "invisible")}
            onClick={() => {
              setMissing({});
              go(step - 1);
            }}
          >
            {t("back")}
          </Button>
          {(step < 4 || person?.guardian) && (
            <Button type="submit" loading={pending}>
              {t(step === 4 ? "post" : "next")}
            </Button>
          )}
        </div>
      </form>
    </>
  );
}

/** The browser may hold a draft that the server cannot know. */
export function PostRequirement(props: Props) {
  const ready = useSyncExternalStore(
    never,
    () => true,
    () => false,
  );
  return ready ? <Steps {...props} /> : <Skeleton className="h-[560px]" />;
}
