import { getFormatter, getTranslations } from "next-intl/server";
import { Badge, Card } from "@/components/ui/display";
import { Notice } from "@/features/auth/parts";
import { apiAsVisitor, getCurrentUser } from "@/lib/auth";
import { isWaiting } from "@/lib/session";
import { getSite } from "@/lib/site";
import { ReportForm } from "./report-form";
import type { Person, SentReport } from "./types";

type Raw = Record<string, string | string[] | undefined>;

export async function ReportSection({ searchParams }: { searchParams: Promise<Raw> }) {
  const [user, raw] = await Promise.all([getCurrentUser(), searchParams]);
  const slug = String(raw.tutor ?? "");
  const [t, format, mine, tutor, { company }] = await Promise.all([
    getTranslations("report"),
    getFormatter(),
    user &&
      !user.must_change_password &&
      (user.status === "active" || isWaiting(user)) &&
      apiAsVisitor<{ data: { people: Person[]; sent: SentReport[] } }>("/reports"),
    /^[a-z0-9-]+$/.test(slug)
      ? apiAsVisitor<{ data: { slug: string; name: string } }>(`/tutors/${slug}`)
      : null,
    getSite(),
  ]);
  return (
    <>
      <Notice tone="error">{t("danger", { phone: company.safety_line })}</Notice>
      <Card className="p-6 sm:p-7">
        <ReportForm
          visitor={!user}
          people={mine ? mine.data.people : []}
          person={typeof raw.person === "string" ? raw.person : undefined}
          tutor={tutor?.data}
        />
      </Card>
      {mine && mine.data.sent.length > 0 && (
        <section className="flex flex-col gap-3">
          <h2 className="text-xl font-extrabold">{t("sent")}</h2>
          {mine.data.sent.map((report) => (
            <Card key={report.reference} className="flex flex-col gap-2 text-sm">
              <div className="flex flex-wrap items-center gap-2">
                <b>{report.reference}</b>
                <Badge tone={report.resolved_at ? "success" : "warning"}>
                  {t(report.resolved_at ? "resolved" : "open")}
                </Badge>
                <span className="text-muted">
                  {t(`types.${report.type}`)} ·{" "}
                  {format.dateTime(new Date(report.created_at), { dateStyle: "medium" })}
                </span>
              </div>
              {report.answer && <p>{report.answer}</p>}
            </Card>
          ))}
        </section>
      )}
    </>
  );
}
