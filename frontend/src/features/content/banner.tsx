import type { ReactNode } from "react";
import { ButtonLink } from "@/components/ui/button";
import type { Banner } from "@/lib/content";
import { cn } from "@/lib/cn";

type Look = Pick<
  Banner,
  | "badge"
  | "title"
  | "highlight"
  | "text"
  | "primary_label"
  | "primary_link"
  | "primary_style"
  | "secondary_label"
  | "secondary_link"
  | "overlay"
  | "image_url"
  | "image_mobile_url"
>;

const STYLES = {
  primary: "brand",
  accent: "accent",
  dark: "white",
} as const;

/** One banner with its picture. `aside` is the card with a form beside the text. */
export function BannerView({
  banner,
  size = "page",
  points = [],
  aside,
}: {
  banner: Look;
  size?: "hero" | "page";
  points?: string[];
  aside?: ReactNode;
}) {
  const hero = size === "hero";
  return (
    <div
      className={cn("relative isolate flex h-full overflow-hidden text-white", !hero && "rounded-3xl")}
      style={{
        background: `radial-gradient(circle at 78% 40%, ${banner.overlay}, #0b2826 78%)`,
      }}
    >
      {banner.image_url && (
        <picture>
          {banner.image_mobile_url && (
            <source media="(max-width: 639px)" srcSet={banner.image_mobile_url} />
          )}
          <img
            src={banner.image_url}
            alt=""
            className="absolute inset-0 -z-10 size-full object-cover"
          />
        </picture>
      )}
      {banner.image_url && (
        <div
          aria-hidden="true"
          className="absolute inset-0 -z-10"
          // Keeps white text readable on any picture.
          style={{
            background: `linear-gradient(90deg, ${banner.overlay}f0, ${banner.overlay}c0 50%, ${banner.overlay}80)`,
          }}
        />
      )}
      <div
        className={cn(
          "flex w-full flex-wrap items-center justify-between gap-x-12 gap-y-8",
          hero ? "page-width pt-12 pb-24 sm:min-h-[640px] sm:pb-28" : "p-7 sm:p-10",
        )}
      >
        <div className="flex min-w-0 flex-[1_1_420px] flex-col gap-4 sm:gap-5 lg:max-w-[640px]">
          {banner.badge && (
            <p className="self-start rounded-full border border-white/25 bg-white/15 px-3.5 py-1.5 text-[13px] font-bold">
              {banner.badge}
            </p>
          )}
          <h2
            className={cn(
              "font-extrabold tracking-[-0.03em]",
              hero ? "text-4xl leading-[1.12] sm:text-[52px]" : "text-2xl leading-tight sm:text-3xl",
            )}
          >
            {banner.title}{" "}
            {banner.highlight && (
              <span className={cn("text-brand-amber", hero && "block")}>{banner.highlight}</span>
            )}
          </h2>
          {banner.text && (
            <p className={cn("max-w-[560px] leading-relaxed text-[#e3eeec]", hero && "sm:text-lg")}>
              {banner.text}
            </p>
          )}
          {points.length > 0 && (
            <ul className="flex flex-wrap gap-x-5 gap-y-2 text-sm font-semibold">
              {points.map((point) => (
                <li key={point}>
                  <span aria-hidden="true" className="text-brand-amber">
                    ✓
                  </span>{" "}
                  {point}
                </li>
              ))}
            </ul>
          )}
          <div className="flex flex-wrap gap-3">
            {banner.primary_label && banner.primary_link && (
              <ButtonLink
                href={banner.primary_link}
                size={hero ? "lg" : "md"}
                variant={STYLES[banner.primary_style]}
              >
                {banner.primary_label}
              </ButtonLink>
            )}
            {banner.secondary_label && banner.secondary_link && (
              <ButtonLink
                href={banner.secondary_link}
                size={hero ? "lg" : "md"}
                variant="glass"
              >
                {banner.secondary_label}
              </ButtonLink>
            )}
          </div>
        </div>
        {aside && (
          <div className="flex w-full flex-col gap-3.5 rounded-[22px] bg-surface p-6 text-ink shadow-2xl sm:w-[420px]">
            {aside}
          </div>
        )}
      </div>
    </div>
  );
}
