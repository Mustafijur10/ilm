"use client";

import { useState } from "react";
import { useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { SelectField, TextArea } from "@/components/ui/field";
import { ActionButton, ActionDialog } from "@/features/action-dialog";
import { Notice } from "@/features/auth/parts";
import { useSave } from "@/features/use-save";
import { ApiError, apiGet, apiPost, apiSend } from "@/lib/api-client";

export function AnswerMessage({ id, name }: { id: number; name: string }) {
  const t = useTranslations("adminMessages");
  return (
    <ActionDialog
      size="sm"
      label={t("answer")}
      title={t("answerTo", { name })}
      send={(values) => apiPost(`/admin/messages/${id}/answer`, { note: values.note || null })}
    >
      {(fields) => (
        <TextArea label={t("note")} name="note" maxLength={1000} error={fields.note} />
      )}
    </ActionDialog>
  );
}

const path = (id: number) => `/admin/reports/${id}`;

export function ReportContacts({ id }: { id: number }) {
  const t = useTranslations("adminReports");
  const { save, ready, pending, error } = useSave();
  const [phones, setPhones] = useState<{ reporter: string | null; about: string | null }>();

  if (phones) {
    return (
      <dl className="grid gap-3 text-sm sm:grid-cols-2">
        {(["reporter", "about"] as const).map((side) => (
          <div key={side}>
            <dt className="text-xs font-bold text-muted">{t(side)}</dt>
            <dd className="font-extrabold">
              {phones[side] ? <a href={`tel:${phones[side]}`}>{phones[side]}</a> : "—"}
            </dd>
          </div>
        ))}
      </dl>
    );
  }
  return (
    <div className="flex flex-col items-start gap-2">
      <Button
        variant="outline"
        loading={pending}
        disabled={!ready}
        onClick={() =>
          save(async () => {
            const answer = await apiGet<{ data: NonNullable<typeof phones> }>(
              `${path(id)}/contacts`,
            );
            if (!answer) throw new ApiError({ code: "offline" });
            setPhones(answer.data);
          })
        }
      >
        {t("showPhones")}
      </Button>
      {error && <Notice tone="error">{error}</Notice>}
    </div>
  );
}

export function AddNote({ id }: { id: number }) {
  const t = useTranslations("adminReports");
  return (
    <ActionDialog
      variant="outline"
      label={t("addNote")}
      submitLabel={t("saveNote")}
      send={(values) => apiPost(`${path(id)}/notes`, values)}
    >
      {(fields) => (
        <>
          <SelectField label={t("noteKind")} name="kind">
            <option value="note">{t("kinds.note")}</option>
            <option value="called">{t("kinds.called")}</option>
          </SelectField>
          <TextArea label={t("noteText")} name="note" maxLength={1000} error={fields.note} />
        </>
      )}
    </ActionDialog>
  );
}

export function ChangeSeverity({ id, severity }: { id: number; severity: string }) {
  const t = useTranslations("adminReports");
  return (
    <ActionDialog
      variant="outline"
      label={t("changeSeverity")}
      send={(values) => apiPost(`${path(id)}/severity`, values)}
    >
      <SelectField label={t("severity")} name="severity" defaultValue={severity}>
        {(["high", "medium", "low"] as const).map((item) => (
          <option key={item} value={item}>
            {t(`severities.${item}`)}
          </option>
        ))}
      </SelectField>
    </ActionDialog>
  );
}

export function PauseContact({ id, paused }: { id: number; paused: boolean }) {
  const t = useTranslations("adminReports");
  return (
    <ActionButton
      variant="outline"
      send={() => apiPost(`${path(id)}/pause`, { paused: !paused })}
    >
      {t(paused ? "allowContact" : "pauseContact")}
    </ActionButton>
  );
}

export function SuspendAccount({ id, name }: { id: number; name: string }) {
  const t = useTranslations("adminReports");
  return (
    <ActionDialog
      variant="danger"
      danger
      label={t("suspend")}
      title={t("suspendName", { name })}
      send={(values) => apiPost(`${path(id)}/suspend`, values)}
    >
      {(fields) => (
        <>
          <p className="text-sm text-muted">{t("suspendText")}</p>
          <TextArea label={t("reason")} name="reason" maxLength={1000} error={fields.reason} />
        </>
      )}
    </ActionDialog>
  );
}

export function ResolveReport({ id }: { id: number }) {
  const t = useTranslations("adminReports");
  return (
    <ActionDialog label={t("resolve")} send={(values) => apiPost(`${path(id)}/resolve`, values)}>
      {(fields) => (
        <>
          <SelectField label={t("outcome")} name="outcome" error={fields.outcome}>
            {(["settled", "warned", "suspended", "no_action"] as const).map((item) => (
              <option key={item} value={item}>
                {t(`outcomes.${item}`)}
              </option>
            ))}
          </SelectField>
          <TextArea
            label={t("answer")}
            hint={t("answerHint")}
            name="answer"
            maxLength={1000}
            error={fields.answer}
          />
        </>
      )}
    </ActionDialog>
  );
}

export function ReopenAccount({ user, name }: { user: number; name: string }) {
  const t = useTranslations("adminReports");
  return (
    <ActionDialog
      size="sm"
      variant="outline"
      label={t("reopen")}
      name={t("reopenName", { name })}
      title={t("reopenName", { name })}
      send={() => apiSend("DELETE", `/admin/suspensions/${user}`)}
    >
      <p className="text-sm text-muted">{t("reopenText")}</p>
    </ActionDialog>
  );
}
