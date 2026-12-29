"use client";

import { useEffect, useRef, useState, type KeyboardEvent } from "react";
import { useTranslations } from "next-intl";
import { Icon } from "@/components/ui/icon";
import { Link } from "@/i18n/navigation";
import { apiGet } from "@/lib/api-client";

type Hit = { title: string; text: string | null; path: string };
const GROUPS = ["tutors", "requirements", "placements", "orders", "students", "classrooms", "consultants", "reports"] as const;
type Found = Partial<Record<(typeof GROUPS)[number], Hit[]>>;

/** Finds people and references from every admin page. Ctrl K jumps here. */
export function AdminSearch() {
  const t = useTranslations("shell");
  const box = useRef<HTMLDivElement>(null);
  const field = useRef<HTMLInputElement>(null);
  const waiting = useRef<{ timer?: number; stop?: AbortController }>({});
  const [found, setFound] = useState<Found | null>(null);
  const [open, setOpen] = useState(false);

  useEffect(() => {
    const onKey = (event: globalThis.KeyboardEvent) => {
      if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === "k") {
        event.preventDefault();
        field.current?.focus();
        field.current?.select();
      }
    };
    const { current } = waiting;
    window.addEventListener("keydown", onKey);
    return () => {
      window.removeEventListener("keydown", onKey);
      window.clearTimeout(current.timer);
      current.stop?.abort();
      // A page that is only hidden must not come back with an open list.
      setOpen(false);
    };
  }, []);

  function look(text: string) {
    window.clearTimeout(waiting.current.timer);
    waiting.current.stop?.abort();
    const query = text.trim();
    if (query.length < 2) {
      setFound(null);
      return;
    }
    const stop = new AbortController();
    waiting.current.stop = stop;
    waiting.current.timer = window.setTimeout(async () => {
      const answer = await apiGet<{ data: Found }>(`/admin/search?q=${encodeURIComponent(query.slice(0, 60))}`, stop.signal);
      if (!stop.signal.aborted) setFound(answer?.data ?? {});
    }, 250);
  }

  /** The arrows move between the field and the results. */
  function onKeyDown(event: KeyboardEvent) {
    if (event.key === "Escape") {
      setOpen(false);
      field.current?.focus();
      return;
    }
    const links = [...(box.current?.querySelectorAll<HTMLAnchorElement>("a") ?? [])];
    if (event.key === "Enter" && event.target === field.current) {
      event.preventDefault();
      links[0]?.click();
      return;
    }
    if (event.key !== "ArrowDown" && event.key !== "ArrowUp") return;
    event.preventDefault();
    const next = links.indexOf(document.activeElement as HTMLAnchorElement) + (event.key === "ArrowDown" ? 1 : -1);
    if (next < 0) field.current?.focus();
    else links[next]?.focus();
  }

  const groups = GROUPS.filter((group) => found?.[group]?.length);
  const shown = open && found !== null;

  return (
    <div
      ref={box}
      onKeyDown={onKeyDown}
      onFocus={() => setOpen(true)}
      onBlur={(event) => !event.currentTarget.contains(event.relatedTarget) && setOpen(false)}
      className="relative order-last w-full md:order-none md:w-auto md:flex-[0_1_340px]"
    >
      <label className="flex min-h-11 items-center gap-2 rounded-xl border border-line bg-surface-2 px-3.5 text-muted has-focus-visible:outline-3 has-focus-visible:outline-accent">
        <Icon name="search" size={16} />
        <span className="sr-only">{t("search")}</span>
        <input
          ref={field}
          type="search"
          autoComplete="off"
          placeholder={t("searchHint")}
          onChange={(event) => look(event.target.value)}
          className="w-full min-w-0 bg-transparent text-sm text-ink outline-none placeholder:text-muted"
        />
        <kbd className="hidden rounded-md border border-line px-1.5 py-0.5 font-sans text-[11px] font-bold whitespace-nowrap md:block">
          Ctrl K
        </kbd>
      </label>
      <p role="status" className="sr-only">
        {shown && t("found", { count: groups.reduce((sum, group) => sum + found[group]!.length, 0) })}
      </p>
      {shown && (
        <div
          tabIndex={-1}
          className="absolute inset-x-0 top-full z-20 mt-1.5 max-h-[70vh] overflow-y-auto rounded-xl border border-line bg-surface p-2 shadow-lg md:left-auto md:w-[360px]"
        >
          {groups.length === 0 && <p className="p-2.5 text-sm text-muted">{t("nothingFound")}</p>}
          {groups.map((group) => (
            <section key={group} aria-label={t(`searchGroups.${group}`)}>
              <h2 className="px-2.5 pt-2 pb-1 text-xs font-bold text-muted">{t(`searchGroups.${group}`)}</h2>
              <ul>
                {found[group]!.map((hit) => (
                  <li key={hit.path}>
                    <Link
                      href={hit.path}
                      onClick={() => setOpen(false)}
                      className="block rounded-lg px-2.5 py-2 text-sm hover:bg-surface-2 focus:bg-surface-2"
                    >
                      <b className="block">{hit.title}</b>
                      {hit.text && <span className="text-[13px] text-muted">{hit.text}</span>}
                    </Link>
                  </li>
                ))}
              </ul>
            </section>
          ))}
        </div>
      )}
    </div>
  );
}
