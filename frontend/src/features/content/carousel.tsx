"use client";

import { useEffect, useId, useState, useSyncExternalStore, type ReactNode } from "react";
import { useLocale, useTranslations } from "next-intl";
import { Icon } from "@/components/ui/icon";
import { cn } from "@/lib/cn";
import type { Carousel as Settings } from "@/lib/content";
import { formatNumber } from "@/lib/format";

export type Slide = { id: number; name: string; content: ReactNode };

const ROUND =
  "flex size-11 items-center justify-center rounded-full border border-white/45 bg-white/10 text-white hover:bg-white/20";

const REDUCED = "(prefers-reduced-motion: reduce)";

function onMotionChange(changed: () => void) {
  const query = window.matchMedia(REDUCED);
  query.addEventListener("change", changed);
  return () => query.removeEventListener("change", changed);
}

/** All slides lie on top of each other, so the height never jumps. */
export function Carousel({ slides, settings }: { slides: Slide[]; settings: Settings }) {
  const t = useTranslations("carousel");
  const locale = useLocale();
  const id = useId();
  const [current, setCurrent] = useState(0);
  const [chosen, setPlaying] = useState<boolean>();
  const [resting, setResting] = useState(false);
  const many = slides.length > 1;
  const go = (to: number) => setCurrent((to + slides.length) % slides.length);

  // People who asked for less movement change the slides themselves.
  const reduced = useSyncExternalStore(
    onMotionChange,
    () => window.matchMedia(REDUCED).matches,
    () => false,
  );
  const playing = chosen ?? (settings.autoplay && !reduced);

  useEffect(() => {
    if (!playing || resting || !many) return;
    const timer = setTimeout(
      () => setCurrent((current + 1) % slides.length),
      settings.seconds * 1000,
    );
    return () => clearTimeout(timer);
  }, [current, playing, resting, many, slides.length, settings.seconds]);

  return (
    <section
      aria-roledescription="carousel"
      aria-label={t("label")}
      className="relative overflow-hidden bg-brand-dark"
      onMouseEnter={() => settings.pause_on_hover && setResting(true)}
      onMouseLeave={() => setResting(false)}
      // Somebody who fills in the form on a slide keeps that slide.
      onFocus={() => setResting(true)}
      onBlur={() => setResting(false)}
    >
      <div id={id} className="grid" aria-live={playing ? "off" : "polite"}>
        {slides.map((slide, index) => (
          <div
            key={slide.id}
            role="group"
            aria-roledescription="slide"
            aria-label={t("slide", { n: index + 1, total: slides.length })}
            inert={index !== current}
            className={cn(
              "[grid-area:1/1] transition-opacity duration-500",
              index === current ? "opacity-100" : "invisible opacity-0",
            )}
          >
            {slide.content}
          </div>
        ))}
      </div>
      {many && (
        <div className="absolute inset-x-0 bottom-5 z-10 sm:bottom-7">
          <div className="page-width flex items-center gap-3">
            {settings.arrows && (
              <button
                type="button"
                aria-label={t("previous")}
                aria-controls={id}
                onClick={() => go(current - 1)}
                className={ROUND}
              >
                <span aria-hidden="true">←</span>
              </button>
            )}
            {settings.dots && (
              <div className="flex items-center">
                {slides.map((slide, index) => (
                  <button
                    key={slide.id}
                    type="button"
                    aria-label={t("goTo", { n: index + 1, name: slide.name })}
                    aria-current={index === current ? "true" : undefined}
                    onClick={() => go(index)}
                    className="flex h-11 items-center px-1.5"
                  >
                    <span
                      className={cn(
                        "h-2.5 rounded-full transition-all",
                        index === current ? "w-7 bg-brand-amber" : "w-2.5 bg-white/50",
                      )}
                    />
                  </button>
                ))}
              </div>
            )}
            {settings.arrows && (
              <button
                type="button"
                aria-label={t("next")}
                aria-controls={id}
                onClick={() => go(current + 1)}
                className={ROUND}
              >
                <span aria-hidden="true">→</span>
              </button>
            )}
            {settings.autoplay && (
              <button
                type="button"
                aria-label={t(playing ? "pause" : "play")}
                onClick={() => setPlaying(!playing)}
                className={ROUND}
              >
                <Icon name={playing ? "pause" : "play"} size={16} />
              </button>
            )}
            <span aria-hidden="true" className="ml-auto text-[13px] font-bold text-white">
              {formatNumber(current + 1, locale)} / {formatNumber(slides.length, locale)}
            </span>
          </div>
        </div>
      )}
    </section>
  );
}
