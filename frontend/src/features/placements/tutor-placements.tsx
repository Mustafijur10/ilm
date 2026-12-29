import { getLocale, getTranslations } from "next-intl/server";
import { ButtonLink } from "@/components/ui/button";
import { Card, DataTable, EmptyState, StatCard } from "@/components/ui/display";
import { Notice, TextLink } from "@/features/auth/parts";
import { apiAsVisitor } from "@/lib/auth";
import { cn } from "@/lib/cn";
import { formatMoney, formatNumber } from "@/lib/format";
import { AnswerOffer, AskFeeReview, EndPlacement, PayFee, SalaryPaid } from "./actions";
import { FeeBadge, PlacementBadge, Stars, useDay } from "./parts";
import type { Dues, FeePlacement } from "./types";

function Day({ value }: { value: string }) {
  return useDay()(value);
}

/** Tuitions that run, and offers that wait for an answer. */
export async function TutorPlacements() {
  const [t, locale, answer] = await Promise.all([
    getTranslations("placements"),
    getLocale(),
    apiAsVisitor<{ data: FeePlacement[] }>("/tutor/placements"),
  ]);
  if (!answer?.data.length) return null;
  const money = (minor: number) => formatMoney(minor, "BDT", locale);
  return (
    <section className="flex flex-col gap-4">
      <h2 className="text-lg font-extrabold">{t("myTuitions")}</h2>
      {answer.data.map((item) => (
        <Card key={item.id} className="flex flex-col gap-3">
          <div className="flex flex-wrap items-center gap-2">
            <span className="text-[13px] font-bold text-muted">{item.reference}</span>
            <PlacementBadge status={item.status} />
          </div>
          <div>
            <h3 className="font-extrabold">{item.title}</h3>
            <p className="text-[13px] text-muted">
              {[item.guardian, item.area].filter(Boolean).join(" · ")} · {t("firstDay")}: <Day value={item.starts_on} />
            </p>
            <p className="mt-1 text-sm">
              {t("salaryAndFee", { salary: money(item.salary_minor), fee: money(item.fee.amount_minor) })}
            </p>
          </div>
          {item.review && (
            <p className="text-sm">
              <Stars rating={item.review.rating} /> {item.review.comment}
            </p>
          )}
          {item.status === "proposed" && (
            <>
              <p className="text-sm">{t("offerText")}</p>
              <AnswerOffer placement={item.id} />
            </>
          )}
          {item.status === "active" && (
            <div className="flex flex-wrap items-center gap-2">
              <FeeBadge item={item} />
              <EndPlacement item={item} who="tutor" />
              <TextLink href={`/report?person=placement:${item.id}`} className="text-[13px] text-muted">
                {t("report")}
              </TextLink>
            </div>
          )}
        </Card>
      ))}
    </section>
  );
}

export async function TutorDues() {
  const [t, shell, locale, answer] = await Promise.all([
    getTranslations("placements"),
    getTranslations("shell"),
    getLocale(),
    apiAsVisitor<{ data: Dues }>("/tutor/dues"),
  ]);
  if (!answer) return null;
  const { data: dues } = answer;
  const money = (minor: number) => formatMoney(minor, "BDT", locale);
  const number = (value: number) => formatNumber(value, locale);
  const { rules, trusted } = dues;
  const open = dues.rows.filter(({ fee }) => !["paid", "waived"].includes(fee.state) && !fee.reviewing);
  const steps: [string, string, boolean][] = [
    [t("dayN", { day: number(0) }), t("steps.start"), false],
    [t("dayAbout", { day: number(30) }), t("steps.salary", { days: number(rules.due_days) }), false],
    ...rules.reminder_days.map((day): [string, string, boolean] => [
      t("dayN", { day: number(day) }),
      t("steps.reminder"),
      true,
    ]),
    [t("dayN", { day: number(rules.pause_days) }), t("steps.pause"), true],
  ];

  return (
    <>
      {dues.paused && <Notice tone="error">{t("pausedText")}</Notice>}
      <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <StatCard
          label={t("dueNow")}
          value={money(dues.due_minor)}
          note={t("tuitions", { count: dues.due_count })}
        />
        <StatCard label={t("waitingSalary")} value={number(dues.waiting)} note={t("noFeeYet")} />
        <StatCard
          label={t("paidSoFar")}
          value={money(dues.paid_minor)}
          note={t("tuitions", { count: dues.paid_count })}
        />
        <StatCard
          label={t("trustedProgress")}
          value={trusted.reached ? "✓" : `${number(Math.min(trusted.done, trusted.needed))} / ${number(trusted.needed)}`}
          note={t(trusted.reached ? "trustedReached" : "trustedNote", {
            points: number(rules.trusted_discount_points),
          })}
        />
      </div>
      {dues.rows.length === 0 ? (
        <EmptyState
          title={t("none")}
          text={t("noneTutor")}
          action={<ButtonLink href="/teacher/jobs">{shell("jobs")}</ButtonLink>}
        />
      ) : (
        <DataTable
          caption={shell("dues")}
          rows={dues.rows}
          rowKey={(row) => String(row.id)}
          columns={[
            {
              key: "tuition",
              header: t("tuition"),
              cell: (row) => (
                <>
                  <b>{row.title}</b>
                  <div className="text-xs text-muted">
                    {[row.reference, row.guardian, row.area].filter(Boolean).join(" · ")}
                  </div>
                </>
              ),
            },
            { key: "started", header: t("started"), cell: (row) => <Day value={row.starts_on} /> },
            { key: "salary", header: t("salaryShort"), cell: (row) => money(row.salary_minor) },
            {
              key: "fee",
              header: t("feeShort"),
              cell: (row) => (
                <>
                  <b>{money(row.fee.amount_minor)}</b>
                  {row.fee.amount_minor !== row.fee.agreed_minor && (
                    <s className="ml-1.5 text-xs text-muted">{money(row.fee.agreed_minor)}</s>
                  )}
                </>
              ),
            },
            {
              key: "status",
              header: t("statusShort"),
              cell: (row) => (
                <>
                  <FeeBadge item={row} />
                  {row.fee.answer && <p className="mt-1.5 max-w-60 text-xs text-muted">{row.fee.answer}</p>}
                </>
              ),
            },
            {
              key: "action",
              header: t("action"),
              cell: (row) =>
                row.fee.state === "waiting" ? (
                  row.day >= 0 && !row.fee.reviewing && <SalaryPaid item={row} who="tutor" />
                ) : ["due", "overdue", "paused"].includes(row.fee.state) ? (
                  <PayFee item={row} />
                ) : (
                  "—"
                ),
            },
          ]}
        />
      )}
      <div className="grid items-start gap-5 lg:grid-cols-2">
        <Card className="flex flex-col gap-3">
          <h2 className="font-extrabold">{t("howFee")}</h2>
          <dl className="flex flex-col gap-2.5 text-sm">
            {steps.map(([day, text, late]) => (
              <div key={day} className="flex gap-3">
                <dt className={cn("w-20 flex-none font-extrabold", late ? "text-accent-ink" : "text-primary-ink")}>
                  {day}
                </dt>
                <dd>{text}</dd>
              </div>
            ))}
          </dl>
        </Card>
        {open.length > 0 && <AskFeeReview items={open} />}
      </div>
    </>
  );
}
