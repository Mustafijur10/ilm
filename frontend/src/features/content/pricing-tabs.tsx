"use client";

import { useEffect, useState, type KeyboardEvent, type ReactNode } from "react";
import { cn } from "@/lib/cn";

export type PricingTab = { id: string; label: string; content: ReactNode };

/** Each tab has its own address, for example /pricing#tutors. */
export function PricingTabs({
  label,
  tabs,
  children,
}: {
  label: string;
  tabs: PricingTab[];
  children: ReactNode;
}) {
  const [active, setActive] = useState(tabs[0].id);

  useEffect(() => {
    const follow = () => {
      const tab = tabs.find(({ id }) => `#${id}` === window.location.hash);
      if (tab) setActive(tab.id);
    };
    follow();
    window.addEventListener("hashchange", follow);
    return () => window.removeEventListener("hashchange", follow);
  }, [tabs]);

  function choose(id: string) {
    setActive(id);
    window.history.replaceState(window.history.state, "", `#${id}`);
  }

  function onKeyDown(event: KeyboardEvent, index: number) {
    const step = { ArrowRight: 1, ArrowLeft: -1 }[event.key];
    if (!step) return;
    event.preventDefault();
    const next = tabs[(index + step + tabs.length) % tabs.length];
    choose(next.id);
    document.getElementById(`${next.id}-tab`)?.focus();
  }

  return (
    <>
      <section className="bg-brand-dark bg-[radial-gradient(circle_at_85%_10%,#145a53_0,transparent_45%)] text-white">
        <div className="page-width flex flex-col items-center gap-4 pt-14 pb-28 text-center sm:pt-[72px]">
          {children}
          <div
            role="tablist"
            aria-label={label}
            className="mt-2 flex flex-wrap justify-center gap-1.5 rounded-2xl bg-[#123a37] p-1.5"
          >
            {tabs.map((tab, index) => {
              const selected = tab.id === active;
              return (
                <button
                  key={tab.id}
                  id={`${tab.id}-tab`}
                  type="button"
                  role="tab"
                  aria-selected={selected}
                  aria-controls={tab.id}
                  tabIndex={selected ? 0 : -1}
                  onClick={() => choose(tab.id)}
                  onKeyDown={(event) => onKeyDown(event, index)}
                  className={cn(
                    "min-h-11 rounded-xl px-5 text-[15px] font-extrabold",
                    selected ? "bg-brand-amber text-brand-dark" : "text-[#d4e2df]",
                  )}
                >
                  {tab.label}
                </button>
              );
            })}
          </div>
        </div>
      </section>
      <div className="page-width -mt-[72px]">
        {tabs.map((tab) => (
          <div
            key={tab.id}
            id={tab.id}
            role="tabpanel"
            aria-labelledby={`${tab.id}-tab`}
            hidden={tab.id !== active}
            className="scroll-mt-[340px]"
          >
            {tab.content}
          </div>
        ))}
      </div>
    </>
  );
}
