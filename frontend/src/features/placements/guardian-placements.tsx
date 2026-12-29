import { getLocale, getTranslations } from "next-intl/server";
import { ButtonLink } from "@/components/ui/button";
import { Card, EmptyState } from "@/components/ui/display";
import { TextLink } from "@/features/auth/parts";
import { Link } from "@/i18n/navigation";
import { apiAsVisitor } from "@/lib/auth";
import { formatMoney } from "@/lib/format";
import { EndPlacement, SalaryPaid, WriteReview } from "./actions";
import { PlacementBadge, Stars, useDay } from "./parts";
import type { GuardianPlacement } from "./types";

function Day({ value }: { value: string }) {
  return useDay()(value);
}

export async function GuardianPlacements() {
  const [t, shell, locale, answer] = await Promise.all([
    getTranslations("placements"),
    getTranslations("shell"),
    getLocale(),
    apiAsVisitor<{ data: GuardianPlacement[] }>("/guardian/placements"),
  ]);
  const list = answer?.data ?? [];
  if (!list.length) {
    return (
      <EmptyState
        title={t("none")}
        text={t("noneGuardian")}
        action={<ButtonLink href="/guardian">{shell("myRequirements")}</ButtonLink>}
      />
    );
  }
  return (
    <div className="flex flex-col gap-4">
      {list.map((item) => (
        <Card key={item.id} className="flex flex-col gap-3.5">
          <div className="flex flex-wrap items-center gap-2">
            <span className="text-[13px] font-bold text-muted">{item.reference}</span>
            <PlacementBadge status={item.status} />
          </div>
          <div>
            <h2 className="font-extrabold">
              <Link href={`/tutor/${item.tutor.slug}`} className="hover:underline">
                {item.tutor.name}
              </Link>
            </h2>
            <p className="text-sm">
              {[item.title, item.area].filter(Boolean).join(" · ")} · {formatMoney(item.salary_minor, "BDT", locale)}
            </p>
            <p className="text-[13px] text-muted">
              {t("firstDay")}: <Day value={item.starts_on} />
              {item.first_salary_on && (
                <>
                  {" "}
                  · {t("firstSalary")}: <Day value={item.first_salary_on} />
                </>
              )}
              {item.ended_on && (
                <>
                  {" "}
                  · {t("lastDay")}: <Day value={item.ended_on} />
                </>
              )}
            </p>
          </div>
          {item.status === "proposed" && <p className="text-sm">{t("waitsForTutor")}</p>}
          {item.review && (
            <p className="text-sm">
              <Stars rating={item.review.rating} /> {item.review.comment}
            </p>
          )}
          <div className="flex flex-wrap items-center gap-2">
            {item.can_review && <WriteReview item={item} />}
            {item.status === "active" && (
              <>
                {!item.first_salary_on && item.day >= 0 && <SalaryPaid item={item} who="guardian" />}
                <EndPlacement item={item} who="guardian" canReplace={item.can_replace} />
              </>
            )}
            {(item.status === "proposed" || item.status === "declined") && (
              <ButtonLink href={`/guardian/requirements/${item.requirement}`} variant="outline" size="sm">
                {t("openRequirement")}
              </ButtonLink>
            )}
            <TextLink href={`/report?person=placement:${item.id}`} className="text-[13px] text-muted">
              {t("report")}
            </TextLink>
          </div>
        </Card>
      ))}
    </div>
  );
}
