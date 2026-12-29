"use client";

import { useSyncExternalStore } from "react";
import { useTranslations } from "next-intl";
import { ButtonLink } from "@/components/ui/button";
import { readDraft } from "./draft";

const never = () => () => {};

/** Reminds people who registered in the middle of posting. */
export function DraftNotice() {
  const t = useTranslations("requirement.draft");
  const waiting = useSyncExternalStore(
    never,
    () => readDraft()?.step === 4,
    () => false,
  );
  if (!waiting) return null;
  return (
    <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-accent-soft p-4 text-sm text-accent-ink">
      <b>{t("text")}</b>
      <ButtonLink href="/post-requirement" size="sm">
        {t("finish")}
      </ButtonLink>
    </div>
  );
}
