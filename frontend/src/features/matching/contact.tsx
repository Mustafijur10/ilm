"use client";

import { useState, type FormEvent } from "react";
import { useFormatter, useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { TextField } from "@/components/ui/field";
import { Notice } from "@/features/auth/parts";
import { useSave } from "@/features/use-save";
import { formValues, useSubmit } from "@/features/use-submit";
import { apiPost } from "@/lib/api-client";
import type { Demo } from "./types";

function PhoneNumber({ application }: { application: number }) {
  const t = useTranslations("contact");
  const { submit, ready, pending, error } = useSubmit();
  const [phone, setPhone] = useState<string>();

  if (phone) {
    return (
      <a href={`tel:${phone}`} dir="ltr" className="self-start text-lg font-extrabold text-primary-ink">
        {phone}
      </a>
    );
  }
  return (
    <div className="flex flex-col gap-1.5">
      {error && <Notice tone="error">{error}</Notice>}
      <Button
        variant="outline"
        className="self-start"
        loading={pending}
        disabled={!ready}
        onClick={() =>
          submit(
            async () => {
              const { data } = await apiPost<{ data: { phone: string } }>(
                `/applications/${application}/phone`,
              );
              setPhone(data.phone);
            },
            { stayBusy: false },
          )
        }
      >
        {t("show")}
      </Button>
      <p className="text-[13px] text-muted">{t("logged")}</p>
    </div>
  );
}

function DemoTime({ application, demo }: { application: number; demo: Demo }) {
  const t = useTranslations("contact");
  const format = useFormatter();
  const { save, ready, pending, error, fields } = useSave();
  const open = demo?.status === "proposed" || demo?.status === "accepted";
  const [other, setOther] = useState(false);
  const time = demo && // A short month: Node and browsers spell the long Bangla names in different ways.
    format.dateTime(new Date(demo.starts_at), {
      weekday: "long",
      day: "numeric",
      month: "short",
      hour: "numeric",
      minute: "2-digit",
    });
  const b = (text: React.ReactNode) => <b>{text}</b>;

  function propose(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const { starts_at } = formValues(event.currentTarget);
    save(() => apiPost(`/applications/${application}/demo`, { starts_at })).then(
      (done) => done && setOther(false),
    );
  }
  const answer = (accept: boolean) =>
    save(() => apiPost(`/applications/${application}/demo/answer`, { accept }));

  return (
    <div className="flex flex-col gap-3 text-sm">
      <h3 className="font-extrabold">{t("demo")}</h3>
      {error && <Notice tone="error">{error}</Notice>}
      <p role="status">
        {!demo || demo.status === "replaced"
          ? t("demoNone")
          : demo.status === "declined"
            ? t("demoDeclined")
            : t.rich(
                demo.status === "accepted" ? "demoAgreed" : demo.mine ? "demoMine" : "demoTheirs",
                { time: time!, b },
              )}
      </p>
      {open && (
        <div className="flex flex-wrap gap-2">
          {demo.status === "proposed" && !demo.mine && (
            <>
              <Button size="sm" loading={pending} disabled={!ready} onClick={() => answer(true)}>
                {t("accept")}
              </Button>
              <Button
                size="sm"
                variant="outline"
                disabled={!ready || pending}
                onClick={() => answer(false)}
              >
                {t("decline")}
              </Button>
            </>
          )}
          {!other && (
            <Button size="sm" variant="ghost" onClick={() => setOther(true)}>
              {t("other")}
            </Button>
          )}
        </div>
      )}
      {(!open || other) && (
        <form method="post" noValidate onSubmit={propose} className="flex flex-wrap items-end gap-3">
          <div className="min-w-0 flex-[1_1_220px]">
            <TextField label={t("time")} name="starts_at" type="datetime-local" error={fields.starts_at} />
          </div>
          <Button type="submit" className="min-h-12" loading={pending} disabled={!ready}>
            {t("propose")}
          </Button>
        </form>
      )}
    </div>
  );
}

/** After a shortlist: the other side's number, and a time for the demo class. */
export function Contact(props: { application: number; demo: Demo }) {
  return (
    <div className="flex flex-col gap-4">
      <PhoneNumber application={props.application} />
      <DemoTime {...props} />
    </div>
  );
}
