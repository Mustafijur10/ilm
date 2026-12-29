import type { ReactNode } from "react";
import { ButtonLink } from "@/components/ui/button";
import { cn } from "@/lib/cn";

/** The small line above a heading. */
export function Eyebrow({ onDark = false, children }: { onDark?: boolean; children: ReactNode }) {
  return (
    <p
      className={cn(
        "flex items-center gap-2.5 text-[13px] font-extrabold tracking-[0.08em] uppercase",
        onDark ? "text-brand-mint" : "text-primary",
      )}
    >
      <span aria-hidden="true" className="h-0.5 w-7 bg-current" />
      {children}
    </p>
  );
}

export function SectionTitle({ className, children }: { className?: string; children: ReactNode }) {
  return (
    <h2
      className={cn(
        "text-[28px] leading-[1.15] font-extrabold tracking-[-0.02em] sm:text-[38px]",
        className,
      )}
    >
      {children}
    </h2>
  );
}

export type Fact = { value: string; label: string };

export function Facts({ items, joined = false }: { items: Fact[]; joined?: boolean }) {
  return (
    <ul
      className={cn(
        "grid grid-cols-2 lg:grid-cols-4",
        joined
          ? "gap-px overflow-hidden rounded-3xl border border-line bg-line shadow-[0_20px_50px_rgba(11,40,38,0.1)]"
          : "gap-3 sm:gap-4",
      )}
    >
      {items.map(({ value, label }) => (
        <li
          key={label}
          className={cn("bg-surface p-5 sm:p-6", !joined && "rounded-2xl border border-line")}
        >
          <p className="text-2xl font-extrabold text-primary sm:text-[30px]">{value}</p>
          <p className="mt-1 text-sm text-muted">{label}</p>
        </li>
      ))}
    </ul>
  );
}

/** The coloured box with a heading and buttons that closes a page. */
export function CallToAction({
  title,
  text,
  tone = "amber",
  buttons,
}: {
  title: string;
  text: string | null;
  tone?: "amber" | "brand";
  buttons: { href: string; label: string }[];
}) {
  const amber = tone === "amber";
  return (
    <div
      className={cn(
        "flex flex-wrap items-center justify-between gap-7 rounded-[28px] p-7 sm:p-12",
        amber ? "bg-[#fef3c7] text-brand-dark" : "bg-brand text-white",
      )}
    >
      <div className="min-w-0 flex-[1_1_440px]">
        <SectionTitle className="sm:text-[34px]">{title}</SectionTitle>
        {text && (
          <p className={cn("mt-3 leading-relaxed", amber ? "text-[#5a4a1e]" : "text-[#d4f1ec]")}>
            {text}
          </p>
        )}
      </div>
      <div className="flex flex-wrap gap-3">
        {buttons.map(({ href, label }, index) => (
          <ButtonLink
            key={href}
            href={href}
            size="lg"
            variant={index === 0 ? (amber ? "dark" : "white") : amber ? "white" : "glass"}
          >
            {label}
          </ButtonLink>
        ))}
      </div>
    </div>
  );
}
