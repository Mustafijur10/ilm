"use client";

import { useRef, useState } from "react";
import { useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { TextArea, TextField } from "@/components/ui/field";
import { FileUpload } from "@/components/ui/file-upload";
import { Notice } from "@/features/auth/parts";
import { useSubmit } from "@/features/use-submit";
import { apiPost } from "@/lib/api-client";
import { shrinkImage } from "@/lib/image";

export type Both = { en: string | null; bn: string | null };
export const NO_TEXT: Both = { en: null, bn: null };
const LANGUAGES = ["bn", "en"] as const;

/** The same text in both languages, side by side. Read it back with `bothOf`. */
export function BothFields({
  label,
  name,
  value,
  max,
  rows,
  rich = false,
  errors = {},
  errorName = name,
}: {
  label: string;
  name: string;
  value: Both;
  max: number;
  /** A larger box for longer texts. */
  rows?: number;
  /** Adds buttons for bold words, headings, lists and links. */
  rich?: boolean;
  errors?: Record<string, string>;
  errorName?: string;
}) {
  const t = useTranslations("adminContent");
  return (
    <div className="grid items-start gap-3 md:grid-cols-2">
      {LANGUAGES.map((language) => {
        const props = {
          label: t(`in.${language}`, { label }),
          name: `${name}.${language}`,
          lang: language,
          maxLength: max,
          defaultValue: value[language] ?? "",
          error: errors[`${errorName}.${language}`],
        };
        if (rich) return <RichField key={language} {...props} rows={rows} />;
        return rows ? (
          <TextArea key={language} {...props} rows={rows} />
        ) : (
          <TextField key={language} {...props} />
        );
      })}
    </div>
  );
}

const TOOLS = {
  bold: ["**", "**"],
  heading: ["\n\n## ", "\n\n"],
  list: ["\n\n- ", ""],
  link: ["[", "](https://)"],
} as const;
const SIGNS = { bold: "B", heading: "H", list: "•", link: "🔗" };

function RichField(props: React.ComponentProps<typeof TextArea>) {
  const t = useTranslations("adminContent.tools");
  const box = useRef<HTMLTextAreaElement>(null);

  function use(tool: keyof typeof TOOLS) {
    const area = box.current!;
    const { selectionStart: start, selectionEnd: end, value } = area;
    const [before, after] = TOOLS[tool];
    const lead = start === 0 ? before.trimStart() : before;
    area.setRangeText(lead + value.slice(start, end) + after, start, end, "end");
    area.dispatchEvent(new Event("input", { bubbles: true }));
    area.focus();
  }

  return (
    <div className="flex flex-col gap-1.5">
      <TextArea ref={box} {...props} />
      <div className="flex gap-1.5">
        {(Object.keys(TOOLS) as (keyof typeof TOOLS)[]).map((tool) => (
          <button
            key={tool}
            type="button"
            aria-label={t(tool)}
            title={t(tool)}
            onClick={() => use(tool)}
            className="size-10 rounded-lg border border-line font-bold hover:bg-surface-2"
          >
            {SIGNS[tool]}
          </button>
        ))}
      </div>
    </div>
  );
}

/** Empty boxes become null, as the API expects. */
export function bothOf(form: FormData, name: string): Both {
  const read = (language: "en" | "bn") =>
    String(form.get(`${name}.${language}`) ?? "").trim() || null;
  return { en: read("en"), bn: read("bn") };
}

type Picture = { name: string; url: string } | null;

/** Uploads a picture at once and keeps its name in a hidden field. */
export function PictureField({
  label,
  hint,
  name,
  use,
  value,
  url,
  onChange,
}: {
  label: string;
  hint: string;
  name: string;
  use: "banner" | "banner_mobile" | "share" | "person";
  value: string | null;
  url: string | null;
  onChange?: (url: string | null) => void;
}) {
  const t = useTranslations("adminContent");
  const { submit, pending, error, fields } = useSubmit();
  const [picture, setPicture] = useState<Picture>(value && url ? { name: value, url } : null);

  function change(next: Picture) {
    setPicture(next);
    onChange?.(next?.url ?? null);
  }

  function upload(file: File | null) {
    if (!file) return;
    submit(
      async () => {
        const form = new FormData();
        form.append("image", await shrinkImage(file));
        form.append("use", use);
        const { data } = await apiPost<{ data: { name: string; url: string } }>(
          "/admin/images",
          form,
        );
        change(data);
      },
      { stayBusy: false },
    );
  }

  const problem = error ?? fields.image;
  return (
    <div className="flex flex-col gap-2" aria-busy={pending}>
      <input type="hidden" name={name} value={picture?.name ?? ""} />
      {picture && (
        <div className="flex items-center gap-3">
          {/* eslint-disable-next-line @next/next/no-img-element -- already cut to size */}
          <img
            src={picture.url}
            alt={label}
            className="h-20 w-32 rounded-lg border border-line object-cover"
          />
          <Button size="sm" variant="outline" onClick={() => change(null)}>
            {t("removePicture")}
          </Button>
        </div>
      )}
      <FileUpload
        label={label}
        hint={pending ? t("uploading") : hint}
        accept="image/*"
        disabled={pending}
        onSelect={upload}
      />
      {problem && <Notice tone="error">{problem}</Notice>}
    </div>
  );
}

/** Moves one item up or down. */
export function moved<T>(list: T[], index: number, step: -1 | 1): T[] {
  const next = [...list];
  const [item] = next.splice(index, 1);
  next.splice(index + step, 0, item);
  return next;
}

export function MoveButtons({
  name,
  index,
  last,
  disabled,
  onMove,
}: {
  name: string;
  index: number;
  last: number;
  disabled?: boolean;
  onMove: (step: -1 | 1) => void;
}) {
  const t = useTranslations("adminContent");
  return (
    <span className="flex flex-none gap-1">
      {([-1, 1] as const).map((step) => (
        <button
          key={step}
          type="button"
          aria-label={t(step === -1 ? "up" : "down", { name })}
          disabled={disabled || (step === -1 ? index === 0 : index === last)}
          onClick={() => onMove(step)}
          className="size-10 rounded-lg border border-line font-bold hover:bg-surface-2 disabled:opacity-40"
        >
          <span aria-hidden="true">{step === -1 ? "↑" : "↓"}</span>
        </button>
      ))}
    </span>
  );
}
