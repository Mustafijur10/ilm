"use client";

import { useState, type FormEvent } from "react";
import { useLocale, useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { Checkbox, Chip, TextArea, TextField } from "@/components/ui/field";
import { Notice, TextLink } from "@/features/auth/parts";
import { formValues, useSubmit } from "@/features/use-submit";
import { useRouter } from "@/i18n/navigation";
import { apiPost } from "@/lib/api-client";
import { formatMoney } from "@/lib/format";
import { SlotPicker } from "./slot-picker";
import type { Expert, Kind, Mode } from "./types";

export function BookingPanel({
  expert,
  account,
  cancelHours,
}: {
  expert: Expert;
  /** The name of the person who is logged in. */
  account: string | null;
  cancelHours: number;
}) {
  const t = useTranslations("consult.panel");
  const all = useTranslations("consult");
  const locale = useLocale();
  const router = useRouter();
  const { submit, ready, pending, error, fields } = useSubmit();
  const [mode, setMode] = useState<Mode>(expert.modes[0]);
  const [kind, setKind] = useState<Kind>("full");
  const [slot, setSlot] = useState("");
  const chosen = expert.kinds.find((item) => item.kind === kind) ?? expert.kinds[0];
  const money = (minor: number) => formatMoney(minor, "BDT", locale);

  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const { terms, topic, name, phone, email } = formValues(event.currentTarget);
    submit(async () => {
      const { data } = await apiPost<{ data: { path?: string } }>(`/consultants/${expert.slug}/bookings`, {
        kind: chosen.kind,
        mode,
        starts_at: slot,
        topic: topic || null,
        terms: terms === "on",
        ...(!account && { name, phone, email: email || null }),
      });
      router.push(data.path ?? "/verify");
    });
  }

  return (
    <form method="post" noValidate onSubmit={onSubmit} className="flex flex-col gap-5">
      {error && <Notice tone="error">{error}</Notice>}
      <fieldset>
        <legend className="mb-2 text-sm font-bold">{t("mode")}</legend>
        <div className="flex flex-wrap gap-2">
          {expert.modes.map((item) => (
            <Chip
              key={item}
              type="radio"
              name="mode"
              checked={item === mode}
              onChange={() => setMode(item)}
              label={all(`modes.${item}`)}
            />
          ))}
        </div>
      </fieldset>
      <fieldset>
        <legend className="mb-2 text-sm font-bold">{t("length")}</legend>
        <div className="flex flex-wrap gap-2">
          {expert.kinds.map((item) => (
            <Chip
              key={item.kind}
              type="radio"
              name="kind"
              checked={item.kind === chosen.kind}
              onChange={() => {
                setKind(item.kind);
                setSlot("");
              }}
              label={`${all(`kinds.${item.kind}`)} · ${all("minutes", { count: item.minutes })} · ${money(item.price_minor)}`}
            />
          ))}
        </div>
      </fieldset>
      <SlotPicker slots={chosen.slots} value={slot} onChange={setSlot} error={fields.starts_at && t("chooseTime")} />
      <TextArea
        label={t("topic")}
        hint={t("topicNote")}
        name="topic"
        rows={3}
        maxLength={1000}
        autoComplete="off"
        error={fields.topic}
      />
      {account ? (
        <Notice tone="info">{t("as", { name: account })}</Notice>
      ) : (
        <>
          <TextLink href="/login" className="self-start text-sm">
            {t("known")}
          </TextLink>
          <TextField label={t("name")} name="name" autoComplete="name" error={fields.name} />
          <TextField
            label={t("phone")}
            hint={t("phoneHint")}
            name="phone"
            type="tel"
            autoComplete="tel"
            placeholder="01XXXXXXXXX"
            error={fields.phone}
          />
          <TextField label={t("email")} name="email" type="email" autoComplete="email" error={fields.email} />
        </>
      )}
      <div>
        <Checkbox
          name="terms"
          aria-invalid={fields.terms ? true : undefined}
          label={t.rich("terms", {
            terms: (text) => (
              <TextLink href="/terms" target="_blank">
                {text}
              </TextLink>
            ),
            refund: (text) => (
              <TextLink href="/refund-policy" target="_blank">
                {text}
              </TextLink>
            ),
          })}
        />
        {fields.terms && <p className="text-[13px] font-semibold text-danger">{fields.terms}</p>}
      </div>
      <p className="flex items-baseline justify-between gap-3 border-t border-line pt-4">
        <span className="text-sm font-bold">{t("fee")}</span>
        <b className="text-2xl font-extrabold">{money(chosen.price_minor)}</b>
      </p>
      <Button type="submit" size="lg" variant="accent" loading={pending} disabled={!ready || !chosen.slots.length}>
        {t("submit")}
      </Button>
      <p className="text-center text-[13px] leading-normal text-muted">{t("note", { hours: cancelHours })}</p>
    </form>
  );
}
