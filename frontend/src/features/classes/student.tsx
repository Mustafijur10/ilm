import { notFound } from "next/navigation";
import { useTranslations } from "next-intl";
import { getLocale, getTranslations } from "next-intl/server";
import type { ReactNode } from "react";
import { ButtonLink } from "@/components/ui/button";
import { Badge, Card, DataTable, EmptyState, StatCard } from "@/components/ui/display";
import { Tabs } from "@/components/ui/tabs";
import { BackLink, Notice, TextLink } from "@/features/auth/parts";
import type { Order } from "@/features/checkout/types";
import { apiAsVisitor } from "@/lib/auth";
import { formatMoney, formatNumber } from "@/lib/format";
import { AudienceBadge, Cover, LessonBadge, Money, RoomLinks, StateBadge, Times, When } from "./parts";
import { LeaveClass, PayMonth } from "./student-actions";
import type { Classroom, Lesson, Material, PlannedLesson, Post, Seat, Work } from "./types";
import { WeekSchedule } from "./week";

type Overview = {
  classes: number;
  attendance_percent: number | null;
  last_test: { score: number; total: number; title: string } | null;
  next_lesson: PlannedLesson | null;
  work: Work[];
  work_count: number;
  fees: Seat[];
  posts: Post[];
};

/** Fees that are due, first thing on the page. */
function FeeNotice({ seat }: { seat: Seat }) {
  const t = useTranslations("classes.student");
  return (
    <div className="flex flex-wrap items-center justify-between gap-3 rounded-[18px] bg-accent-soft p-5 text-accent-ink">
      <p className="text-sm font-bold">
        {t.rich("feeDue", {
          title: () => `${seat.title} (${seat.student_name})`,
          day: () => seat.paid_until && <When value={seat.paid_until} style="day" />,
        })}
      </p>
      <PayMonth seat={seat} />
    </div>
  );
}

function WorkList({ items, withClass = false }: { items: Work[]; withClass?: boolean }) {
  const t = useTranslations("classes.student");
  return (
    <ul className="divide-y divide-line">
      {items.map((item) => {
        const page = `/student/${item.kind}s/${item.id}?enrolment=${item.enrolment}`;
        const missed = item.closed && !item.done;
        return (
          <li key={`${item.kind}${item.id}${item.enrolment}`} className="flex flex-wrap items-center gap-3 py-3">
            <div className="min-w-0 flex-1">
              <TextLink href={page}>{item.title}</TextLink>
              <p className="text-[13px] text-muted">
                {t(item.kind)}
                {withClass && ` · ${item.classroom} · ${item.student}`} ·{" "}
                {t.rich("due", { time: () => <When value={item.due_at} /> })}
              </p>
            </div>
            {item.done ? (
              <Badge tone="success">
                {item.score !== null && item.total !== null
                  ? t("score", { score: item.score, total: item.total })
                  : t("sent")}
              </Badge>
            ) : missed ? (
              <Badge>{t("missed")}</Badge>
            ) : (
              <>
                {item.late && <Badge tone="danger">{t("late")}</Badge>}
                <ButtonLink href={page} size="sm" aria-label={`${t("open")}: ${item.title}`}>
                  {t("open")}
                </ButtonLink>
              </>
            )}
          </li>
        );
      })}
    </ul>
  );
}

function Posts({ posts, withClass = false }: { posts: Post[]; withClass?: boolean }) {
  const t = useTranslations("classes.student");
  if (!posts.length) return <p className="text-sm text-muted">{t("noNews")}</p>;
  return (
    <ul className="divide-y divide-line">
      {posts.map((post) => (
        <li key={post.id} className="flex flex-col gap-1 py-3">
          <p className="flex flex-wrap items-center gap-2 text-[13px] text-muted">
            <b className="text-ink">{post.author}</b>
            {withClass && post.classroom} · <When value={post.created_at} />
            {post.personal && <Badge tone="warning">{t("toYou")}</Badge>}
          </p>
          <p className="text-sm leading-relaxed whitespace-pre-line">{post.body}</p>
        </li>
      ))}
    </ul>
  );
}

function NoClasses() {
  const t = useTranslations("classes.student");
  return (
    <EmptyState
      title={t("empty")}
      text={t("emptyText")}
      action={<ButtonLink href="/classes">{t("find")}</ButtonLink>}
    />
  );
}

export async function StudentOverview() {
  const [t, locale, answer] = await Promise.all([
    getTranslations("classes.student"),
    getLocale(),
    apiAsVisitor<{ data: Overview }>("/student/overview"),
  ]);
  if (!answer) return null;
  const { next_lesson: next, last_test: test, ...data } = answer.data;
  if (!data.classes) return <NoClasses />;
  const number = (value: number) => formatNumber(value, locale);
  return (
    <>
      {data.fees.map((seat) => (
        <FeeNotice key={seat.id} seat={seat} />
      ))}
      <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <StatCard label={t("stats.classes")} value={number(data.classes)} />
        <StatCard
          label={t("stats.attendance")}
          value={data.attendance_percent === null ? "—" : `${number(data.attendance_percent)}%`}
        />
        <StatCard
          label={t("stats.test")}
          value={test ? t("score", { score: test.score, total: test.total }) : "—"}
          note={test?.title}
        />
        <StatCard label={t("stats.work")} value={number(data.work_count)} />
      </div>
      <section className="flex flex-wrap items-center justify-between gap-4 rounded-[20px] bg-brand-dark p-6 text-white">
        <div className="min-w-0">
          <h2 className="text-[13px] font-bold text-brand-mint">{t("next")}</h2>
          {next ? (
            <>
              <p className="mt-1 text-xl font-extrabold">{next.title}</p>
              <p className="mt-1 text-sm text-[#c8dad6]">
                <When value={next.starts_at} /> · {t("with", { teacher: next.teacher ?? "" })}
                {next.topic && ` · ${next.topic}`}
              </p>
            </>
          ) : (
            <p className="mt-1 text-lg font-extrabold">{t("noNext")}</p>
          )}
        </div>
        {next && (
          <ButtonLink
            href={next.open ? `/room/class/${next.id}?enrolment=${next.enrolment}` : `/student/classes/${next.enrolment}`}
            variant="accent"
            size="lg"
          >
            {t(next.open ? "enter" : "openClass")}
          </ButtonLink>
        )}
      </section>
      <div className="grid items-start gap-5 lg:grid-cols-2">
        <Card>
          <h2 className="text-[17px] font-extrabold">{t("todo")}</h2>
          {data.work.length ? (
            <WorkList items={data.work} withClass />
          ) : (
            <p className="mt-2 text-sm text-muted">{t("noTodo")}</p>
          )}
        </Card>
        <Card>
          <h2 className="mb-1 text-[17px] font-extrabold">{t("news")}</h2>
          <Posts posts={data.posts} withClass />
        </Card>
      </div>
    </>
  );
}

/** What the money side of a seat needs right now. */
function SeatLine({ seat }: { seat: Seat }) {
  const t = useTranslations("classes");
  return (
    <div className="flex flex-col items-start gap-2.5 text-sm">
      <div className="flex flex-wrap items-center gap-2">
        <StateBadge state={seat.state} />
        <span className="font-semibold">{seat.student_name}</span>
      </div>
      {seat.state === "trial" && seat.trial_ends_at && (
        <p className="text-muted">
          {t.rich("student.trialUntil", { time: () => <When value={seat.trial_ends_at!} /> })}
        </p>
      )}
      {(seat.state === "active" || seat.state === "due") && seat.paid_until && (
        <p className="text-muted">
          {t.rich(seat.end_reason === "left" ? "student.leaving" : "student.paidUntil", {
            day: () => <When value={seat.paid_until!} style="day" />,
          })}
        </p>
      )}
      {seat.state === "ended" && seat.end_reason && (
        <p className="text-muted">{t(`ended.${seat.end_reason}`)}</p>
      )}
      {seat.may_renew && <PayMonth seat={seat} />}
      {!seat.may_renew && seat.order && (
        <ButtonLink href={`/checkout/${seat.order}`} size="sm">
          {t("student.joinNow")}
        </ButtonLink>
      )}
    </div>
  );
}

export async function MyClasses() {
  const answer = await apiAsVisitor<{ data: (Seat & { classroom: Classroom })[] }>("/student/classes");
  const t = await getTranslations("classes.student");
  if (!answer?.data.length) return <NoClasses />;
  return (
    <>
      <div className="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
        {answer.data.map((seat) => (
          <article key={seat.id} className="flex flex-col overflow-hidden rounded-[20px] border border-line bg-surface">
            <Cover classroom={seat.classroom} className="min-h-28" />
            <div className="flex flex-1 flex-col items-start gap-4 p-5">
              <p className="text-sm">
                <b>{seat.classroom.teacher.name}</b>
                <span className="block text-muted">
                  <Times times={seat.classroom.times} />
                </span>
              </p>
              <SeatLine seat={seat} />
              <ButtonLink
                href={`/student/classes/${seat.id}`}
                variant="outline"
                className="mt-auto"
                aria-label={`${t("openClass")}: ${seat.title}, ${seat.student_name}`}
              >
                {t("openClass")}
              </ButtonLink>
            </div>
          </article>
        ))}
      </div>
      <TextLink href="/classes" className="self-start text-sm">
        {t("find")} →
      </TextLink>
    </>
  );
}

type Room = Seat & {
  classroom: Classroom;
  inside: boolean;
  lessons: (Lesson & { present: boolean | null })[];
  materials: Material[];
  work: Work[];
  posts: Post[];
};

function List({ empty, children }: { empty: boolean; children: ReactNode }) {
  const t = useTranslations("classes.student");
  return (
    <Card>
      {empty ? (
        <p className="text-sm text-muted">{t("nothing")}</p>
      ) : (
        <ul className="-my-3 divide-y divide-line">{children}</ul>
      )}
    </Card>
  );
}

export async function ClassRoom({ params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;
  const [t, answer] = await Promise.all([
    getTranslations("classes"),
    /^\d{1,12}$/.test(id) ? apiAsVisitor<{ data: Room }>(`/student/classes/${id}`) : null,
  ]);
  if (!answer) notFound();
  const room = answer.data;
  const { classroom } = room;
  const running = room.state === "active" || room.state === "due" || room.state === "trial";
  const heading = (
    <div className="grid overflow-hidden rounded-[20px] border border-line bg-surface md:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
      <Cover classroom={classroom} className="min-h-32" />
      <div className="flex flex-col gap-3 p-5">
        <p className="flex flex-wrap items-center gap-2 text-sm">
          <b>{classroom.teacher.name}</b> <AudienceBadge audience={classroom.audience} />
        </p>
        <p className="text-sm text-muted">
          <Times times={classroom.times} /> · <Money minor={classroom.fee_minor} />
        </p>
        <SeatLine seat={room} />
        {running && room.end_reason !== "left" && <LeaveClass seat={room} />}
      </div>
    </div>
  );
  return (
    <>
      <BackLink href="/student/classes">← {t("page.back")}</BackLink>
      {heading}
      {room.inside ? (
        <Tabs
          label={t("student.tabs")}
          tabs={[
            {
              id: "lessons",
              label: t("student.lessons"),
              content: (
                <List empty={!room.lessons.length}>
                  {room.lessons.map((lesson) => (
                    <li key={lesson.id} className="flex flex-wrap items-center gap-3 py-3 text-sm">
                      <span className="min-w-0 flex-1">
                        <b className="block">
                          <When value={lesson.starts_at} />
                        </b>
                        <span className="text-muted">
                          {lesson.topic ?? t("page.minutes", { count: lesson.minutes })}
                        </span>
                      </span>
                      {lesson.present !== null && (
                        <Badge tone={lesson.present ? "success" : "danger"}>
                          {t(lesson.present ? "student.present" : "student.absent")}
                        </Badge>
                      )}
                      <RoomLinks lesson={lesson} enrolment={room.id} />
                      <LessonBadge state={lesson.state} />
                    </li>
                  ))}
                </List>
              ),
            },
            {
              id: "materials",
              label: t("student.materials"),
              content: (
                <List empty={!room.materials.length}>
                  {room.materials.map((item) => (
                    <li key={item.id} className="flex flex-wrap items-center gap-3 py-3 text-sm">
                      <span className="min-w-0 flex-1">
                        <b className="block">{item.title}</b>
                        <span className="text-muted">
                          {t(`teacher.kinds.${item.kind}`)} · <When value={item.created_at} style="day" />
                        </span>
                      </span>
                      <a
                        href={item.link ?? `/api/v1/class-files/material/${item.id}`}
                        target="_blank"
                        rel="noreferrer"
                        aria-label={`${t("student.open")}: ${item.title}`}
                        className="font-extrabold text-primary hover:underline"
                      >
                        {t("student.open")}
                      </a>
                    </li>
                  ))}
                </List>
              ),
            },
            {
              id: "work",
              label: t("student.work"),
              content: (
                <Card>
                  {room.work.length ? (
                    <WorkList items={room.work} />
                  ) : (
                    <p className="text-sm text-muted">{t("student.nothing")}</p>
                  )}
                </Card>
              ),
            },
            {
              id: "messages",
              label: t("student.messages"),
              content: (
                <Card>
                  <Posts posts={room.posts} />
                </Card>
              ),
            },
          ]}
        />
      ) : (
        room.state !== "ended" && <Notice tone="info">{t("student.closedText")}</Notice>
      )}
    </>
  );
}

export async function StudentSchedule({
  searchParams,
}: {
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}) {
  return <WeekSchedule searchParams={searchParams} api="/student/schedule" page="/student/schedule" />;
}

const ORDER_TONES = { paid: "success", refunded: "info", pending: "warning", expired: "neutral" } as const;

export async function Receipts() {
  const [t, locale, answer] = await Promise.all([
    getTranslations("classes.receipts"),
    getLocale(),
    apiAsVisitor<{ data: Order[] }>("/orders"),
  ]);
  if (!answer?.data.length) return <EmptyState title={t("empty")} />;
  return (
    <DataTable
      caption={t("for")}
      rows={answer.data}
      rowKey={(order) => order.reference}
      columns={[
        { key: "order", header: t("order"), cell: (order) => <b>{order.reference}</b> },
        {
          key: "for",
          header: t("for"),
          cell: (order) => (
            <>
              {order.title}
              <span className="block text-[13px] text-muted">{order.details}</span>
            </>
          ),
        },
        {
          key: "amount",
          header: t("amount"),
          cell: (order) => formatMoney(order.total_minor, order.currency, locale),
        },
        {
          key: "status",
          header: t("status"),
          cell: (order) => <Badge tone={ORDER_TONES[order.status]}>{t(order.status)}</Badge>,
        },
        {
          key: "open",
          header: t("receipt"),
          cell: (order) =>
            order.status !== "expired" && (
              <TextLink
                href={`/checkout/${order.reference}${order.status === "pending" ? "" : "/result"}`}
                aria-label={`${t(order.status === "pending" ? "pay" : "receipt")} ${order.reference}`}
              >
                {t(order.status === "pending" ? "pay" : "receipt")}
              </TextLink>
            ),
        },
      ]}
    />
  );
}
