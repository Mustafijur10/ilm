"use client";

import { useState, type FormEvent } from "react";
import { useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { SelectField, TextArea, TextField } from "@/components/ui/field";
import { FileUpload } from "@/components/ui/file-upload";
import { Notice } from "@/features/auth/parts";
import { useSubmit } from "@/features/use-submit";
import { apiPost } from "@/lib/api-client";
import { shrinkImage } from "@/lib/image";
import { REPORT_TYPES, type Person } from "./types";

export function ReportForm({
  visitor,
  people,
  person,
  tutor,
}: {
  visitor: boolean;
  people: Person[];
  person?: string;
  tutor?: { slug: string; name: string };
}) {
  const t = useTranslations("report");
  const { submit, ready, pending, error, fields } = useSubmit();
  const [sent, setSent] = useState<string>();
  const [files, setFiles] = useState<File[]>([]);

  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    for (const [name, value] of [...form]) if (value === "") form.delete(name);
    submit(
      async () => {
        for (const file of files) form.append("files[]", await shrinkImage(file));
        const { data } = await apiPost<{ data: { reference: string } }>("/reports", form);
        setSent(data.reference);
      },
      { stayBusy: false },
    );
  }

  if (sent) {
    return (
      <Notice tone="success">
        {t("done", { reference: sent })} {t("doneText")}
      </Notice>
    );
  }
  const fileProblem =
    fields.files ??
    Object.entries(fields).find(([name]) => name.startsWith("files."))?.[1];
  return (
    <form method="post" noValidate onSubmit={onSubmit} className="grid gap-4 sm:grid-cols-2">
      {error && (
        <div className="sm:col-span-2">
          <Notice tone="error">{error}</Notice>
        </div>
      )}
      <SelectField label={t("type")} name="type" error={fields.type}>
        {REPORT_TYPES.map((type) => (
          <option key={type} value={type}>
            {t(`types.${type}`)}
          </option>
        ))}
      </SelectField>
      {tutor ? (
        <div className="flex flex-col gap-1.5 text-sm">
          <input type="hidden" name="tutor" value={tutor.slug} />
          <b>{t("about")}</b>
          <p className="flex min-h-12 items-center text-[15px]">{tutor.name}</p>
        </div>
      ) : people.length > 0 ? (
        <SelectField
          label={t("about")}
          name="person"
          defaultValue={people.some(({ key }) => key === person) ? person : ""}
          error={fields.person}
        >
          <option value="">{t("nobody")}</option>
          {people.map(({ key, name, placement }) => (
            <option key={key} value={key}>
              {[name, placement].filter(Boolean).join(" · ")}
            </option>
          ))}
        </SelectField>
      ) : (
        <TextField
          label={t("about")}
          name="about"
          maxLength={160}
          hint={t("aboutHint")}
          error={fields.about}
        />
      )}
      {visitor && (
        <>
          <TextField label={t("name")} name="name" autoComplete="name" error={fields.name} />
          <TextField
            label={t("phone")}
            name="phone"
            type="tel"
            autoComplete="tel"
            placeholder="01XXXXXXXXX"
            error={fields.phone}
          />
        </>
      )}
      <div className="flex flex-col gap-4 sm:col-span-2">
        <TextArea
          label={t("details")}
          name="details"
          rows={6}
          maxLength={3000}
          hint={t("detailsHint")}
          error={fields.details}
        />
        <FileUpload
          label={t("files")}
          hint={t("filesHint")}
          accept="image/*"
          multiple
          onFiles={(list) => setFiles(list)}
        />
        {fileProblem && <Notice tone="error">{fileProblem}</Notice>}
        <Button type="submit" size="lg" loading={pending} disabled={!ready}>
          {t("send")}
        </Button>
        <p className="text-[13px] text-muted">{t("private")}</p>
      </div>
    </form>
  );
}
