import { useLocale, useTranslations } from "next-intl";
import { Badge, Card, type Tone } from "@/components/ui/display";
import { Link } from "@/i18n/navigation";
import { formatNumber } from "@/lib/format";
import type { Profile, StepId, VerificationStatus } from "./types";

export const STATUS_TONES: Record<VerificationStatus, Tone> = {
  draft: "neutral",
  submitted: "info",
  approved: "success",
  reupload: "warning",
  rejected: "danger",
};

const STEPS: [StepId, string][] = [
  ["basic", "/teacher/profile#basics"],
  ["subjects", "/teacher/profile#subjects"],
  ["schedule", "/teacher/profile#schedule"],
  ["identity", "/teacher/verification#level-2"],
  ["education", "/teacher/verification#level-3"],
];

/** How complete the profile is, and what comes next. */
export function ProfileSteps({ profile }: { profile: Profile }) {
  const t = useTranslations("profile");
  const locale = useLocale();
  const percent = profile.completion_percent;
  return (
    <Card>
      <div className="flex items-center justify-between gap-3">
        <h2 className="text-[17px] font-extrabold">{t("completion")}</h2>
        <span className="font-extrabold text-primary">{formatNumber(percent, locale)}%</span>
      </div>
      <progress
        max={100}
        value={percent}
        aria-label={t("completion")}
        className="mt-2 h-2 w-full overflow-hidden rounded-full bg-surface-2 [&::-moz-progress-bar]:bg-primary [&::-webkit-progress-bar]:bg-surface-2 [&::-webkit-progress-value]:rounded-full [&::-webkit-progress-value]:bg-primary"
      />
      <ol className="mt-3 divide-y divide-line text-sm">
        {STEPS.map(([step, href]) => (
          <li key={step} className="flex items-center justify-between gap-3 py-2.5">
            <Link href={href} className="font-semibold hover:underline">
              {t(`steps.${step}`)}
            </Link>
            <Badge tone={profile.steps[step] ? "success" : "neutral"}>
              {t(profile.steps[step] ? "done" : "toDo")}
            </Badge>
          </li>
        ))}
      </ol>
    </Card>
  );
}
