"use client";

import { useId, type ComponentProps, type ReactNode } from "react";
import { cn } from "@/lib/cn";

const CONTROL =
  "min-h-12 w-full rounded-xl border border-line-strong bg-surface px-3.5 text-[15px] text-ink placeholder:text-muted aria-invalid:border-danger disabled:opacity-60";

type FieldText = { label: string; hint?: ReactNode; error?: string };

/** Connects a control to its label, hint and error for screen readers. */
function useField({ hint, error }: Pick<FieldText, "hint" | "error">) {
  const id = useId();
  const describedBy = error ? `${id}-error` : hint ? `${id}-hint` : undefined;
  return {
    id,
    control: {
      id,
      "aria-invalid": error ? true : undefined,
      "aria-describedby": describedBy,
    },
  };
}

function FieldFrame({
  id,
  label,
  hint,
  error,
  children,
}: FieldText & { id: string; children: ReactNode }) {
  return (
    <div className="flex flex-col gap-1.5">
      <label htmlFor={id} className="text-sm font-bold">
        {label}
      </label>
      {children}
      {error ? (
        <p id={`${id}-error`} className="text-[13px] font-semibold text-danger">
          {error}
        </p>
      ) : (
        hint && (
          <p id={`${id}-hint`} className="text-[13px] text-muted">
            {hint}
          </p>
        )
      )}
    </div>
  );
}

/** Text, phone, email, password, number and date inputs. */
export function TextField({
  label,
  hint,
  error,
  className,
  ...props
}: FieldText & Omit<ComponentProps<"input">, "id">) {
  const { id, control } = useField({ hint, error });
  return (
    <FieldFrame id={id} label={label} hint={hint} error={error}>
      <input className={cn(CONTROL, className)} {...props} {...control} />
    </FieldFrame>
  );
}

export function TextArea({
  label,
  hint,
  error,
  className,
  ...props
}: FieldText & Omit<ComponentProps<"textarea">, "id">) {
  const { id, control } = useField({ hint, error });
  return (
    <FieldFrame id={id} label={label} hint={hint} error={error}>
      <textarea
        rows={4}
        className={cn(CONTROL, "py-3", className)}
        {...props}
        {...control}
      />
    </FieldFrame>
  );
}

export function SelectField({
  label,
  hint,
  error,
  className,
  children,
  ...props
}: FieldText & Omit<ComponentProps<"select">, "id">) {
  const { id, control } = useField({ hint, error });
  return (
    <FieldFrame id={id} label={label} hint={hint} error={error}>
      <select className={cn(CONTROL, className)} {...props} {...control}>
        {children}
      </select>
    </FieldFrame>
  );
}

/** `type="radio"` turns this and Chip into one choice out of a few. */
type ChoiceProps = { type?: "checkbox" | "radio" } & Omit<ComponentProps<"input">, "type">;

export function Checkbox({
  label,
  className,
  type = "checkbox",
  ...props
}: { label: ReactNode } & ChoiceProps) {
  return (
    <label
      className={cn("flex min-h-11 items-center gap-3 text-sm", className)}
    >
      <input type={type} className="size-5 flex-none accent-primary" {...props} />
      <span>{label}</span>
    </label>
  );
}

/** An on/off switch. The label can be hidden where a table heading explains it. */
export function Switch({
  label,
  note,
  hideLabel = false,
  className,
  ...props
}: { label: string; note?: string; hideLabel?: boolean } & Omit<
  ComponentProps<"input">,
  "type" | "id"
>) {
  const id = useId();
  return (
    <div className={cn("flex min-h-11 items-center justify-between gap-4", className)}>
      <div className={hideLabel ? "sr-only" : undefined}>
        <label htmlFor={id} className="text-sm font-bold">
          {label}
        </label>
        {note && (
          <p id={`${id}-note`} className="text-[13px] text-muted">
            {note}
          </p>
        )}
      </div>
      <input
        id={id}
        type="checkbox"
        role="switch"
        aria-describedby={note ? `${id}-note` : undefined}
        className="relative h-[26px] w-11 flex-none cursor-pointer appearance-none rounded-full bg-line-strong transition before:absolute before:top-[3px] before:left-[3px] before:size-5 before:rounded-full before:bg-white before:transition-transform checked:bg-primary checked:before:translate-x-[18px] disabled:cursor-not-allowed disabled:opacity-50"
        {...props}
      />
    </div>
  );
}

/** One choice out of many, shown as a pill. */
export function Chip({
  label,
  type = "checkbox",
  ...props
}: { label: string } & ChoiceProps) {
  return (
    <label className="inline-flex min-h-10 cursor-pointer items-center rounded-full border border-line-strong bg-surface px-3.5 text-sm font-semibold has-checked:border-primary has-checked:bg-primary has-checked:text-on-primary has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-accent has-disabled:cursor-not-allowed has-disabled:opacity-50">
      <input type={type} className="sr-only" {...props} />
      {label}
    </label>
  );
}
