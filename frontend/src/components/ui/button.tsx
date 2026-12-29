import type { ComponentProps } from "react";
import { Link } from "@/i18n/navigation";
import { cn } from "@/lib/cn";

const VARIANTS = {
  primary: "bg-primary text-on-primary hover:opacity-90",
  accent: "bg-accent text-brand-dark hover:opacity-90",
  outline: "border border-line-strong bg-surface text-ink hover:bg-surface-2",
  ghost: "text-ink hover:bg-surface-2",
  danger: "bg-danger-soft text-danger-ink hover:opacity-90",
  // For coloured banners that look the same in the dark theme.
  brand: "bg-brand text-white hover:opacity-90",
  dark: "bg-brand-dark text-white hover:opacity-90",
  white: "border border-black/10 bg-white text-brand-dark hover:opacity-90",
  glass: "border border-white/45 bg-white/5 text-white hover:bg-white/10",
};

const SIZES = {
  sm: "min-h-9 rounded-lg px-3.5 text-[13px]",
  md: "min-h-11 rounded-xl px-[18px] text-[15px]",
  lg: "min-h-[52px] rounded-[14px] px-6 text-base",
};

type Style = { variant?: keyof typeof VARIANTS; size?: keyof typeof SIZES };

export function buttonClass({ variant = "primary", size = "md" }: Style = {}) {
  return cn(
    "inline-flex items-center justify-center gap-2 font-bold no-underline transition disabled:cursor-not-allowed disabled:opacity-50",
    VARIANTS[variant],
    SIZES[size],
  );
}

type ButtonProps = ComponentProps<"button"> & Style & { loading?: boolean };

export function Button({
  variant,
  size,
  loading = false,
  className,
  disabled,
  type = "button",
  children,
  ...props
}: ButtonProps) {
  return (
    <button
      type={type}
      disabled={disabled || loading}
      aria-busy={loading || undefined}
      className={cn(buttonClass({ variant, size }), className)}
      {...props}
    >
      {loading && (
        <span
          aria-hidden="true"
          className="size-4 animate-spin rounded-full border-2 border-current border-t-transparent"
        />
      )}
      {children}
    </button>
  );
}

export function ButtonLink({
  variant,
  size,
  className,
  ...props
}: ComponentProps<typeof Link> & Style) {
  return (
    <Link className={cn(buttonClass({ variant, size }), className)} {...props} />
  );
}
