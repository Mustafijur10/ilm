"use client";

import { useTranslations } from "next-intl";
import { Checkbox, SelectField, TextArea, TextField } from "@/components/ui/field";
import { ActionDialog } from "@/features/action-dialog";
import { apiSend } from "@/lib/api-client";

export type Note = {
  id: number;
  title: string;
  body: string | null;
  classroom_id: number | null;
  classroom: string | null;
  updated_at: string;
  shared: boolean;
  author: string;
};

export function NoteDialog({
  note,
  classrooms,
  teacher,
}: {
  note?: Note;
  classrooms: { id: number; title: string }[];
  teacher: boolean;
}) {
  const t = useTranslations("classes.notes");
  const ui = useTranslations("ui");
  return (
    <ActionDialog
      label={note ? t("edit") : t("add")}
      name={note && t("editOf", { title: note.title })}
      title={note ? note.title : t("add").replace("+ ", "")}
      submitLabel={ui("save")}
      size={note ? "sm" : "md"}
      variant={note ? "outline" : "primary"}
      send={({ title, body, classroom_id, shared }) =>
        apiSend(note ? "PUT" : "POST", note ? `/notes/${note.id}` : "/notes", {
          title,
          body: body || null,
          classroom_id: classroom_id ? Number(classroom_id) : null,
          ...(teacher && { shared: shared === "on" }),
        })
      }
    >
      {(fields) => (
        <>
          <TextField label={t("title")} name="title" maxLength={120} defaultValue={note?.title} error={fields.title} />
          <TextArea label={t("body")} name="body" rows={8} defaultValue={note?.body ?? ""} error={fields.body} />
          <SelectField
            label={t("classroom")}
            name="classroom_id"
            defaultValue={note?.classroom_id ?? ""}
            error={fields.classroom_id}
          >
            <option value="">{t("none")}</option>
            {classrooms.map(({ id, title }) => (
              <option key={id} value={id}>
                {title}
              </option>
            ))}
          </SelectField>
          {teacher && <Checkbox name="shared" label={t("share")} defaultChecked={note?.shared} />}
        </>
      )}
    </ActionDialog>
  );
}

export function RemoveNote({ note }: { note: Note }) {
  const t = useTranslations("classes.notes");
  return (
    <ActionDialog
      label={t("remove")}
      name={t("removeOf", { title: note.title })}
      variant="ghost"
      size="sm"
      danger
      send={() => apiSend("DELETE", `/notes/${note.id}`)}
    >
      <p className="text-sm">{t("removeText")}</p>
    </ActionDialog>
  );
}
