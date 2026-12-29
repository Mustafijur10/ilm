"use client";

import { useEffect, useId, useRef, type ReactNode } from "react";
import { useTranslations } from "next-intl";
import { Icon } from "./icon";

type DialogProps = {
  open: boolean;
  title: string;
  onClose: () => void;
  children: ReactNode;
};

/** Uses the browser's own dialog, which handles focus and the Escape key. */
export function Dialog({ open, title, onClose, children }: DialogProps) {
  const t = useTranslations("ui");
  const titleId = useId();
  const ref = useRef<HTMLDialogElement>(null);

  useEffect(() => {
    const dialog = ref.current;
    if (open && !dialog?.open) dialog?.showModal();
    if (!open && dialog?.open) dialog.close();
  }, [open]);

  // Next.js keeps left pages in memory. An open dialog there would block the new page.
  useEffect(() => {
    const dialog = ref.current;
    return () => dialog?.close();
  }, []);

  return (
    <dialog
      ref={ref}
      aria-labelledby={titleId}
      onClose={onClose}
      className="m-auto w-[min(520px,calc(100vw-32px))] rounded-[20px] border border-line bg-surface p-6 text-ink backdrop:bg-black/45"
    >
      <div className="mb-4 flex items-center justify-between gap-4">
        <h2 id={titleId} className="text-xl font-extrabold">
          {title}
        </h2>
        <button
          type="button"
          onClick={onClose}
          aria-label={t("close")}
          className="flex size-11 items-center justify-center rounded-xl hover:bg-surface-2"
        >
          <Icon name="close" />
        </button>
      </div>
      {children}
    </dialog>
  );
}
