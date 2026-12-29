"use client";

import { useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { Badge, Card } from "@/components/ui/display";
import { FileUpload } from "@/components/ui/file-upload";
import { Notice, TextLink } from "@/features/auth/parts";
import { useSave } from "@/features/use-save";
import { apiPost, apiSend } from "@/lib/api-client";
import { shrinkImage } from "@/lib/image";
import { STATUS_TONES } from "./parts";
import { LEVELS, type DocumentKind, type Level, type Verification } from "./types";

const ACCEPT: Record<DocumentKind, string> = {
  nid_front: "image/jpeg,image/png,image/webp,application/pdf",
  nid_back: "image/jpeg,image/png,image/webp,application/pdf",
  selfie: "image/jpeg,image/png,image/webp",
  student_id: "image/jpeg,image/png,image/webp,application/pdf",
  certificate: "image/jpeg,image/png,image/webp,application/pdf",
  teaching_video: "video/mp4,video/webm,video/quicktime",
};

const HINTS: Partial<Record<DocumentKind, "videoHint" | "photoHint">> = {
  teaching_video: "videoHint",
  selfie: "photoHint",
};

export function VerificationLevels({ verifications }: { verifications: Verification[] }) {
  return ([2, 3, 4] as const).map((level) => (
    <LevelCard
      key={level}
      level={level}
      verification={verifications.find((item) => item.level === level)}
    />
  ));
}

function LevelCard({ level, verification }: { level: Level; verification?: Verification }) {
  const t = useTranslations("verification");
  const send = useSave();
  const status = verification?.status ?? "draft";
  const open = status === "draft" || status === "reupload";
  const documents = verification?.documents ?? [];
  const { kinds } = LEVELS[level];
  const complete =
    level === 2
      ? kinds.every((kind) => documents.some((document) => document.kind === kind))
      : documents.length > 0;

  return (
    <Card id={`level-${level}`} className="flex scroll-mt-24 flex-col gap-4">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2 className="text-[17px] font-extrabold">
            {level}. {t(`levels.${level}.name`)}
          </h2>
          <p className="mt-1 text-sm text-muted">{t(`levels.${level}.text`)}</p>
        </div>
        {verification && <Badge tone={STATUS_TONES[status]}>{t(`status.${status}`)}</Badge>}
      </div>
      {verification?.reason && (
        <Notice tone="error">{t(`reasons.${verification.reason}`)}</Notice>
      )}
      {status === "submitted" && <Notice tone="info">{t("inReview")}</Notice>}
      {open && (
        <>
          <div className="grid items-start gap-4 sm:grid-cols-3">
            {kinds.map((kind) => (
              <DocumentSlot
                key={kind}
                level={level}
                kind={kind}
                documents={documents.filter((document) => document.kind === kind)}
              />
            ))}
          </div>
          {send.error && (
            <Notice tone="error">
              {send.error} <TextLink href="/teacher/profile">{t("openProfile")}</TextLink>
            </Notice>
          )}
          <Button
            className="self-start"
            loading={send.pending}
            disabled={!send.ready || !complete}
            onClick={() =>
              send.save(() => apiPost(`/tutor/verifications/${level}/submit`))
            }
          >
            {t("send")}
          </Button>
        </>
      )}
    </Card>
  );
}

function DocumentSlot({
  level,
  kind,
  documents,
}: {
  level: Level;
  kind: DocumentKind;
  documents: Verification["documents"];
}) {
  const t = useTranslations("verification");
  const form = useSave();

  function upload(file: File | null) {
    if (!file) return;
    form.save(async () => {
      const body = new FormData();
      body.append("kind", kind);
      body.append("file", await shrinkImage(file));
      await apiPost(`/tutor/verifications/${level}/documents`, body);
    });
  }

  return (
    <div className="flex min-w-0 flex-col gap-2">
      {/* A new key empties the box once the file is on the list below. */}
      <FileUpload
        key={documents.map(({ id }) => id).join()}
        label={t(`kinds.${kind}`)}
        hint={t(HINTS[kind] ?? "fileHint")}
        accept={ACCEPT[kind]}
        disabled={form.pending || !form.ready}
        onSelect={upload}
      />
      <div role="status" className="text-[13px]">
        {form.pending && t("uploading")}
      </div>
      {(form.error ?? form.fields.file) && (
        <p role="alert" className="text-[13px] font-semibold text-danger">
          {form.error ?? form.fields.file}
        </p>
      )}
      {documents.map((document) => (
        <div
          key={document.id}
          className="flex items-center justify-between gap-2 rounded-lg bg-success-soft px-3 text-[13px] text-success-ink"
        >
          <span className="truncate">✓ {document.original_name}</span>
          <button
            type="button"
            disabled={form.pending}
            aria-label={t("removeFile", { name: t(`kinds.${kind}`) })}
            onClick={() =>
              form.save(() => apiSend("DELETE", `/tutor/documents/${document.id}`))
            }
            className="min-h-10 px-1 font-bold"
          >
            ✕
          </button>
        </div>
      ))}
    </div>
  );
}
