"use client";

import { useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { TextArea } from "@/components/ui/field";
import { Notice } from "@/features/auth/parts";
import { useSave } from "@/features/use-save";
import { formValues } from "@/features/use-submit";
import { apiPost } from "@/lib/api-client";

export function ApplyForm({ job }: { job: number }) {
  const t = useTranslations("jobs");
  const { save, ready, pending, error, fields } = useSave();
  return (
    <form
      method="post"
      noValidate
      className="flex flex-col gap-3.5"
      onSubmit={(event) => {
        event.preventDefault();
        const { message } = formValues(event.currentTarget);
        save(() => apiPost(`/tutor/jobs/${job}/applications`, { message: message.trim() || null }));
      }}
    >
      {error && <Notice tone="error">{error}</Notice>}
      <TextArea
        label={t("message")}
        name="message"
        rows={3}
        maxLength={500}
        hint={t("messageHint")}
        error={fields.message}
      />
      <Button type="submit" size="lg" loading={pending} disabled={!ready}>
        {t("apply")}
      </Button>
    </form>
  );
}

export function WithdrawButton({ application }: { application: number }) {
  const t = useTranslations("jobs");
  const { save, ready, pending, error } = useSave();
  return (
    <div className="flex flex-col gap-2">
      {error && <Notice tone="error">{error}</Notice>}
      <Button
        variant="ghost"
        className="self-start"
        loading={pending}
        disabled={!ready}
        onClick={() => save(() => apiPost(`/tutor/applications/${application}/withdraw`))}
      >
        {t("withdraw")}
      </Button>
    </div>
  );
}
