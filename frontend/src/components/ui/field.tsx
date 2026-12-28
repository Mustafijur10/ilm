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

export function Checkbox({
  label,
  className,
  ...props
}: { label: ReactNode } & Omit<ComponentProps<"input">, "type">) {
  return (
    <label
      className={cn("flex min-h-11 items-center gap-3 text-sm", className)}
    >
      <input type="checkbox" className="size-5 flex-none accent-primary" {...props} />
      <span>{label}</span>
    </label>
  );
}
