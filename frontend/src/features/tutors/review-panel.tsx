"use client";

import { useState, type FormEvent } from "react";
import { useFormatter, useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { Badge } from "@/components/ui/display";
import { Checkbox, SelectField, TextArea } from "@/components/ui/field";
import { Icon } from "@/components/ui/icon";
import { Notice } from "@/features/auth/parts";
import { useSave } from "@/features/use-save";
import { formValues } from "@/features/use-submit";
import { apiPost } from "@/lib/api-client";
import {
  LEVELS,
  REASONS,
  REFERENCES_NEEDED,
  type TutorDetails,
  type Verification,
} from "./types";
import { STATUS_TONES } from "./parts";

export function ReviewPanel({ tutor }: { tutor: TutorDetails }) {
  const t = useTranslations("tutors");
  const kinds = useTranslations("verification.kinds");
  const format = useFormatter();
  const { profile } = tutor;
  const sent = tutor.verifications.filter(({ status }) => status !== "draft");

  return (
    <>
      <h2 className="text-[17px] font-extrabold">{t("review")}</h2>
      <div className="flex items-center gap-3">
        {profile.photo_url && (
          // eslint-disable-next-line @next/next/no-img-element -- already small and square
          <img src={profile.photo_url} alt="" className="size-12 rounded-full" />
        )}
        <div className="min-w-0">
          <p className="text-lg font-extrabold">{profile.name}</p>
          <p className="text-[13px] text-muted">
            {[profile.institution, tutor.home_area, tutor.gender && t(`genders.${tutor.gender}`)]
              .filter(Boolean)
              .join(" · ")}
          </p>
          <a href={`tel:${tutor.phone}`} dir="ltr" className="text-[13px] underline">
            {tutor.phone}
          </a>
        </div>
      </div>
      {profile.about && <p className="text-sm leading-normal">{profile.about}</p>}

      <References tutorId={tutor.id} references={profile.references} />

      {sent.length === 0 && <p className="text-sm text-muted">{t("nothingSent")}</p>}
      {sent.map((verification) => (
        <Level
          key={`${verification.level}-${verification.submitted_at}`}
          tutor={tutor}
          verification={verification}
        />
      ))}

      {tutor.views.length > 0 && (
        <details className="text-[13px]">
          <summary className="font-bold">{t("views")}</summary>
          <ul className="mt-2 flex flex-col gap-1 text-muted">
            {tutor.views.map((view) => (
              <li key={`${view.at}${view.kind}`}>
                {view.viewer ?? "—"} · {kinds(view.kind)} ·{" "}
                {format.dateTime(new Date(view.at), {
                  day: "numeric",
                  month: "short",
                  hour: "numeric",
                  minute: "2-digit",
                })}
              </li>
            ))}
          </ul>
        </details>
      )}
      {tutor.can_suspend && (tutor.status === "active" || tutor.status === "suspended") && (
        <Suspension tutorId={tutor.id} suspended={tutor.status === "suspended"} />
      )}
    </>
  );
}

function References({
  tutorId,
  references,
}: {
  tutorId: number;
  references: TutorDetails["profile"]["references"];
}) {
  const t = useTranslations("tutors");
  const form = useSave();
  if (!references.length) return null;
  return (
    <section className="flex flex-col gap-2">
      <h3 className="text-sm font-extrabold">{t("references")}</h3>
      {form.error && <Notice tone="error">{form.error}</Notice>}
      {references.map((person) => (
        <div key={person.id} className="flex items-center justify-between gap-3 text-sm">
          <div>
            <b>{person.name}</b> <span className="text-muted">({person.relation})</span>
            <a href={`tel:${person.phone}`} dir="ltr" className="block text-[13px] underline">
              {person.phone}
            </a>
          </div>
          {person.called ? (
            <Badge tone="success">{t("called")}</Badge>
          ) : (
            <Button
              size="sm"
              variant="outline"
              disabled={form.pending}
              aria-label={t("markCalledFor", { name: person.name })}
              onClick={() =>
                form.save(() =>
                  apiPost(`/admin/tutors/${tutorId}/references/${person.id}/called`),
                )
              }
            >
              {t("markCalled")}
            </Button>
          )}
        </div>
      ))}
    </section>
  );
}

type Decision = "approved" | "reupload" | "rejected";

function Level({
  tutor,
  verification,
}: {
  tutor: TutorDetails;
  verification: Verification;
}) {
  const t = useTranslations("tutors");
  const v = useTranslations("verification");
  const form = useSave();
  const opening = useSave();
  const [chosen, setChosen] = useState<Decision>();
  const { level, status, documents } = verification;
  const { profile } = tutor;
  const called = profile.references.filter((person) => person.called).length;

  function open(id: number) {
    // Opened at once, because browsers block tabs that open after a wait.
    const tab = window.open("", "_blank");
    opening.save(async () => {
      try {
        const { data } = await apiPost<{ data: { url: string } }>(
          `/admin/documents/${id}/link`,
        );
        if (tab) {
          tab.opener = null;
          tab.location.replace(data.url);
        }
      } catch (error) {
        tab?.close();
        throw error;
      }
    });
  }

  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const button = (event.nativeEvent as SubmitEvent).submitter as HTMLButtonElement;
    const decision = button.value as Decision;
    const values = formValues(event.currentTarget);
    setChosen(decision);
    form.save(() =>
      apiPost(`/admin/tutors/${tutor.id}/verifications/${level}/decision`, {
        decision,
        checks: LEVELS[level].checks.filter((check) => check in values),
        reason: decision === "approved" ? null : values.reason || null,
        note: values.note || null,
      }),
    );
  }

  const button = (decision: Decision) => ({
    type: "submit" as const,
    value: decision,
    disabled: form.pending || !form.ready,
    loading: form.pending && chosen === decision,
  });

  return (
    <section
      aria-label={v(`levels.${level}.name`)}
      className="flex flex-col gap-3 border-t border-line pt-4"
    >
      <div className="flex items-center justify-between gap-3">
        <h3 className="text-sm font-extrabold">
          {t("levelTo", { n: level, name: v(`levels.${level}.name`) })}
        </h3>
        <Badge tone={STATUS_TONES[status]}>{v(`status.${status}`)}</Badge>
      </div>
      {opening.error && <Notice tone="error">{opening.error}</Notice>}
      <div className="grid grid-cols-2 gap-2">
        {documents.map((document) => (
          <button
            key={document.id}
            type="button"
            onClick={() => open(document.id)}
            className="flex min-h-16 flex-col items-center justify-center gap-1 rounded-xl border border-line-strong bg-surface-2 p-2 text-[13px] font-bold hover:border-primary"
          >
            <Icon name="external" size={16} />
            {v(`kinds.${document.kind}`)}
          </button>
        ))}
      </div>
      <p className="text-xs text-muted">{t("documentsNote")}</p>

      {status === "submitted" ? (
        <form onSubmit={onSubmit} noValidate className="flex flex-col gap-3">
          <div>
            {LEVELS[level].checks.map((check) => (
              <Checkbox key={check} name={check} label={t(`checks.${check}`)} />
            ))}
            {level === 2 && profile.teach_mode !== "online" && (
              <p className="py-2 text-sm">
                {t("referencesCalled", { n: called, total: REFERENCES_NEEDED })}
              </p>
            )}
            {level === 2 && profile.is_school_teacher && (
              <p className="py-2 text-sm">
                {t(profile.declaration_signed ? "declarationSigned" : "declarationMissing")}
              </p>
            )}
          </div>
          <SelectField label={t("reason")} name="reason" error={form.fields.reason}>
            <option value="">—</option>
            {REASONS.map((reason) => (
              <option key={reason} value={reason}>
                {v(`reasons.${reason}`)}
              </option>
            ))}
          </SelectField>
          <TextArea
            label={t("note")}
            name="note"
            rows={2}
            maxLength={1000}
            error={form.fields.note}
          />
          {form.error && <Notice tone="error">{form.error}</Notice>}
          <div className="flex flex-wrap gap-2">
            <Button {...button("approved")} className="flex-[1_1_120px]">
              {t("approve")}
            </Button>
            <Button {...button("reupload")} variant="outline" className="flex-[1_1_120px]">
              {t("askAgain")}
            </Button>
            <Button {...button("rejected")} variant="danger" className="flex-[1_1_100%]">
              {t("reject")}
            </Button>
          </div>
        </form>
      ) : (
        verification.reason && (
          <p className="text-sm">{v(`reasons.${verification.reason}`)}</p>
        )
      )}
    </section>
  );
}

function Suspension({ tutorId, suspended }: { tutorId: number; suspended: boolean }) {
  const t = useTranslations("tutors");
  const form = useSave();

  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const { note } = formValues(event.currentTarget);
    form.save(() =>
      apiPost(`/admin/tutors/${tutorId}/suspension`, { suspended: !suspended, note: note || null }),
    );
  }

  return (
    <details className="border-t border-line pt-4">
      <summary className="text-sm font-bold">{t(suspended ? "reopen" : "suspend")}</summary>
      <form onSubmit={onSubmit} noValidate className="mt-3 flex flex-col gap-3">
        {!suspended && <p className="text-[13px] text-muted">{t("suspendText")}</p>}
        <TextArea label={t("why")} name="note" rows={2} error={form.fields.note} />
        {form.error && <Notice tone="error">{form.error}</Notice>}
        <Button
          type="submit"
          variant={suspended ? "primary" : "danger"}
          loading={form.pending}
          disabled={!form.ready}
        >
          {t(suspended ? "reopen" : "suspend")}
        </Button>
      </form>
    </details>
  );
}
