import { getLocale, getTranslations } from "next-intl/server";
import type { ReactNode } from "react";
import { Badge, Card, DataTable, EmptyState } from "@/components/ui/display";
import { Times } from "@/features/classes/parts";
import { apiAsVisitor } from "@/lib/auth";
import { formatNumber } from "@/lib/format";
import { countryName } from "./countries";
import { InZone } from "./parts";
import { MarkSession, WriteReport } from "./teacher-actions";
import type { Subscription } from "./types";

type Session = {
  id: number;
  starts_at: string;
  minutes: number;
  student: string;
  course: string;
  timezone: string;
  country: string;
  meeting_link: string;
};
type Trial = Omit<Session, "minutes" | "student"> & { student_age: number };
type Data = {
  to_mark: Session[];
  next: Session[];
  trials: Trial[];
  students: (Subscription & { reported: boolean })[];
};

export async function TeacherAcademy() {
  const [t, locale, answer] = await Promise.all([
    getTranslations("academy.teacher"),
    getLocale(),
    apiAsVisitor<{ data: Data }>("/teacher/academy"),
  ]);
  if (!answer) return null;
  const { data } = answer;
  if (!data.students.length && !data.trials.length && !data.to_mark.length) {
    return <EmptyState title={t("empty")} text={t("emptyText")} />;
  }
  const row = (item: Session | Trial, title: string, action: ReactNode) => (
    <li key={item.id} className="flex flex-wrap items-center gap-3 py-3 text-sm">
      <span className="min-w-0 flex-1">
        <b className="block">
          <InZone value={item.starts_at} />
        </b>
        <span className="text-muted">
          {title} · {item.course} · {countryName(item.country, locale)}, <InZone value={item.starts_at} zone={item.timezone} style="time" />
        </span>
      </span>
      {action}
    </li>
  );
  const link = (href: string) => (
    <a href={href} target="_blank" rel="noreferrer" className="font-extrabold text-primary hover:underline">
      {t("open")}
    </a>
  );
  return (
    <>
      {data.to_mark.length > 0 && (
        <Card>
          <h2 className="text-[17px] font-extrabold">{t("toMark")}</h2>
          <p className="text-[13px] text-muted">{t("toMarkText")}</p>
          <ul className="divide-y divide-line">
            {data.to_mark.map((item) =>
              row(
                item,
                item.student,
                <>
                  {link(item.meeting_link)}
                  <MarkSession id={item.id} student={item.student} />
                </>,
              ),
            )}
          </ul>
        </Card>
      )}
      {data.trials.length > 0 && (
        <Card>
          <h2 className="text-[17px] font-extrabold">{t("trials")}</h2>
          <ul className="divide-y divide-line">
            {data.trials.map((item) => row(item, t("age", { age: item.student_age }), link(item.meeting_link)))}
          </ul>
        </Card>
      )}
      {data.students.length > 0 && (
        <>
          <h2 className="text-[17px] font-extrabold">{t("students")}</h2>
          <DataTable
            caption={t("students")}
            rows={data.students}
            rowKey={(item) => String(item.id)}
            columns={[
              {
                key: "student",
                header: t("columns.student"),
                cell: (item) => (
                  <>
                    <b>{item.student_name}</b>
                    <span className="block text-[13px] text-muted">
                      {t("age", { age: item.student_age })} · {countryName(item.country, locale)}
                    </span>
                  </>
                ),
              },
              { key: "course", header: t("columns.course"), cell: (item) => item.course },
              { key: "times", header: t("columns.times"), cell: (item) => <Times times={item.times} /> },
              { key: "left", header: t("columns.left"), cell: (item) => formatNumber(item.left, locale) },
              {
                key: "report",
                header: t("columns.report"),
                cell: (item) => (
                  <span className="flex flex-wrap items-center gap-2">
                    {item.reported && <Badge tone="success">{t("sent")}</Badge>}
                    <WriteReport id={item.id} student={item.student_name} again={item.reported} />
                  </span>
                ),
              },
            ]}
          />
        </>
      )}
      {data.next.length > 0 && (
        <Card>
          <h2 className="text-[17px] font-extrabold">{t("next")}</h2>
          <ul className="divide-y divide-line">{data.next.map((item) => row(item, item.student, link(item.meeting_link)))}</ul>
        </Card>
      )}
    </>
  );
}
