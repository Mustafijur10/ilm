import { cn } from "@/lib/cn";

/** The book symbol and wordmark used in the design's header. */
export function Logo({
  subtitle,
  onDark = false,
  size = 40,
}: {
  subtitle?: string;
  onDark?: boolean;
  size?: number;
}) {
  return (
    <span className="flex items-center gap-2.5">
      <svg width={size} height={size} viewBox="0 0 48 48" aria-hidden="true">
        <rect width="48" height="48" rx="12" fill="#0F766E" />
        <circle cx="24" cy="11" r="4" fill="#F5A524" />
        <path
          d="M7 18.5C13 15.5 19 16 22.5 19V38.5C19 36 13 35.5 7 38Z"
          fill="#fff"
        />
        <path
          d="M41 18.5C35 15.5 29 16 25.5 19V38.5C29 36 35 35.5 41 38Z"
          fill="#fff"
        />
      </svg>
      <span className="flex flex-col gap-1">
        <span
          className={cn(
            "font-logo text-[22px] leading-none font-bold tracking-[-0.03em]",
            onDark ? "text-white" : "text-ink",
          )}
        >
          <span
            className={cn(
              "relative inline-block",
              onDark ? "text-brand-mint" : "text-primary",
            )}
          >
            I
            <span
              aria-hidden="true"
              className="absolute top-[-0.1em] left-1/2 -ml-[0.1em] size-[0.2em] rounded-full bg-brand-amber"
            />
          </span>
          LM
        </span>
        {subtitle && (
          <span
            className={cn(
              "text-[11px] leading-tight font-semibold",
              onDark ? "text-brand-mint" : "text-muted",
            )}
          >
            {subtitle}
          </span>
        )}
      </span>
    </span>
  );
}
