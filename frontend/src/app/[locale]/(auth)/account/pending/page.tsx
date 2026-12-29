import { redirect } from "next/navigation";
import { getTranslations } from "next-intl/server";
import { Suspense } from "react";
import { ButtonLink } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/display";
import { LogoutButton } from "@/features/auth/logout-button";
import { Heading, Notice } from "@/features/auth/parts";
import { DraftNotice } from "@/features/matching/draft-notice";
import { getCurrentUser } from "@/lib/auth";
import { cn } from "@/lib/cn";
import { pageTitle } from "@/lib/page-title";
import { homePath, isWaiting } from "@/lib/session";
import { getSite } from "@/lib/site";

export const generateMetadata = pageTitle("auth.pending.meta");

const STEPS = ["created", "verified", "review", "active"] as const;

async function Pending() {
  const user = await getCurrentUser();
  if (!user) redirect("/login");
  if (user.status === "active") redirect(homePath(user));

  const t = await getTranslations("auth.pending");
  const reasons = await getTranslations("reviewReasons");
  const { company } = await getSite();
  const waiting = isWaiting(user);
  const tutor = user.role === "tutor";

  return (
    <div className="flex flex-col gap-[18px]">
      <span
        className={cn(
          "flex size-[60px] items-center justify-center rounded-full",
          waiting ? "bg-accent-soft text-accent-ink" : "bg-danger-soft text-danger-ink",
        )}
      >
        <svg
          width="28"
          height="28"
          viewBox="0 0 24 24"
          fill="none"
          stroke="currentColor"
          strokeWidth="2.2"
          strokeLinecap="round"
          aria-hidden="true"
        >
          <circle cx="12" cy="12" r="9" />
          <path d={waiting ? "M12 7v5l3 2" : "M9 9l6 6M15 9l-6 6"} />
        </svg>
      </span>
      <Heading title={t(`${user.status}.title`)} text={t(`${user.status}.text`)} />
      {user.review_reason && (
        <Notice tone="error">{reasons(user.review_reason)}</Notice>
      )}
      {waiting && (
        <ol className="flex flex-col gap-3 text-sm">
          {STEPS.map((step, index) => (
            <li
              key={step}
              className={cn("flex items-center gap-3", index === 3 && "text-muted")}
            >
              <span
                aria-hidden="true"
                className={cn(
                  "flex size-[26px] flex-none items-center justify-center rounded-full text-xs font-extrabold",
                  index < 2 && "bg-primary text-on-primary",
                  index === 2 && "bg-brand-amber text-brand-dark",
                  index === 3 && "bg-surface-2",
                )}
              >
                {index < 2 ? "✓" : index + 1}
              </span>
              <span>
                {t.rich(`steps.${step}`, {
                  b: (text) => <b>{text}</b>,
                  muted: (text) => <span className="text-muted">{text}</span>,
                })}
              </span>
            </li>
          ))}
        </ol>
      )}
      <Notice tone="info">
        {user.status === "pending_review"
          ? t(tutor ? "tipTutor" : "tipOther")
          : t("contact", { hotline: company.hotline })}
      </Notice>
      {waiting && user.role === "guardian" && <DraftNotice />}
      <div className="flex flex-wrap gap-2.5">
        {waiting && (
          <ButtonLink
            href={
              tutor
                ? "/teacher/profile"
                : user.role === "guardian"
                  ? "/post-requirement"
                  : "/tutors"
            }
            className="flex-[1_1_160px]"
          >
            {t(
              tutor ? "completeProfile" : user.role === "guardian" ? "postRequirement" : "browse",
            )}
          </ButtonLink>
        )}
        <ButtonLink href="/" variant="outline" className="flex-[1_1_120px]">
          {t("home")}
        </ButtonLink>
      </div>
      <LogoutButton
        to="/login"
        className="self-center px-3 py-1.5 text-sm font-bold text-muted hover:text-ink"
      >
        {t("logout")}
      </LogoutButton>
    </div>
  );
}

export default function PendingPage() {
  return (
    <Suspense fallback={<Skeleton className="h-96" />}>
      <Pending />
    </Suspense>
  );
}
