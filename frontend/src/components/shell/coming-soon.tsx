import { useTranslations } from "next-intl";
import { EmptyState } from "@/components/ui/display";
import type { Area } from "@/lib/session";
import { GatedShell } from "./gated-shell";

/** Overview pages until their own step fills them. */
export function ComingSoon({ area }: { area: Area }) {
  const t = useTranslations("shell");
  return (
    <GatedShell area={area} section={t(area)} title={t("overview")}>
      <EmptyState title={t("soonTitle")} text={t("soonText")} />
    </GatedShell>
  );
}
