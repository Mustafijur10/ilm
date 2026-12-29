import { notFound } from "next/navigation";
import { useLocale, useTranslations } from "next-intl";
import { getLocale, getTranslations } from "next-intl/server";
import type { ReactNode } from "react";
import { ButtonLink } from "@/components/ui/button";
import { Badge, Card, DataTable, EmptyState, StatCard } from "@/components/ui/display";
import { Tabs } from "@/components/ui/tabs";
import { BackLink, Notice, TextLink } from "@/features/auth/parts";
import { apiAsVisitor } from "@/lib/auth";
import { getSubjects } from "@/lib/catalog";
import { formatMoney, formatNumber } from "@/lib/format";
import { ClassroomForm, type EditableClassroom, type TeachingRules } from "./classroom-form";
import { AudienceBadge, Cover, LessonBadge, Money, RoomLinks, StateBadge, StatusBadge, Times, When } from "./parts";
import {
  AddAssignment,
  AddLesson,
  AddMaterial,
  Attendance,
  CancelLesson,
  CloseClassroom,
  InviteLink,
  MessageStudent,
  NewBatch,
  PauseClassroom,
  PostToAll,
  RemoveMaterial,
  SetTopic,
  SubmitClassroom,
} from "./teacher-actions";
import { TestDialog } from "./test-builder";
import type { Classroom, ClassroomStatus, Lesson, Material, PlannedLesson, StudentRow } from "./types";

type Overview = {
  live: number;
  students: number;
  earned_minor: number;
  fees_due: number;
  to_check: number;
  next: PlannedLesson[];
  level_ok: boolean;
  gender: "female" | "male" | null;
  rules: TeachingRules;
};

type MyClassroom = Classroom & {
  reference: string;
  answer: string | null;
  waitlist: number;
  next_lesson: string | null;
};

type FullClassroom = MyClassroom & {
  category_id: number;
  class_level_id: number | null;
  teacher_percent: number;
  students: StudentRow[];
  lessons: (Lesson & { present: number[]; marked: boolean })[];
  materials: Material[];
  assignments: {
    id: number;
    title: string;
    due_at: string;
    marks: number | null;
    submissions_count: number;
    unchecked: number;
  }[];
  tests: {
    id: number;
    title: string;
    opens_at: string;
    closes_at: string;
    minutes: number;
    attempts_count: number;
    count: number;
  }[];
  batches: { id: number; title: string; status: ClassroomStatus; starts_on: string; seats: number; taken: number }[];
  posts: { id: number; body: string; created_at: string; to: string | null }[];
};

/** Numbers of a teacher who has classrooms, for the first page of the dashboard. */
export async function TeacherNumbers() {
  const [t, locale, answer] = await Promise.all([
    getTranslations("classes.teacher"),
    getLocale(),
    apiAsVisitor<{ data: Overview }>("/teacher/overview"),
  ]);
  if (!answer) return null;
  const data = answer.data;
  const number = (value: number) => formatNumber(value, locale);
  if (!data.live) {
    return (
      <EmptyState
        title={t("empty")}
        text={t("emptyText", { percent: number(data.rules.teacher_percent) })}
        action={<ButtonLink href="/teacher/classrooms">{t("new")}</ButtonLink>}
      />
    );
  }
  return (
    <>
      <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <StatCard label={t("stats.live")} value={number(data.live)} />
        <StatCard
          label={t("stats.students")}
          value={number(data.students)}
          note={data.fees_due ? t("feesDue", { count: data.fees_due }) : undefined}
        />
        <StatCard
          label={t("stats.earned")}
          value={formatMoney(data.earned_minor, "BDT", locale)}
          note={t("payout", { day: number(data.rules.payout_day) })}
        />
        <StatCard label={t("stats.check")} value={number(data.to_check)} />
      </div>
      <Card>
        <h2 className="text-[17px] font-extrabold">{t("upcoming")}</h2>
        {data.next.length ? (
          <ul className="divide-y divide-line">
            {data.next.map((lesson) => (
              <li key={lesson.id} className="flex flex-wrap items-center gap-3 py-3 text-sm">
                <span className="min-w-0 flex-1">
                  <b className="block">
                    <When value={lesson.starts_at} />
                  </b>
                  <TextLink href={`/teacher/classrooms/${lesson.classroom_id}`}>{lesson.title}</TextLink>
                  {lesson.topic && ` · ${lesson.topic}`}
                </span>
                <RoomLinks lesson={lesson} />
                <LessonBadge state={lesson.state} />
              </li>
            ))}
          </ul>
        ) : (
          <p className="mt-2 text-sm text-muted">{t("noUpcoming")}</p>
        )}
      </Card>
    </>
  );
}

function VerifyFirst() {
  const t = useTranslations("classes.open");
  return (
    <div className="flex flex-col items-start gap-3 rounded-[18px] bg-accent-soft p-5 text-sm text-accent-ink">
      <p>{t("verifyText")}</p>
      <ButtonLink href="/teacher/verification" size="sm" variant="dark">
        {t("verify")}
      </ButtonLink>
    </div>
  );
}

export async function TeacherClassrooms() {
  const [t, locale, list, overview] = await Promise.all([
    getTranslations("classes.teacher"),
    getLocale(),
    apiAsVisitor<{ data: MyClassroom[] }>("/teacher/classrooms"),
    apiAsVisitor<{ data: Overview }>("/teacher/overview"),
  ]);
  if (!list || !overview) return null;
  return (
    <>
      {!overview.data.level_ok && <VerifyFirst />}
      <ButtonLink href="/teacher/classrooms/new" className="self-start">
        {t("new")}
      </ButtonLink>
      {list.data.length ? (
        <div className="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
          {list.data.map((classroom) => (
            <article
              key={classroom.id}
              className="flex flex-col overflow-hidden rounded-[20px] border border-line bg-surface"
            >
              <Cover classroom={classroom} className="min-h-28" />
              <div className="flex flex-1 flex-col items-start gap-3 p-5 text-sm">
                <p className="flex flex-wrap gap-2">
                  <StatusBadge status={classroom.status} />
                  <AudienceBadge audience={classroom.audience} />
                </p>
                <p>
                  <b>
                    <Times times={classroom.times} />
                  </b>
                  <span className="block text-muted">
                    {t("seats", { taken: classroom.taken, seats: classroom.seats })}
                    {classroom.waitlist > 0 && ` · ${t("waiting", { count: classroom.waitlist })}`}
                  </span>
                </p>
                <ButtonLink
                  href={`/teacher/classrooms/${classroom.id}`}
                  variant="outline"
                  className="mt-auto"
                  aria-label={t("manageOf", { title: classroom.title })}
                >
                  {t("manage")}
                </ButtonLink>
              </div>
            </article>
          ))}
        </div>
      ) : (
        <EmptyState
          title={t("empty")}
          text={t("emptyText", { percent: formatNumber(overview.data.rules.teacher_percent, locale) })}
        />
      )}
    </>
  );
}

export async function NewClassroom() {
  const [t, overview, subjects] = await Promise.all([
    getTranslations("classes.page"),
    apiAsVisitor<{ data: Overview }>("/teacher/overview"),
    getLocale().then(getSubjects),
  ]);
  if (!overview) return null;
  return (
    <>
      <BackLink href="/teacher/classrooms">← {t("back")}</BackLink>
      <ClassroomForm subjects={subjects} rules={overview.data.rules} girls={overview.data.gender === "female"} />
    </>
  );
}

const loadClassroom = async (params: Promise<{ id: string }>) => {
  const { id } = await params;
  const answer = /^\d{1,12}$/.test(id)
    ? await apiAsVisitor<{ data: FullClassroom }>(`/teacher/classrooms/${id}`)
    : null;
  if (!answer) notFound();
  return answer.data;
};

export async function EditClassroom({ params }: { params: Promise<{ id: string }> }) {
  const [classroom, overview, subjects] = await Promise.all([
    loadClassroom(params),
    apiAsVisitor<{ data: Overview }>("/teacher/overview"),
    getLocale().then(getSubjects),
  ]);
  if (!overview || classroom.status === "closed") notFound();
  return (
    <>
      <BackLink href={`/teacher/classrooms/${classroom.id}`}>← {classroom.title}</BackLink>
      <ClassroomForm
        classroom={classroom satisfies EditableClassroom}
        subjects={subjects}
        rules={{ ...overview.data.rules, teacher_percent: classroom.teacher_percent }}
        girls={overview.data.gender === "female"}
      />
    </>
  );
}

export function StudentTable({ students, withClass = false }: { students: StudentRow[]; withClass?: boolean }) {
  const t = useTranslations("classes.teacher");
  if (!students.length) return <EmptyState title={t("noStudents")} text={t("noStudentsText")} />;
  return (
    <DataTable
      caption={t("tabs.students")}
      rows={students}
      rowKey={(row) => String(row.id)}
      columns={[
        {
          key: "student",
          header: t("columns.student"),
          cell: (row) => (
            <>
              <b>{row.student_name}</b>
              <span className="block text-[13px] text-muted">{row.class_level}</span>
            </>
          ),
        },
        ...(withClass
          ? [
              {
                key: "class",
                header: t("columns.class"),
                cell: (row: StudentRow) => (
                  <TextLink href={`/teacher/classrooms/${row.classroom_id}`}>{row.classroom}</TextLink>
                ),
              },
            ]
          : []),
        { key: "state", header: t("columns.state"), cell: (row) => <StateBadge state={row.state} /> },
        {
          key: "until",
          header: t("columns.until"),
          cell: (row) =>
            row.paid_until ? (
              <>
                <When value={row.paid_until} style="day" />
                {row.end_reason === "left" && <span className="block text-[13px] text-muted">{t("leaves")}</span>}
              </>
            ) : (
              "—"
            ),
        },
        {
          key: "attendance",
          header: t("columns.attendance"),
          cell: (row) => <Percent value={row.attendance_percent} />,
        },
        {
          key: "homework",
          header: t("columns.homework"),
          cell: (row) => <Share part={row.homework.sent} whole={row.homework.given} />,
        },
        {
          key: "action",
          header: t("columns.action"),
          cell: (row) => row.state !== "pending" && <MessageStudent student={row} />,
        },
      ]}
    />
  );
}

function useLocaleNumber() {
  const locale = useLocale();
  return (value: number) => formatNumber(value, locale);
}

function Percent({ value }: { value: number | null }) {
  const number = useLocaleNumber();
  return value === null ? "—" : `${number(value)}%`;
}

function Share({ part, whole }: { part: number; whole: number }) {
  const number = useLocaleNumber();
  return `${number(part)}/${number(whole)}`;
}

export async function TeacherStudents() {
  const answer = await apiAsVisitor<{ data: StudentRow[] }>("/teacher/students");
  return answer && <StudentTable students={answer.data} withClass />;
}

function Rows({ children, empty }: { children: ReactNode; empty: boolean }) {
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

const row = "flex flex-wrap items-center gap-3 py-3 text-sm";

export async function TeacherClassroom({ params }: { params: Promise<{ id: string }> }) {
  const room = await loadClassroom(params);
  const [t, all, locale, overview] = await Promise.all([
    getTranslations("classes.teacher"),
    getTranslations("classes"),
    getLocale(),
    apiAsVisitor<{ data: Overview }>("/teacher/overview"),
  ]);
  const { status, id } = room;
  const number = (value: number) => formatNumber(value, locale);
  const paying = room.students.filter(({ state }) => state === "active" || state === "due").length;
  const inside = room.students.filter(({ state }) => state !== "pending");
  const month = paying * room.fee_minor;
  const coming = room.lessons.filter(({ state }) => state === "planned" || state === "live");
  const past = room.lessons.filter(({ state }) => state === "done" || state === "cancelled").reverse();
  const listing = overview?.data.rules.listing_fee_minor ?? 0;

  const lessonRow = (lesson: FullClassroom["lessons"][number]) => (
    <li key={lesson.id} className={row}>
      <span className="min-w-0 flex-1">
        <b className="block">
          <When value={lesson.starts_at} />
        </b>
        <span className="text-muted">
          {lesson.topic ?? all("page.minutes", { count: lesson.minutes })}
          {lesson.marked && ` · ${t("marked", { present: lesson.present.length })}`}
        </span>
      </span>
      <RoomLinks lesson={lesson} />
      <LessonBadge state={lesson.state} />
      {lesson.state !== "cancelled" && <SetTopic lesson={lesson} />}
      {lesson.state === "planned" && <CancelLesson lesson={lesson} />}
      {(lesson.state === "done" || lesson.state === "live") && inside.length > 0 && (
        <Attendance lesson={lesson} students={inside} />
      )}
    </li>
  );

  return (
    <>
      <BackLink href="/teacher/classrooms">← {all("page.back")}</BackLink>
      <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
        <div className="overflow-hidden rounded-[20px] border border-line bg-surface">
          <Cover classroom={room} className="min-h-28" />
          <div className="flex flex-col gap-4 p-5">
            <p className="flex flex-wrap items-center gap-2 text-sm">
              <StatusBadge status={status} />
              <AudienceBadge audience={room.audience} />
              <span className="font-bold text-muted">{room.reference}</span>
            </p>
            <p className="text-sm">
              <b>
                <Times times={room.times} />
              </b>
              <span className="block text-muted">
                {t("seats", { taken: room.taken, seats: room.seats })}
                {room.waitlist > 0 && ` · ${t("waiting", { count: room.waitlist })}`}
              </span>
            </p>
            {status === "draft" && room.answer && (
              <Notice tone="error">{t("declined", { answer: room.answer })}</Notice>
            )}
            {status === "draft" && !overview?.data.level_ok && <VerifyFirst />}
            {status === "review" && <Notice tone="info">{t("inReview")}</Notice>}
            <div className="flex flex-wrap items-start gap-2.5">
              {status === "draft" && overview?.data.level_ok && (
                <SubmitClassroom id={id} listing={listing > 0 ? formatMoney(listing, "BDT", locale) : null} />
              )}
              {status !== "closed" && (
                <ButtonLink href={`/teacher/classrooms/${id}/edit`} variant="outline">
                  {t("edit")}
                </ButtonLink>
              )}
              {(status === "live" || status === "paused") && <PauseClassroom id={id} paused={status === "paused"} />}
              {(status === "live" || status === "paused") && <CloseClassroom id={id} />}
            </div>
          </div>
        </div>
        <Card className="flex flex-col gap-3 text-sm">
          <p className="flex justify-between gap-4">
            <span className="text-muted">{t("month")}</span>
            <b>
              <Money minor={month} />
            </b>
          </p>
          <p className="flex items-baseline justify-between gap-4 border-t border-line pt-3">
            <span>{t("yours", { percent: number(room.teacher_percent) })}</span>
            <b className="text-2xl font-extrabold text-primary">
              <Money minor={Math.floor((month * room.teacher_percent) / 100)} />
            </b>
          </p>
          {status === "live" && <InviteLink path={`/classes/${room.slug}`} />}
        </Card>
      </div>
      <Tabs
        label={t("tabs.label")}
        tabs={[
          { id: "students", label: t("tabs.students"), content: <StudentTable students={room.students} /> },
          {
            id: "schedule",
            label: t("tabs.schedule"),
            content: (
              <div className="flex flex-col gap-4">
                {status === "live" && <AddLesson id={id} />}
                <h2 className="text-[17px] font-extrabold">{t("coming")}</h2>
                <Rows empty={!coming.length}>{coming.slice(0, 14).map(lessonRow)}</Rows>
                <h2 className="text-[17px] font-extrabold">{t("past")}</h2>
                <Rows empty={!past.length}>{past.map(lessonRow)}</Rows>
              </div>
            ),
          },
          {
            id: "materials",
            label: t("tabs.materials"),
            content: (
              <div className="flex flex-col gap-4">
                <AddMaterial id={id} />
                <Rows empty={!room.materials.length}>
                  {room.materials.map((item) => (
                    <li key={item.id} className={row}>
                      <span className="min-w-0 flex-1">
                        <a
                          href={item.link ?? `/api/v1/class-files/material/${item.id}`}
                          target="_blank"
                          rel="noreferrer"
                          className="font-extrabold text-primary hover:underline"
                        >
                          {item.title}
                        </a>
                        <span className="block text-muted">
                          {t(`kinds.${item.kind}`)}
                          {item.kind !== "link" && ` · ${t("opened", { count: item.viewers_count ?? 0 })}`}
                        </span>
                      </span>
                      <RemoveMaterial item={item} />
                    </li>
                  ))}
                </Rows>
              </div>
            ),
          },
          {
            id: "work",
            label: t("tabs.work"),
            content: (
              <div className="flex flex-col gap-4">
                <div className="flex flex-wrap gap-2.5">
                  <AddAssignment id={id} />
                  <TestDialog id={id} />
                </div>
                <Rows empty={!room.assignments.length && !room.tests.length}>
                  {room.assignments.map((item) => (
                    <li key={`a${item.id}`} className={row}>
                      <span className="min-w-0 flex-1">
                        <TextLink href={`/teacher/assignments/${item.id}`}>{item.title}</TextLink>
                        <span className="block text-muted">
                          {all("student.assignment")} ·{" "}
                          {all.rich("student.due", { time: () => <When value={item.due_at} /> })} ·{" "}
                          {t("handedIn", { count: item.submissions_count, open: item.unchecked })}
                        </span>
                      </span>
                      {item.unchecked > 0 && <Badge tone="warning">{number(item.unchecked)}</Badge>}
                    </li>
                  ))}
                  {room.tests.map((item) => (
                    <li key={`t${item.id}`} className={row}>
                      <span className="min-w-0 flex-1">
                        <TextLink href={`/teacher/tests/${item.id}`}>{item.title}</TextLink>
                        <span className="block text-muted">
                          {all("student.test")} · <When value={item.opens_at} /> ·{" "}
                          {t("attempts", { count: item.attempts_count, questions: item.count })}
                        </span>
                      </span>
                    </li>
                  ))}
                </Rows>
              </div>
            ),
          },
          {
            id: "messages",
            label: t("tabs.messages"),
            content: (
              <div className="flex flex-col gap-4">
                <PostToAll id={id} />
                <Rows empty={!room.posts.length}>
                  {room.posts.map((post) => (
                    <li key={post.id} className="py-3 text-sm">
                      <p className="text-[13px] text-muted">
                        <b className="text-ink">{post.to ? t("to", { name: post.to }) : t("everybody")}</b> ·{" "}
                        <When value={post.created_at} />
                      </p>
                      <p className="mt-1 whitespace-pre-line">{post.body}</p>
                    </li>
                  ))}
                </Rows>
              </div>
            ),
          },
          {
            id: "batches",
            label: t("tabs.batches"),
            content: (
              <div className="flex flex-col gap-4">
                <NewBatch id={id} title={room.title} />
                <Rows empty={false}>
                  {room.batches.map((batch) => (
                    <li key={batch.id} className={row}>
                      <span className="min-w-0 flex-1">
                        {batch.id === id ? (
                          <b>{batch.title}</b>
                        ) : (
                          <TextLink href={`/teacher/classrooms/${batch.id}`}>{batch.title}</TextLink>
                        )}
                        <span className="block text-muted">
                          <When value={batch.starts_on} style="day" /> ·{" "}
                          {t("seats", { taken: batch.taken, seats: batch.seats })}
                        </span>
                      </span>
                      <StatusBadge status={batch.status} />
                    </li>
                  ))}
                </Rows>
              </div>
            ),
          },
        ]}
      />
    </>
  );
}
