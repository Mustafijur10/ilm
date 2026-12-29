"use client";

import { useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { Notice } from "./auth/parts";
import type { useSave } from "./use-save";

type State = Pick<
  ReturnType<typeof useSave>,
  "saved" | "pending" | "ready" | "error" | "fields"
>;

/** `summary` also lists field mistakes, for forms that cannot show them in place. */
export function SaveBar({
  state,
  label,
  summary = false,
}: {
  state: State;
  label?: string;
  summary?: boolean;
}) {
  const t = useTranslations("ui");
  const problem = state.error ?? (summary ? Object.values(state.fields)[0] : undefined);
  return (
    <div className="flex flex-col gap-3">
      {problem && <Notice tone="error">{problem}</Notice>}
      <div className="flex flex-wrap items-center gap-3">
        <Button type="submit" loading={state.pending} disabled={!state.ready}>
          {label ?? t("save")}
        </Button>
        <span role="status" className="text-sm font-bold text-success-ink">
          {state.saved && t("saved")}
        </span>
      </div>
    </div>
  );
}
