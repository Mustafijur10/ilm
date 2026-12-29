"use client";

import { useState } from "react";
import { useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { SelectField, TextArea, TextField } from "@/components/ui/field";
import { Notice, TextLink } from "@/features/auth/parts";
import { formValues, useSubmit } from "@/features/use-submit";
import { apiPost } from "@/lib/api-client";

const ROLES = ["guardian", "tutor", "family", "school"] as const;
const TOPICS = ["find_tutor", "fees", "replacement", "partnership", "other"] as const;

export function ContactForm({ name, role }: { name?: string; role?: string }) {
  const t = useTranslations("contactPage");
  const { submit, ready, pending, error, fields } = useSubmit();
  const [sent, setSent] = useState(false);

  if (sent) {
    return (
      <Notice tone="success">
        <b>{t("sentTitle")}</b> {t("sentText")}
      </Notice>
    );
  }
  return (
    <form
      method="post"
      noValidate
      className="grid gap-4 sm:grid-cols-2"
      onSubmit={(event) => {
        event.preventDefault();
        const values = formValues(event.currentTarget);
        submit(
          async () => {
            await apiPost("/contact-messages", values);
            setSent(true);
          },
          { stayBusy: false },
        );
      }}
    >
      <h2 className="text-[22px] font-extrabold sm:col-span-2">{t("formTitle")}</h2>
      {error && (
        <div className="sm:col-span-2">
          <Notice tone="error">{error}</Notice>
        </div>
      )}
      <TextField
        label={t("name")}
        name="name"
        autoComplete="name"
        defaultValue={name}
        error={fields.name}
      />
      <TextField
        label={t("phone")}
        name="phone"
        type="tel"
        autoComplete="tel"
        placeholder="01XXXXXXXXX"
        hint={t("phoneHint")}
        error={fields.phone}
      />
      <SelectField
        label={t("role")}
        name="role"
        defaultValue={ROLES.find((item) => item === role)}
        error={fields.role}
      >
        {ROLES.map((item) => (
          <option key={item} value={item}>
            {t(`roles.${item}`)}
          </option>
        ))}
      </SelectField>
      <SelectField label={t("topic")} name="topic" error={fields.topic}>
        {TOPICS.map((item) => (
          <option key={item} value={item}>
            {t(`topics.${item}`)}
          </option>
        ))}
      </SelectField>
      <div className="sm:col-span-2">
        <TextArea
          label={t("message")}
          name="message"
          rows={5}
          maxLength={3000}
          error={fields.message}
        />
      </div>
      <p className="text-[13px] text-muted sm:col-span-2">
        {t("problem")} <TextLink href="/report">{t("report")}</TextLink>
      </p>
      <Button
        type="submit"
        size="lg"
        loading={pending}
        disabled={!ready}
        className="sm:col-span-2"
      >
        {t("send")}
      </Button>
    </form>
  );
}
