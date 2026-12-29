"use client";

import { useState } from "react";
import { useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/display";
import { Checkbox, TextArea, TextField } from "@/components/ui/field";
import { FileUpload } from "@/components/ui/file-upload";
import { ActionButton, ActionDialog } from "@/features/action-dialog";
import { Notice } from "@/features/auth/parts";
import { SaveBar } from "@/features/save-bar";
import { useSave } from "@/features/use-save";
import { formValues, useSubmit } from "@/features/use-submit";
import { useRouter } from "@/i18n/navigation";
import { apiPost, apiSend } from "@/lib/api-client";
import { shrinkImage } from "@/lib/image";
import { useWhen } from "./parts";
import type { Lesson, Material, StudentRow } from "./types";

const room = (id: number) => `/teacher/classrooms/${id}`;

/** Sends what was typed together with a chosen file. */
async function withFile(values: Record<string, unknown>) {
  const body = new FormData();
  for (const [name, value] of Object.entries(values)) {
    if (value instanceof File) {
      if (value.size) body.set(name, await shrinkImage(value));
    } else if (value) body.set(name, String(value));
  }
  return body;
}

export function SubmitClassroom({ id, listing }: { id: number; listing: string | null }) {
  const t = useTranslations("classes.teacher");
  const form = useTranslations("classes.form");
  const router = useRouter();
  const { submit, ready, pending, error } = useSubmit();
  return (
    <div className="flex basis-full flex-col items-start gap-2">
      {error && <Notice tone="error">{error}</Notice>}
      <Button
        loading={pending}
        disabled={!ready}
        onClick={() =>
          submit(
            async () => {
              const { data } = await apiPost<{ data: { order: string | null } }>(`${room(id)}/submit`);
              if (data.order) router.push(`/checkout/${data.order}`);
              else router.refresh();
            },
            { stayBusy: false },
          )
        }
      >
        {t("submit")}
      </Button>
      <p className="text-[13px] text-muted">
        {t("submitNote")} {listing && form("listing", { fee: listing })}
      </p>
    </div>
  );
}

export function PauseClassroom({ id, paused }: { id: number; paused: boolean }) {
  const t = useTranslations("classes.teacher");
  if (paused) {
    return <ActionButton send={() => apiPost(`${room(id)}/pause`, { paused: false })}>{t("resume")}</ActionButton>;
  }
  return (
    <ActionDialog label={t("pause")} variant="outline" send={() => apiPost(`${room(id)}/pause`, { paused: true })}>
      <p className="text-sm leading-relaxed">{t("pauseText")}</p>
    </ActionDialog>
  );
}

export function CloseClassroom({ id }: { id: number }) {
  const t = useTranslations("classes.teacher");
  return (
    <ActionDialog label={t("close")} variant="ghost" danger send={() => apiPost(`${room(id)}/close`)}>
      <p className="text-sm leading-relaxed">{t("closeText")}</p>
    </ActionDialog>
  );
}

export function InviteLink({ path }: { path: string }) {
  const t = useTranslations("classes.teacher");
  const [copied, setCopied] = useState(false);
  return (
    <div className="flex flex-col gap-2 border-t border-line pt-3">
      <p className="font-bold">{t("invite")}</p>
      <p className="rounded-lg bg-surface-2 px-3 py-2 text-[13px] break-all">{path}</p>
      <Button
        size="sm"
        variant="outline"
        onClick={() => navigator.clipboard.writeText(window.location.origin + path).then(() => setCopied(true))}
      >
        {t(copied ? "copied" : "copy")}
      </Button>
    </div>
  );
}

export function MessageStudent({ student }: { student: StudentRow }) {
  const t = useTranslations("classes.teacher");
  return (
    <ActionDialog
      label={t("message")}
      name={t("messageOf", { name: student.student_name })}
      title={t("messageOf", { name: student.student_name })}
      submitLabel={t("send")}
      size="sm"
      variant="outline"
      send={({ body }) => apiPost(`${room(student.classroom_id)}/posts`, { body, enrolment_id: student.id })}
    >
      {(fields) => (
        <>
          <p className="text-sm text-muted">{t("messageText")}</p>
          <TextArea label={t("text")} hint={t("postNote")} name="body" maxLength={1000} error={fields.body} />
        </>
      )}
    </ActionDialog>
  );
}

export function PostToAll({ id }: { id: number }) {
  const t = useTranslations("classes.teacher");
  const form = useSave();
  return (
    <Card>
      <form
        method="post"
        noValidate
        className="flex flex-col gap-3.5"
        onSubmit={(event) => {
          event.preventDefault();
          const element = event.currentTarget;
          form.save(() => apiPost(`${room(id)}/posts`, formValues(element))).then((done) => done && element.reset());
        }}
      >
        <TextArea
          label={t("postAll")}
          hint={t("postNote")}
          name="body"
          rows={3}
          maxLength={1000}
          error={form.fields.body}
        />
        <SaveBar state={form} label={t("send")} />
      </form>
    </Card>
  );
}

export function AddLesson({ id }: { id: number }) {
  const t = useTranslations("classes.teacher");
  const ui = useTranslations("ui");
  return (
    <ActionDialog
      label={t("addLesson")}
      submitLabel={ui("save")}
      className="self-start"
      send={({ minutes, topic, ...values }) =>
        apiPost(`${room(id)}/lessons`, { ...values, minutes: Number(minutes), topic: topic || null })
      }
    >
      {(fields) => (
        <>
          <TextField label={t("day")} name="day" type="date" error={fields.day} />
          <div className="grid grid-cols-2 items-start gap-4">
            <TextField label={t("time")} name="time" type="time" error={fields.time} />
            <TextField label={t("minutes")} name="minutes" type="number" defaultValue={60} error={fields.minutes} />
          </div>
          <TextField label={t("topic")} name="topic" maxLength={160} error={fields.topic} />
        </>
      )}
    </ActionDialog>
  );
}

export function SetTopic({ lesson }: { lesson: Lesson }) {
  const t = useTranslations("classes.teacher");
  const ui = useTranslations("ui");
  const time = useWhen()(lesson.starts_at);
  return (
    <ActionDialog
      label={t("setTopic")}
      name={t("setTopicOf", { time })}
      title={time}
      submitLabel={ui("save")}
      size="sm"
      variant="ghost"
      send={({ topic }) => apiSend("PATCH", `/teacher/lessons/${lesson.id}`, { topic: topic || null })}
    >
      {(fields) => (
        <TextField label={t("topic")} name="topic" maxLength={160} defaultValue={lesson.topic ?? ""} error={fields.topic} />
      )}
    </ActionDialog>
  );
}

export function CancelLesson({ lesson }: { lesson: Lesson }) {
  const t = useTranslations("classes.teacher");
  const time = useWhen()(lesson.starts_at);
  return (
    <ActionDialog
      label={t("cancelLesson")}
      name={t("cancelOf", { time })}
      size="sm"
      variant="ghost"
      danger
      send={() => apiPost(`/teacher/lessons/${lesson.id}/cancel`)}
    >
      <p className="text-sm">
        {time}. {t("cancelText")}
      </p>
    </ActionDialog>
  );
}

export function Attendance({
  lesson,
  students,
}: {
  lesson: Lesson & { present: number[]; marked: boolean };
  students: StudentRow[];
}) {
  const t = useTranslations("classes.teacher");
  const ui = useTranslations("ui");
  const time = useWhen()(lesson.starts_at);
  return (
    <ActionDialog
      label={t("attendance")}
      name={t("attendanceOf", { time })}
      title={t("attendanceOf", { time })}
      submitLabel={ui("save")}
      size="sm"
      variant="outline"
      send={(values) =>
        apiPost(`/teacher/lessons/${lesson.id}/attendance`, {
          present: students.map(({ id }) => id).filter((id) => values[`s${id}`]),
        })
      }
    >
      <p className="text-sm text-muted">{t("attendanceText")}</p>
      <div className="max-h-[50vh] overflow-y-auto">
        {students.map((student) => (
          <Checkbox
            key={student.id}
            name={`s${student.id}`}
            label={student.student_name}
            defaultChecked={!lesson.marked || lesson.present.includes(student.id)}
          />
        ))}
      </div>
    </ActionDialog>
  );
}

export function AddMaterial({ id }: { id: number }) {
  const t = useTranslations("classes.teacher");
  const ui = useTranslations("ui");
  return (
    <ActionDialog
      label={t("addMaterial")}
      submitLabel={ui("save")}
      className="self-start"
      send={async (values) => apiPost(`${room(id)}/materials`, await withFile(values))}
    >
      {(fields) => (
        <>
          <TextField label={t("materialTitle")} name="title" maxLength={120} error={fields.title} />
          <FileUpload label={t("file")} hint={t("fileHint")} name="file" accept="application/pdf,image/*,video/mp4" />
          {fields.file && <Notice tone="error">{fields.file}</Notice>}
          <TextField label={t("orLink")} name="link" type="url" error={fields.link} />
        </>
      )}
    </ActionDialog>
  );
}

export function RemoveMaterial({ item }: { item: Material }) {
  const t = useTranslations("classes.teacher");
  return (
    <ActionDialog
      label={t("remove")}
      name={t("removeOf", { title: item.title })}
      size="sm"
      variant="ghost"
      danger
      send={() => apiSend("DELETE", `/teacher/materials/${item.id}`)}
    >
      <p className="text-sm">{t("removeText")}</p>
    </ActionDialog>
  );
}

export function AddAssignment({ id }: { id: number }) {
  const t = useTranslations("classes.teacher");
  const ui = useTranslations("ui");
  return (
    <ActionDialog
      label={t("addAssignment")}
      submitLabel={ui("save")}
      send={async (values) => apiPost(`${room(id)}/assignments`, await withFile(values))}
    >
      {(fields) => (
        <>
          <TextField label={t("materialTitle")} name="title" maxLength={120} error={fields.title} />
          <TextArea label={t("instructions")} name="instructions" maxLength={5000} error={fields.instructions} />
          <div className="grid items-start gap-4 sm:grid-cols-2">
            <TextField label={t("due")} name="due" type="datetime-local" error={fields.due} />
            <TextField label={t("marks")} name="marks" type="number" min={1} error={fields.marks} />
          </div>
          <FileUpload label={t("file")} hint={t("fileHint")} name="file" accept="application/pdf,image/*,video/mp4" />
          {fields.file && <Notice tone="error">{fields.file}</Notice>}
        </>
      )}
    </ActionDialog>
  );
}

export function NewBatch({ id, title }: { id: number; title: string }) {
  const t = useTranslations("classes.teacher");
  const form = useTranslations("classes.form");
  const router = useRouter();
  return (
    <ActionDialog
      label={t("newBatch")}
      submitLabel={form("save")}
      className="self-start"
      send={async (values) => {
        const { data } = await apiPost<{ data: { id: number } }>(`${room(id)}/copy`, values);
        router.push(`/teacher/classrooms/${data.id}`);
      }}
    >
      {(fields) => (
        <>
          <p className="text-sm text-muted">{t("newBatchText")}</p>
          <TextField label={form("title")} name="title" defaultValue={title} maxLength={120} error={fields.title} />
          <TextField label={t("starts")} name="starts_on" type="date" error={fields.starts_on} />
        </>
      )}
    </ActionDialog>
  );
}

export function CheckWork({
  id,
  student,
  marks,
  mark,
  feedback,
}: {
  id: number;
  student: string;
  marks: number | null;
  mark: number | null;
  feedback: string | null;
}) {
  const t = useTranslations("classes.teacher");
  return (
    <ActionDialog
      label={t("check")}
      name={t("checkOf", { name: student })}
      title={student}
      submitLabel={t("saveMark")}
      size="sm"
      send={(values) =>
        apiPost(`/teacher/submissions/${id}/check`, {
          ...(marks !== null && { mark: values.mark === "" ? null : Number(values.mark) }),
          feedback: values.feedback || null,
        })
      }
    >
      {(fields) => (
        <>
          {marks !== null && (
            <TextField
              label={t("mark", { max: marks })}
              name="mark"
              type="number"
              min={0}
              max={marks}
              defaultValue={mark ?? ""}
              error={fields.mark}
            />
          )}
          <TextArea label={t("feedback")} name="feedback" maxLength={1000} defaultValue={feedback ?? ""} error={fields.feedback} />
        </>
      )}
    </ActionDialog>
  );
}

export function RemoveWork({ kind, id, title, classroom }: { kind: "assignments" | "tests"; id: number; title: string; classroom: number }) {
  const t = useTranslations("classes.teacher");
  const router = useRouter();
  return (
    <ActionDialog
      label={t("remove")}
      name={t("removeOf", { title })}
      size="sm"
      variant="ghost"
      danger
      className="self-start"
      send={async () => {
        await apiSend("DELETE", `/teacher/${kind}/${id}`);
        router.replace(`/teacher/classrooms/${classroom}`);
      }}
    >
      <p className="text-sm">{t("removeText")}</p>
    </ActionDialog>
  );
}
