import { getTranslations } from "next-intl/server";
import { ButtonLink } from "@/components/ui/button";
import { Card } from "@/components/ui/display";
import { Link } from "@/i18n/navigation";
import { apiAsVisitor } from "@/lib/auth";
import { cn } from "@/lib/cn";
import { AudienceBadge, RoomLinks, When } from "./parts";
import type { PlannedLesson } from "./types";

const DAY = 86_400_000;
const dhaka = new Intl.DateTimeFormat("en-CA", { timeZone: "Asia/Dhaka" });
/** The date in Bangladesh, such as "2027-03-10". */
const dayOf = (moment: Date | number) => dhaka.format(moment);
const now = () => dayOf(Date.now());
const move = (day: string, days: number) =>
  new Date(Date.parse(day) + days * DAY).toISOString().slice(0, 10);

/** Seven days of lessons, for students and teachers. */
export async function WeekSchedule({
  searchParams,
  api,
  page,
}: {
  searchParams: Promise<Record<string, string | string[] | undefined>>;
  api: string;
  page: string;
}) {
  const { from } = await searchParams;
  const today = now();
  const start = /^20\d\d-[01]\d-[0-3]\d$/.test(String(from)) && !isNaN(Date.parse(String(from))) ? String(from) : today;
  const [t, answer] = await Promise.all([
    getTranslations("classes.student"),
    apiAsVisitor<{ data: PlannedLesson[] }>(`${api}?from=${start}`),
  ]);
  if (!answer) return null;
  return (
    <>
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h2 className="text-lg font-extrabold">
          {t.rich("week", { day: () => <When value={start} style="day" /> })}
        </h2>
        <div className="flex gap-2">
          <ButtonLink href={`${page}?from=${move(start, -7)}`} variant="outline" size="sm">
            ← {t("earlier")}
          </ButtonLink>
          <ButtonLink href={page} variant="outline" size="sm">
            {t("today")}
          </ButtonLink>
          <ButtonLink href={`${page}?from=${move(start, 7)}`} variant="outline" size="sm">
            {t("later")} →
          </ButtonLink>
        </div>
      </div>
      <ol className="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
        {Array.from({ length: 7 }, (_, index) => move(start, index)).map((day) => {
          const lessons = answer.data.filter((lesson) => dayOf(new Date(lesson.starts_at)) === day);
          return (
            <li key={day}>
              <Card className={cn("h-full", day === today && "border-primary!")}>
                <h3 className="mb-2 text-sm font-extrabold">
                  <When value={day} style="day" />
                  {day === today && <span className="text-primary"> · {t("today")}</span>}
                </h3>
                {lessons.length ? (
                  <ul className="flex flex-col gap-2">
                    {lessons.map((lesson) => (
                      <li
                        key={`${lesson.id}-${lesson.enrolment}`}
                        className="flex flex-col items-start gap-1 rounded-xl bg-surface-2 p-3 text-sm"
                      >
                        <b>
                          <When value={lesson.starts_at} style="time" />
                        </b>
                        <Link
                          className="font-semibold hover:underline"
                          href={
                            lesson.enrolment
                              ? `/student/classes/${lesson.enrolment}`
                              : `/teacher/classrooms/${lesson.classroom_id}`
                          }
                        >
                          {lesson.title}
                        </Link>
                        <span className="text-[13px] text-muted">
                          {[lesson.topic, lesson.student].filter(Boolean).join(" · ")}
                        </span>
                        <RoomLinks lesson={lesson} enrolment={lesson.enrolment} />
                        {lesson.audience !== "mixed" && <AudienceBadge audience={lesson.audience} />}
                      </li>
                    ))}
                  </ul>
                ) : (
                  <p className="text-[13px] text-muted">{t("free")}</p>
                )}
              </Card>
            </li>
          );
        })}
      </ol>
    </>
  );
}
