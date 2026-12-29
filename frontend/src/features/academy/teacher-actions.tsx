"use client";

import { useTranslations } from "next-intl";
import { Checkbox, SelectField, TextArea } from "@/components/ui/field";
import { ActionDialog } from "@/features/action-dialog";
import { apiPost } from "@/lib/api-client";

const RESULTS = ["done", "missed", "teacher_missed"] as const;

/** For the teacher, and for staff when a teacher forgot. */
export function MarkSession({ id, student, api = "/teacher/academy" }: { id: number; student: string; api?: string }) {
  const t = useTranslations("academy.mark");
  return (
    <ActionDialog
      label={t("mark")}
      name={t("markOf", { student })}
      submitLabel={t("save")}
      size="sm"
      send={({ status, note }) => apiPost(`${api}/classes/${id}/mark`, { status, note: note || null })}
    >
      {(fields) => (
        <>
          <fieldset>
            <legend className="mb-1 text-sm font-bold">{t("how")}</legend>
            {RESULTS.map((result) => (
              <Checkbox
                key={result}
                type="radio"
                name="status"
                value={result}
                defaultChecked={result === "done"}
                label={t(result)}
              />
            ))}
          </fieldset>
          <TextArea label={t("note")} name="note" rows={2} maxLength={500} error={fields.note} />
        </>
      )}
    </ActionDialog>
  );
}

export function WriteReport({ id, student, again }: { id: number; student: string; again: boolean }) {
  const t = useTranslations("academy.report");
  return (
    <ActionDialog
      label={t(again ? "again" : "write")}
      name={t("writeOf", { student })}
      submitLabel={t("send")}
      size="sm"
      variant={again ? "outline" : "primary"}
      send={({ rating, progress, next_goals }) =>
        apiPost(`/teacher/academy/students/${id}/report`, { rating: Number(rating), progress, next_goals: next_goals || null })
      }
    >
      {(fields) => (
        <>
          <SelectField label={t("rating")} name="rating" defaultValue="4">
            {([5, 4, 3, 2, 1] as const).map((rating) => (
              <option key={rating} value={rating}>
                {t(`ratings.${rating}`)}
              </option>
            ))}
          </SelectField>
          <TextArea label={t("progress")} name="progress" maxLength={2000} error={fields.progress} />
          <TextArea label={t("goals")} name="next_goals" rows={2} maxLength={1000} error={fields.next_goals} />
        </>
      )}
    </ActionDialog>
  );
}
