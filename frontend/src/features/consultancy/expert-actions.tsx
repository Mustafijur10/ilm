"use client";

import { useTranslations } from "next-intl";
import { TextArea } from "@/components/ui/field";
import { SaveBar } from "@/features/save-bar";
import { useSave } from "@/features/use-save";
import { formValues } from "@/features/use-submit";
import { apiSend } from "@/lib/api-client";

export function NotesForm({ id, note, plan }: { id: number; note: string | null; plan: string | null }) {
  const t = useTranslations("consultant");
  const form = useSave();
  return (
    <form
      method="post"
      noValidate
      autoComplete="off"
      className="flex flex-col gap-4"
      onSubmit={(event) => {
        event.preventDefault();
        const values = formValues(event.currentTarget);
        form.save(() =>
          apiSend("PUT", `/consultant/bookings/${id}/notes`, { note: values.note || null, plan: values.plan || null }),
        );
      }}
    >
      <TextArea
        label={t("note")}
        hint={t("noteHint")}
        name="note"
        rows={9}
        maxLength={10000}
        defaultValue={note ?? ""}
        error={form.fields.note}
      />
      <TextArea
        label={t("plan")}
        hint={t("planHint")}
        name="plan"
        rows={6}
        maxLength={5000}
        defaultValue={plan ?? ""}
        error={form.fields.plan}
      />
      <SaveBar state={form} />
    </form>
  );
}
