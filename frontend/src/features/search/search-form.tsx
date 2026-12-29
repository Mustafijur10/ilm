"use client";

import { useEffect, useId, useRef, useState, useTransition, type ReactNode } from "react";
import { useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { Link, useRouter } from "@/i18n/navigation";
import { cn } from "@/lib/cn";
import { cleanQuery, searchHref } from "./query";

type Props = {
  /** The filters in the address, including the area. */
  current: string;
  title: ReactNode;
  main: ReactNode;
  filters: ReactNode;
  children: ReactNode;
};

/** Ticks and choices search at once; typed text waits for Enter or the button. */
export function SearchForm({ current, title, main, filters, children }: Props) {
  const t = useTranslations("search");
  const router = useRouter();
  const form = useRef<HTMLFormElement>(null);
  const panel = useId();
  const [open, setOpen] = useState(false);
  const [pending, start] = useTransition();

  // "Back" and "Clear all" change the address without touching the form.
  // The first time, the fields are right already, or hold what was just typed.
  const shown = useRef(current);
  useEffect(() => {
    if (shown.current === current) return;
    shown.current = current;
    const values = new URLSearchParams(current);
    for (const field of form.current?.elements ?? []) {
      if (field instanceof HTMLInputElement && ["checkbox", "radio"].includes(field.type)) {
        field.checked = field.value
          ? values.getAll(field.name).includes(field.value)
          : !values.has(field.name);
      } else if (field instanceof HTMLInputElement || field instanceof HTMLSelectElement) {
        if (field !== document.activeElement) field.value = values.get(field.name) ?? "";
      }
    }
  }, [current]);

  function search() {
    const data = new FormData(form.current!);
    const names = [...new Set(data.keys())];
    const query = cleanQuery(
      Object.fromEntries(names.map((name) => [name, data.getAll(name).map(String)])),
    );
    const area = String(data.get("area") ?? "");
    // The parts belong to the area that was chosen before.
    if (area !== (new URLSearchParams(current).get("area") ?? "")) query.delete("part");
    start(() => router.push(searchHref(area, query), { scroll: false }));
  }

  return (
    <form
      ref={form}
      action="/tutors"
      aria-label={t("form")}
      onSubmit={(event) => {
        event.preventDefault();
        search();
      }}
      onChange={(event) => {
        const field = event.target as unknown as HTMLInputElement;
        if (["checkbox", "radio", "select-one"].includes(field.type)) search();
      }}
    >
      <div className="border-b border-line bg-surface">
        <div className="page-width flex flex-col gap-5 pt-8 pb-7">
          {title}
          <div className="grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_auto]">
            {main}
            <Button type="submit" loading={pending} className="min-h-12">
              {t("search")}
            </Button>
          </div>
        </div>
      </div>
      <div className="page-width grid items-start gap-7 py-8 pb-16 lg:grid-cols-[280px_minmax(0,1fr)]">
        <div>
          <Button
            variant="outline"
            aria-expanded={open}
            aria-controls={panel}
            onClick={() => setOpen(!open)}
            className="w-full lg:hidden"
          >
            {t(open ? "hideFilters" : "showFilters")}
          </Button>
          <div
            id={panel}
            className={cn(
              "mt-3 flex-col gap-6 rounded-[20px] border border-line bg-surface p-5 lg:mt-0 lg:flex",
              open ? "flex" : "hidden",
            )}
          >
            <div className="flex items-center justify-between">
              <h2 className="text-[17px] font-extrabold">{t("filters")}</h2>
              <Link href="/tutors" className="text-[13px] font-bold text-primary-ink">
                {t("clear")}
              </Link>
            </div>
            {filters}
          </div>
        </div>
        <div aria-busy={pending} className={cn("min-w-0", pending && "opacity-60")}>
          {children}
        </div>
      </div>
    </form>
  );
}
