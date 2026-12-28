"use client";

import { useId, useState } from "react";
import { useTranslations } from "next-intl";
import { Icon } from "./icon";

export function FileUpload({
  label,
  hint,
  accept,
  name,
  onSelect,
}: {
  label: string;
  hint?: string;
  accept?: string;
  name?: string;
  onSelect?: (file: File | null) => void;
}) {
  const t = useTranslations("ui");
  const id = useId();
  const [fileName, setFileName] = useState<string | null>(null);

  return (
    <div className="flex flex-col gap-1.5">
      <span id={`${id}-label`} className="text-sm font-bold">
        {label}
      </span>
      <label className="flex min-h-24 cursor-pointer flex-col items-center justify-center gap-1 rounded-xl border border-dashed border-line-strong bg-surface-2 p-4 text-center text-sm focus-within:outline-3 focus-within:outline-accent">
        <input
          type="file"
          name={name}
          accept={accept}
          aria-labelledby={`${id}-label ${id}-file`}
          aria-describedby={hint ? `${id}-hint` : undefined}
          className="sr-only"
          onChange={(event) => {
            const file = event.target.files?.[0] ?? null;
            setFileName(file?.name ?? null);
            onSelect?.(file);
          }}
        />
        <Icon name="upload" size={20} />
        <span id={`${id}-file`} className="font-bold break-all">
          {fileName ?? t("chooseFile")}
        </span>
        {hint && (
          <span id={`${id}-hint`} className="text-[13px] text-muted">
            {hint}
          </span>
        )}
      </label>
    </div>
  );
}
