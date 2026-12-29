import { getFormatter, getTranslations } from "next-intl/server";
import { notFound } from "next/navigation";
import { Badge, Card } from "@/components/ui/display";
import { BackLink, TextLink } from "@/features/auth/parts";
import { apiAsVisitor } from "@/lib/auth";
import type { AccountStatus, Role } from "@/lib/session";
import {
  AddNote,
  ChangeSeverity,
  PauseContact,
  ReportContacts,
  ResolveReport,
  SuspendAccount,
} from "./actions";
import { SEVERITY_TONES, type ReportRow, type Severity } from "./admin-reports";

type Account = {
  id: number;
  name: string;
  status: AccountStatus;
  role: Role;
  contact_paused: boolean;
};

type Detail = ReportRow & {
  details: string;
  reporter: Account | null;
  about_account: Account | null;
  placement: string | null;
  placement_open: boolean;
  paused_contact: boolean;
  answer: string | null;
  files: number[];
  events: { kind: string; note: string | null; created_at: string; staff: string | null }[];
  earlier: number;
};

export async function AdminReport({ params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;
  const [t, types, roles, format, answer] = await Promise.all([
    getTranslations("adminReports"),
    getTranslations("report"),
    getTranslations("roles"),
    getFormatter(),
    /^\d+$/.test(id) ? apiAsVisitor<{ data: Detail }>(`/admin/reports/${id}`) : null,
  ]);
  if (!answer) notFound();
  const report = answer.data;
  const about = report.about_account;
  const open = report.resolved_at === null;
  const time = (value: string) =>
    format.dateTime(new Date(value), { dateStyle: "medium", timeStyle: "short" });
  const event = (kind: string) => {
    const key = `events.${kind}` as "events.received";
    return t.has(key) ? t(key) : kind;
  };

  return (
    <div className="flex max-w-5xl flex-col gap-5">
      <BackLink href="/admin/reports">← {t("back")}</BackLink>
      <Card className="flex flex-col gap-5 p-6">
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div>
            <p className="text-xs font-bold text-muted">
              {report.reference} · {time(report.created_at)}
            </p>
            <h2 className="mt-1 text-xl font-extrabold">{types(`types.${report.type}`)}</h2>
          </div>
          <div className="flex flex-wrap gap-2">
            <Badge tone={SEVERITY_TONES[report.severity]}>
              {t(`severities.${report.severity}`)}
            </Badge>
            <Badge tone={open ? (report.late ? "danger" : "warning") : "success"}>
              {open
                ? t("due", { time: time(report.due_at) })
                : t(`outcomes.${report.outcome ?? "settled"}`)}
            </Badge>
          </div>
        </div>
        <p className="leading-relaxed whitespace-pre-line">{report.details}</p>
        {report.files.length > 0 && (
          <ul className="flex flex-wrap gap-3">
            {report.files.map((file, index) => (
              <li key={file}>
                <a
                  href={`/api/v1/admin/reports/files/${file}`}
                  target="_blank"
                  rel="noreferrer"
                  className="font-bold text-primary-ink underline"
                >
                  {t("file", { n: index + 1 })}
                </a>
              </li>
            ))}
          </ul>
        )}
        <dl className="grid gap-3 text-sm sm:grid-cols-2">
          <div className="rounded-xl bg-surface-2 p-3.5">
            <dt className="text-xs font-bold text-muted">{t("reporter")}</dt>
            <dd className="mt-1 font-bold">
              {report.by} · {report.reporter ? roles(report.reporter.role) : t("visitor")}
            </dd>
          </div>
          <div className="rounded-xl bg-surface-2 p-3.5">
            <dt className="text-xs font-bold text-muted">{t("about")}</dt>
            <dd className="mt-1 flex flex-wrap items-center gap-2 font-bold">
              {report.about ?? "—"} {about && `· ${roles(about.role)}`}
              {about?.contact_paused && <Badge tone="danger">{t("contactPaused")}</Badge>}
              {about?.status === "suspended" && <Badge tone="danger">{t("isSuspended")}</Badge>}
            </dd>
            {report.earlier > 0 && (
              <dd className="mt-1 text-danger-ink">{t("earlier", { count: report.earlier })}</dd>
            )}
          </div>
        </dl>
        {report.placement && (
          <p className="text-sm">
            {t("placement")}:{" "}
            <TextLink href={`/admin/placements?search=${encodeURIComponent(report.placement)}`}>
              {report.placement}
            </TextLink>
            {report.placement_open && <span className="text-muted"> · {t("replaceHint")}</span>}
          </p>
        )}
        <ReportContacts id={report.id} />
        {report.answer && (
          <div className="rounded-xl bg-success-soft p-3.5 text-sm">
            <h2 className="text-xs font-bold text-success-ink">{t("answerGiven")}</h2>
            <p className="mt-1">{report.answer}</p>
          </div>
        )}
        <div className="flex flex-wrap items-start gap-2.5 border-t border-line pt-5">
          <AddNote id={report.id} />
          {open && (
            <>
              <ChangeSeverity id={report.id} severity={report.severity} />
              {about && about.status !== "suspended" && (
                <PauseContact id={report.id} paused={about.contact_paused} />
              )}
              {about && about.status !== "suspended" && (
                <SuspendAccount id={report.id} name={about.name} />
              )}
              <ResolveReport id={report.id} />
            </>
          )}
        </div>
      </Card>
      <Card>
        <h2 className="mb-3 text-[17px] font-extrabold">{t("timeline")}</h2>
        <ol className="flex flex-col gap-3.5 border-l-2 border-line pl-4 text-sm">
          {report.events.map((item, index) => (
            <li key={index}>
              <p>
                <b>{event(item.kind)}</b>{" "}
                <span className="text-muted">
                  {[time(item.created_at), item.staff].filter(Boolean).join(" · ")}
                </span>
              </p>
              {item.note && (
                <p className="whitespace-pre-line">
                  {item.kind === "severity" ? t(`severities.${item.note as Severity}`) : item.note}
                </p>
              )}
            </li>
          ))}
        </ol>
      </Card>
    </div>
  );
}
