"use client";

import { useTranslations } from "next-intl";
import { Card } from "@/components/ui/display";
import { TextArea, TextField } from "@/components/ui/field";
import { ActionButton, ActionDialog } from "@/features/action-dialog";
import { SaveBar } from "@/features/save-bar";
import { useSave } from "@/features/use-save";
import { formValues } from "@/features/use-submit";
import { apiPost, apiSend } from "@/lib/api-client";

const api = (id: number) => `/admin/classrooms/${id}`;

export function DecideClassroom({ id }: { id: number }) {
  const t = useTranslations("adminClasses");
  return (
    <div className="flex flex-wrap gap-2.5">
      <ActionButton send={() => apiPost(`${api(id)}/decision`, { approve: true })}>{t("approve")}</ActionButton>
      <ActionDialog
        label={t("decline")}
        variant="outline"
        send={({ answer }) => apiPost(`${api(id)}/decision`, { approve: false, answer })}
      >
        {(fields) => <TextArea label={t("declineWhy")} name="answer" maxLength={500} error={fields.answer} />}
      </ActionDialog>
    </div>
  );
}

export function PauseByStaff({ id, paused }: { id: number; paused: boolean }) {
  const t = useTranslations("classes.teacher");
  if (paused) return <ActionButton send={() => apiPost(`${api(id)}/pause`, { paused: false })}>{t("resume")}</ActionButton>;
  return (
    <ActionDialog label={t("pause")} variant="outline" send={() => apiPost(`${api(id)}/pause`, { paused: true })}>
      <p className="text-sm leading-relaxed">{t("pauseText")}</p>
    </ActionDialog>
  );
}

export function CloseByStaff({ id }: { id: number }) {
  const t = useTranslations("classes.teacher");
  return (
    <ActionDialog label={t("close")} variant="danger" danger send={() => apiPost(`${api(id)}/close`)}>
      <p className="text-sm leading-relaxed">{t("closeText")}</p>
    </ActionDialog>
  );
}

const RULES = [
  "teacher_percent",
  "listing_fee_minor",
  "trial_lessons",
  "hold_minutes",
  "notice_days",
  "grace_days",
  "refund_days",
  "refund_lessons",
  "payout_day",
  "recording_days",
] as const;

export type AllClassRules = Record<(typeof RULES)[number], number>;

export function ClassRulesForm({ rules }: { rules: AllClassRules }) {
  const t = useTranslations("adminClasses");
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
            apiSend(
              "PUT",
              "/admin/settings/classes",
              Object.fromEntries(
                RULES.map((name) => [
                  name,
                  values[name] === "" ? null : Math.round(Number(values[name]) * (name.endsWith("_minor") ? 100 : 1)),
                ]),
              ),
            ),
          );
        }}
      >
        <div className="grid items-start gap-4 sm:grid-cols-2 lg:grid-cols-3">
          {RULES.map((name) => (
            <TextField
              key={name}
              label={t(`rules.${name}`)}
              name={name}
              type="number"
              min={0}
              defaultValue={name.endsWith("_minor") ? rules[name] / 100 : rules[name]}
              error={form.fields[name]}
            />
          ))}
        </div>
        <p className="text-[13px] text-muted">{t("rulesNote")}</p>
        <SaveBar state={form} />
      </form>
    </Card>
  );
}

export function SendLogin({ id, name }: { id: number; name: string }) {
  const t = useTranslations("access");
  return (
    <ActionDialog
      label={t("send")}
      name={t("sendOf", { name })}
      title={name}
      size="sm"
      variant="outline"
      send={() => apiPost(`/admin/access/accounts/${id}/login`)}
    >
      <p className="text-sm leading-relaxed">{t("sendText")}</p>
    </ActionDialog>
  );
}

export type LoginTexts = { student_sms_en: string; student_sms_bn: string };

export function LoginTextsForm({ texts }: { texts: LoginTexts }) {
  const t = useTranslations("access");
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
          form.save(() => apiSend("PUT", "/admin/settings/logins", values));
        }}
      >
        <TextArea
          label={t("smsBn")}
          name="student_sms_bn"
          maxLength={300}
          defaultValue={texts.student_sms_bn}
          error={form.fields.student_sms_bn}
        />
        <TextArea
          label={t("smsEn")}
          name="student_sms_en"
          maxLength={300}
          defaultValue={texts.student_sms_en}
          error={form.fields.student_sms_en}
        />
        <p className="text-[13px] text-muted">{t("smsNote")}</p>
        <SaveBar state={form} />
      </form>
    </Card>
  );
}
