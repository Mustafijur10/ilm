"use client";

import { useState } from "react";
import { useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { TextField } from "@/components/ui/field";
import { Notice } from "@/features/auth/parts";
import { formValues, useSubmit } from "@/features/use-submit";
import { apiPost } from "@/lib/api-client";

export function ClassWaitlist({ slug }: { slug: string }) {
  const t = useTranslations("classes");
  const old = useTranslations("waitlist");
  const { submit, ready, pending, error, fields } = useSubmit();
  const [joined, setJoined] = useState(false);
  if (joined) return <Notice tone="success">{old("joined")}</Notice>;
  return (
    <form
      method="post"
      noValidate
      className="flex flex-col gap-3 rounded-2xl bg-surface-2 p-4"
      onSubmit={(event) => {
        event.preventDefault();
        const { phone } = formValues(event.currentTarget);
        submit(
          async () => {
            await apiPost(`/classrooms/${slug}/waitlist`, { phone });
            setJoined(true);
          },
          { stayBusy: false },
        );
      }}
    >
      <h2 className="font-extrabold">{t("page.waitlist")}</h2>
      <p className="text-[13px] text-muted">{t("page.waitlistText")}</p>
      {error && <Notice tone="error">{error}</Notice>}
      <TextField
        label={t("joinPage.phone")}
        name="phone"
        type="tel"
        autoComplete="tel"
        placeholder="01XXXXXXXXX"
        error={fields.phone}
      />
      <Button type="submit" loading={pending} disabled={!ready}>
        {t("page.waitlistSend")}
      </Button>
    </form>
  );
}
