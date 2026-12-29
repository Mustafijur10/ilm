"use client";

import { useState, type ComponentProps, type ReactNode } from "react";
import { Button } from "@/components/ui/button";
import { Dialog } from "@/components/ui/dialog";
import { Notice } from "./auth/parts";
import { useSave } from "./use-save";
import { formValues } from "./use-submit";

type ButtonProps = Pick<ComponentProps<typeof Button>, "variant" | "size" | "className">;

/** A button that opens a short form, sends it, and closes when it worked. */
export function ActionDialog({
  label,
  name,
  title = label,
  submitLabel = label,
  danger = false,
  send,
  children,
  ...button
}: ButtonProps & {
  label: string;
  /** For screen readers, when several buttons on a page have the same label. */
  name?: string;
  title?: string;
  submitLabel?: string;
  danger?: boolean;
  send: (values: Record<string, string>) => Promise<unknown>;
  children?: ReactNode | ((fields: Record<string, string | undefined>) => ReactNode);
}) {
  const { save, ready, pending, error, fields } = useSave();
  const [open, setOpen] = useState(false);
  return (
    <>
      <Button {...button} aria-label={name} disabled={!ready} onClick={() => setOpen(true)}>
        {label}
      </Button>
      <Dialog open={open} title={title} onClose={() => setOpen(false)}>
        {open && (
          <form
            method="post"
            noValidate
            className="flex flex-col gap-4 text-left whitespace-normal"
            onSubmit={(event) => {
              event.preventDefault();
              const values = formValues(event.currentTarget);
              save(() => send(values)).then((done) => done && setOpen(false));
            }}
          >
            {error && <Notice tone="error">{error}</Notice>}
            {typeof children === "function" ? children(fields) : children}
            <Button type="submit" variant={danger ? "danger" : "primary"} loading={pending}>
              {submitLabel}
            </Button>
          </form>
        )}
      </Dialog>
    </>
  );
}

/** A button that does something at once and shows what went wrong. */
export function ActionButton({
  send,
  children,
  name,
  ...button
}: ButtonProps & { send: () => Promise<unknown>; children: ReactNode; name?: string }) {
  const { save, ready, pending, error } = useSave();
  return (
    <span className="inline-flex flex-col gap-2">
      <Button {...button} aria-label={name} loading={pending} disabled={!ready} onClick={() => save(send)}>
        {children}
      </Button>
      {error && <Notice tone="error">{error}</Notice>}
    </span>
  );
}
