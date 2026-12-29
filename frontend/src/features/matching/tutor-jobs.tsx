import { notFound } from "next/navigation";
import { useLocale, useTranslations } from "next-intl";
import { getLocale, getTranslations } from "next-intl/server";
import { ButtonLink } from "@/components/ui/button";
import { Badge, Card, EmptyState, type Tone } from "@/components/ui/display";
import { Pager } from "@/components/ui/pager";
import { Notice } from "@/features/auth/parts";
import { Link } from "@/i18n/navigation";
import { apiAsVisitor } from "@/lib/auth";
import { formatMoney, formatNumber } from "@/lib/format";
import { Contact } from "./contact";
import { RequirementFacts, StatusBadge, useShortFacts } from "./requirement-facts";
import { ApplyForm, WithdrawButton } from "./tutor-actions";
import {
  isActive,
  sharesContact,
  type Application,
  type ApplicationStatus,
  type Fee,
  type Requirement,
} from "./types";

type Job = Requirement & { match: number; fee: Fee };
type Meta = { current_page: number; last_page: number; total: number };
type Search = Promise<Record<string, string | string[] | undefined>>;

const TONES: Record<ApplicationStatus, Tone> = {
  applied: "info",
  shortlisted: "success",
  chosen: "success",
  declined: "neutral",
  withdrawn: "neutral",
};

const pageOf = async (search: Search) => {
  const page = Number((await search).page);
  return Number.isInteger(page) && page > 0 && page <= 1000 ? page : 1;
};

function MyStatus({ status }: { status: ApplicationStatus }) {
  const t = useTranslations("jobs.status");
  return <Badge tone={TONES[status]}>{t(status)}</Badge>;
}

function JobCard({ job }: { job: Job & { my_status: ApplicationStatus | null } }) {
  const t = useTranslations("jobs");
  const search = useTranslations("search");
  const locale = useLocale();
  const facts = useShortFacts();
  const money = (minor: number) => formatMoney(minor, "BDT", locale);
  return (
    <article className="flex flex-wrap items-center justify-between gap-4 rounded-[18px] border border-line bg-surface p-5">
      <div className="flex min-w-0 flex-[1_1_320px] flex-col gap-1.5">
        <div className="flex flex-wrap items-center gap-2">
          <span className="text-[13px] font-bold text-muted">{job.reference}</span>
          <Badge tone="primary">{search("match", { percent: formatNumber(job.match, locale) })}</Badge>
          {job.my_status && <MyStatus status={job.my_status} />}
        </div>
        <h2 className="font-extrabold">{job.title}</h2>
        <p className="text-[13px] text-muted">{facts(job)}</p>
      </div>
      <div className="flex flex-col gap-2 sm:items-end">
        <p>
          <b className="text-lg">{money(job.salary_minor)}</b>{" "}
          <span className="text-xs text-muted">{search("perMonth")}</span>
        </p>
        <p className="text-[13px] text-muted">
          {t("fee", { fee: money(job.fee.fee_minor), keep: money(job.fee.keep_minor) })}
        </p>
        <ButtonLink
          href={`/teacher/jobs/${job.id}`}
          size="sm"
          aria-label={t("viewOf", { reference: job.reference })}
        >
          {t("view")}
        </ButtonLink>
      </div>
    </article>
  );
}

export async function JobBoard({ searchParams }: { searchParams: Search }) {
  const [t, pages, answer] = await Promise.all([
    getTranslations("jobs"),
    getTranslations("tutors"),
    apiAsVisitor<{
      data: (Job & { my_status: ApplicationStatus | null })[];
      meta: Meta;
      can_apply: boolean;
      paused: boolean;
    }>(`/tutor/jobs?page=${await pageOf(searchParams)}`),
  ]);
  if (!answer) return null;
  return (
    <div className="flex flex-col gap-4">
      {answer.paused && (
        <Notice tone="error">
          {t("paused")}{" "}
          <Link href="/teacher/dues" className="font-extrabold underline">
            {t("openDues")}
          </Link>
        </Notice>
      )}
      {!answer.can_apply && !answer.paused && (
        <Notice tone="info">
          {t("notReady")}{" "}
          <Link href="/teacher/verification" className="font-extrabold underline">
            {t("verify")}
          </Link>
        </Notice>
      )}
      {answer.data.length > 0 ? (
        <p role="status" className="text-sm font-bold">
          {t("found", { count: answer.meta.total })}
        </p>
      ) : (
        <EmptyState
          title={t("emptyTitle")}
          text={t("emptyText")}
          action={
            <ButtonLink href="/teacher/profile" variant="outline">
              {t("editProfile")}
            </ButtonLink>
          }
        />
      )}
      {answer.data.map((job) => (
        <JobCard key={job.id} job={job} />
      ))}
      <Pager
        current={answer.meta.current_page}
        last={answer.meta.last_page}
        href={(page) => `/teacher/jobs?page=${page}`}
        labels={{ pages: pages("pages"), previous: pages("previous"), next: pages("next") }}
      />
    </div>
  );
}

/** What the tutor can do now with one application. */
function ApplicationState({ mine, job }: { mine: Application; job: Requirement }) {
  const t = useTranslations("jobs");
  if (job.status === "closed") return <p className="text-sm">{t("closedText")}</p>;
  if (sharesContact(mine.status)) return <Contact application={mine.id} demo={mine.demo} />;
  if (mine.status === "applied") {
    return (
      <>
        <p className="text-sm">{t("waiting")}</p>
        <WithdrawButton application={mine.id} />
      </>
    );
  }
  return mine.status === "declined" ? <p className="text-sm">{t("declinedText")}</p> : null;
}

export async function JobDetails({ params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;
  if (!/^\d+$/.test(id)) notFound();
  const [t, search, facts, locale, answer] = await Promise.all([
    getTranslations("jobs"),
    getTranslations("search"),
    getTranslations("requirement"),
    getLocale(),
    apiAsVisitor<{ data: Job & { can_apply: boolean; my_application: Application | null } }>(
      `/tutor/jobs/${id}`,
    ),
  ]);
  if (!answer) notFound();
  const job = answer.data;
  const mine = job.my_application;
  const money = (minor: number) => formatMoney(minor, "BDT", locale);
  const mayApply = isActive(job.status) && (!mine || mine.status === "withdrawn");

  return (
    <>
      <Link href="/teacher/jobs" className="self-start text-sm font-bold text-primary-ink">
        ← {t("back")}
      </Link>
      <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_360px]">
        <Card className="flex flex-col gap-4">
          <div className="flex flex-wrap items-center gap-2">
            <span className="text-[13px] font-bold text-muted">{job.reference}</span>
            <StatusBadge status={job.status} />
            <Badge tone="primary">{search("match", { percent: formatNumber(job.match, locale) })}</Badge>
          </div>
          <h2 className="text-xl font-extrabold">{job.title}</h2>
          <RequirementFacts item={job} />
          <p className="text-[13px] text-muted">{facts("addressNote")}</p>
        </Card>
        <div className="flex min-w-0 flex-col gap-5">
          <Card className="flex flex-col gap-3.5">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <h2 className="font-extrabold">{t(mayApply ? "applyTitle" : "mine")}</h2>
              {mine && <MyStatus status={mine.status} />}
            </div>
            {!mayApply && mine && <ApplicationState mine={mine} job={job} />}
            {mayApply &&
              (job.can_apply ? (
                <ApplyForm job={job.id} />
              ) : (
                <Notice tone="info">{t("cannot")}</Notice>
              ))}
          </Card>
          <Card className="flex flex-col gap-3 text-sm">
            <h2 className="text-base font-extrabold">{t("feeTitle")}</h2>
            <dl className="flex flex-col gap-2">
              {[
                [t("month1"), money(job.fee.salary_minor)],
                [t("oneTime", { rate: formatNumber(job.fee.rate_percent, locale) }), `− ${money(job.fee.fee_minor)}`],
                [t("keep"), money(job.fee.keep_minor)],
              ].map(([name, value]) => (
                <div key={name} className="flex justify-between gap-3 last:border-t last:border-line last:pt-2">
                  <dt className="text-muted">{name}</dt>
                  <dd className="font-extrabold whitespace-nowrap">{value}</dd>
                </div>
              ))}
            </dl>
            <p className="text-[13px] text-muted">{t("feeNote")}</p>
          </Card>
        </div>
      </div>
    </>
  );
}

export async function MyApplications({ searchParams }: { searchParams: Search }) {
  const [t, shell, pages, locale, answer] = await Promise.all([
    getTranslations("jobs"),
    getTranslations("shell"),
    getTranslations("tutors"),
    getLocale(),
    apiAsVisitor<{ data: (Application & { requirement: Requirement })[]; meta: Meta }>(
      `/tutor/applications?page=${await pageOf(searchParams)}`,
    ),
  ]);
  if (!answer) return null;
  if (!answer.data.length) {
    return (
      <EmptyState
        title={t("none")}
        text={t("noneText")}
        action={<ButtonLink href="/teacher/jobs">{shell("jobs")}</ButtonLink>}
      />
    );
  }
  return (
    <div className="flex flex-col gap-4">
      {answer.data.map(({ requirement: job, ...mine }) => (
        <Card key={mine.id} id={`job-${job.id}`} className="flex scroll-mt-24 flex-col gap-3.5">
          <div className="flex flex-wrap items-center gap-2">
            <span className="text-[13px] font-bold text-muted">{job.reference}</span>
            <MyStatus status={mine.status} />
          </div>
          <h2 className="font-extrabold">
            <Link href={`/teacher/jobs/${job.id}`} className="hover:underline">
              {job.title}
            </Link>{" "}
            · {formatMoney(job.salary_minor, "BDT", locale)}
          </h2>
          <ApplicationState mine={mine} job={job} />
        </Card>
      ))}
      <Pager
        current={answer.meta.current_page}
        last={answer.meta.last_page}
        href={(page) => `/teacher/placements?page=${page}`}
        labels={{ pages: pages("pages"), previous: pages("previous"), next: pages("next") }}
      />
    </div>
  );
}
