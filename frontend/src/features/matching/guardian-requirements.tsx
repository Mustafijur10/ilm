import { notFound } from "next/navigation";
import { getFormatter, getLocale, getTranslations } from "next-intl/server";
import { ButtonLink } from "@/components/ui/button";
import { Badge, Card, EmptyState } from "@/components/ui/display";
import { Notice } from "@/features/auth/parts";
import { StartPlacement } from "@/features/placements/actions";
import { TutorCard, type TutorSummary } from "@/features/search/tutor-card";
import { Link } from "@/i18n/navigation";
import { apiAsVisitor } from "@/lib/auth";
import { formatMoney } from "@/lib/format";
import { BuyMatching, type MatchingPackage } from "./assisted";
import { Contact } from "./contact";
import { DraftNotice } from "./draft-notice";
import { CloseRequirement, DecisionButtons } from "./guardian-actions";
import { RequirementFacts, StatusBadge, useShortFacts } from "./requirement-facts";
import { isActive, sharesContact, type Application, type Requirement } from "./types";

function Facts({ item }: { item: Requirement }) {
  return <p className="text-[13px] text-muted">{useShortFacts()(item)}</p>;
}

export async function GuardianRequirements() {
  const [t, shell, locale, answer] = await Promise.all([
    getTranslations("guardian"),
    getTranslations("shell"),
    getLocale(),
    apiAsVisitor<{ data: (Requirement & { applications: number })[] }>("/guardian/requirements"),
  ]);
  const list = answer?.data ?? [];
  const post = <ButtonLink href="/post-requirement">{shell("post")}</ButtonLink>;

  return (
    <div className="flex flex-col gap-4">
      <DraftNotice />
      {list.length === 0 ? (
        <EmptyState title={t("emptyTitle")} text={t("emptyText")} action={post} />
      ) : (
        <div className="flex flex-wrap items-center justify-between gap-3">
          <h2 className="text-lg font-extrabold">{shell("myRequirements")}</h2>
          {post}
        </div>
      )}
      {list.map((item) => (
        <Card key={item.id} className="flex flex-wrap items-center justify-between gap-4">
          <div className="flex min-w-0 flex-[1_1_300px] flex-col gap-1.5">
            <div className="flex flex-wrap items-center gap-2">
              <span className="text-[13px] font-bold text-muted">{item.reference}</span>
              <StatusBadge status={item.status} />
            </div>
            <h3 className="font-extrabold">{item.title}</h3>
            <Facts item={item} />
            <p className="text-sm font-bold">
              {formatMoney(item.salary_minor, "BDT", locale)} · {t("applied", { count: item.applications })}
            </p>
          </div>
          <ButtonLink
            href={`/guardian/requirements/${item.id}`}
            variant="outline"
            aria-label={t("openOf", { reference: item.reference })}
          >
            {t("open")}
          </ButtonLink>
        </Card>
      ))}
    </div>
  );
}

type Assisted = { status: "working" | "delivered"; due_at: string; name: string };

type Applicant = Application & { tutor: TutorSummary };

export async function GuardianRequirement({ params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;
  if (!/^\d+$/.test(id)) notFound();
  const [t, facts, assistedTexts, format, answer, pricing] = await Promise.all([
    getTranslations("guardian"),
    getTranslations("requirement"),
    getTranslations("assisted"),
    getFormatter(),
    apiAsVisitor<{ data: Requirement & { applications: Applicant[]; assisted: Assisted | null } }>(
      `/guardian/requirements/${id}`,
    ),
    apiAsVisitor<{ data: { packages: (MatchingPackage & { group: string })[]; matching_hours: number } }>(
      "/pricing",
    ),
  ]);
  if (!answer) notFound();
  const item = answer.data;
  const active = isActive(item.status);
  const packages = pricing?.data.packages.filter(({ group }) => group === "matching") ?? [];
  const offer = active && item.status !== "waitlisted" && !item.assisted && packages.length > 0;

  return (
    <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_340px]">
      <div className="flex min-w-0 flex-col gap-4">
        <h2 className="text-lg font-extrabold">{t("applicants")}</h2>
        {item.applications.length === 0 && (
          <EmptyState
            title={t("noApplicants")}
            text={active ? t("noApplicantsText") : undefined}
            action={
              active && (
                <Link href="/tutors" className="font-bold text-primary-ink">
                  {facts("done.browse")} →
                </Link>
              )
            }
          />
        )}
        {item.applications.map((applicant) => (
          <div key={applicant.id} className="flex flex-col gap-4 rounded-[22px] bg-surface-2 p-2">
            <TutorCard tutor={{ ...applicant.tutor, match: applicant.match_percent }} />
            <div className="flex flex-col gap-4 px-3 pb-3">
              <div className="flex flex-wrap gap-2">
                {applicant.source === "staff" && <Badge tone="primary">{t("suggested")}</Badge>}
                {sharesContact(applicant.status) && (
                  <Badge tone="success">
                    {t(applicant.status === "chosen" ? "chosen" : "shortlisted")}
                  </Badge>
                )}
                {applicant.status === "declined" && <Badge>{t("declined")}</Badge>}
              </div>
              {applicant.message && (
                <p className="text-sm">
                  <b>{t("message")}:</b> {applicant.message}
                </p>
              )}
              {sharesContact(applicant.status) && item.status !== "closed" && (
                <Contact application={applicant.id} demo={applicant.demo} />
              )}
              {active && applicant.status === "shortlisted" && (
                <StartPlacement application={applicant.id} tutor={applicant.tutor.name} salaryMinor={item.salary_minor} />
              )}
              {active && applicant.status !== "chosen" && (
                <DecisionButtons
                  requirement={item.id}
                  application={applicant.id}
                  shortlisted={applicant.status === "shortlisted"}
                />
              )}
            </div>
          </div>
        ))}
      </div>
      <div className="flex min-w-0 flex-col gap-5">
      {item.assisted && (
        <Notice tone={item.assisted.status === "delivered" ? "success" : "info"}>
          {item.assisted.status === "delivered"
            ? assistedTexts("delivered", { name: item.assisted.name })
            : assistedTexts("working", {
                name: item.assisted.name,
                time: format.dateTime(new Date(item.assisted.due_at), {
                  dateStyle: "medium",
                  timeStyle: "short",
                }),
              })}
        </Notice>
      )}
      <Card className="flex flex-col gap-4">
        <div className="flex flex-wrap items-center gap-2">
          <span className="text-[13px] font-bold text-muted">{item.reference}</span>
          <StatusBadge status={item.status} />
        </div>
        <h2 className="text-lg font-extrabold">{item.title}</h2>
        <RequirementFacts item={item} />
        {active && <CloseRequirement id={item.id} />}
      </Card>
      {offer && (
        <BuyMatching
          requirement={item.id}
          packages={packages}
          hours={pricing!.data.matching_hours}
        />
      )}
      </div>
    </div>
  );
}
