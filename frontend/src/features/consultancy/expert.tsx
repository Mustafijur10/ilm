import { notFound } from "next/navigation";
import { getLocale, getTranslations } from "next-intl/server";
import { ButtonLink } from "@/components/ui/button";
import { Card, DataTable, StatCard } from "@/components/ui/display";
import { BackLink, Notice, TextLink } from "@/features/auth/parts";
import { When } from "@/features/classes/parts";
import { Stars } from "@/features/placements/parts";
import { apiAsVisitor } from "@/lib/auth";
import { formatNumber } from "@/lib/format";
import { CancelBooking, ReportBooking } from "./client-actions";
import { NotesForm } from "./expert-actions";
import { CredentialsCard, ProfileForm, TimesForm, type ExpertProfile } from "./profile-forms";
import { About, BookingBadge, ExpertBadge } from "./parts";
import type { ConsultantStatus, ExpertBooking } from "./types";

type Overview = {
  status: ConsultantStatus;
  staff_note: string | null;
  stats: { upcoming: number; completed: number; rating: number | null; reviews: number };
  next: ExpertBooking[];
  past: ExpertBooking[];
};

export async function ConsultantOverview() {
  const [t, locale, answer] = await Promise.all([
    getTranslations("consultant"),
    getLocale(),
    apiAsVisitor<{ data: Overview }>("/consultant/bookings"),
  ]);
  if (!answer) return null;
  const { status, staff_note, stats, next, past } = answer.data;
  const number = (value: number) => formatNumber(value, locale);
  const file = (booking: ExpertBooking) => (
    <TextLink href={`/consultant/bookings/${booking.id}`} aria-label={t("fileOf", { name: booking.client })}>
      {t("file")}
    </TextLink>
  );
  return (
    <>
      {status !== "verified" && (
        <Card className="flex flex-col items-start gap-3">
          <ExpertBadge status={status} />
          <p className="leading-relaxed">{t(`state.${status}`)}</p>
          {staff_note && <Notice tone="info">{staff_note}</Notice>}
          {(status === "draft" || status === "returned") && (
            <ButtonLink href="/consultant/profile">{t("complete")}</ButtonLink>
          )}
        </Card>
      )}
      <div className="grid gap-4 sm:grid-cols-3">
        <StatCard label={t("upcoming")} value={number(stats.upcoming)} />
        <StatCard label={t("completed")} value={number(stats.completed)} />
        <StatCard
          label={t("rating")}
          value={stats.rating === null ? "—" : formatNumber(stats.rating, locale, 1)}
          note={t("reviews", { count: stats.reviews })}
        />
      </div>
      <Card>
        <h2 className="text-[17px] font-extrabold">{t("next")}</h2>
        {next.length ? (
          <ul className="divide-y divide-line">
            {next.map((booking) => (
              <li key={booking.id} className="flex flex-wrap items-center gap-3 py-3.5 text-sm">
                <span className="min-w-0 flex-[1_1_220px]">
                  <b className="block text-[15px]">
                    <When value={booking.starts_at} />
                  </b>
                  {booking.client} · {booking.category}
                  <span className="block text-[13px] text-muted">
                    <About booking={booking} />
                  </span>
                </span>
                {booking.open && (
                  <ButtonLink href={`/room/consult/${booking.id}`} size="sm">
                    {t("enter")}
                  </ButtonLink>
                )}
                {file(booking)}
                <CancelBooking id={booking.id} starts={booking.starts_at} expert />
              </li>
            ))}
          </ul>
        ) : (
          <p className="py-3 text-sm text-muted">{t("none")}</p>
        )}
      </Card>
      {past.length > 0 && (
        <DataTable
          caption={t("past")}
          rows={past}
          rowKey={(row) => String(row.id)}
          columns={[
            { key: "when", header: t("columns.when"), cell: (row) => <When value={row.starts_at} /> },
            { key: "client", header: t("columns.client"), cell: (row) => row.client },
            { key: "kind", header: t("columns.kind"), cell: (row) => <About booking={row} /> },
            { key: "status", header: t("columns.status"), cell: (row) => <BookingBadge status={row.status} /> },
            {
              key: "rating",
              header: t("columns.rating"),
              cell: (row) => (row.rating === null ? "—" : <Stars rating={row.rating} />),
            },
            {
              key: "action",
              header: t("columns.notes"),
              cell: (row) => (
                <span className="flex flex-wrap items-center gap-2">
                  {file(row)}
                  {!row.has_note && <span className="text-[13px] text-muted">{t("noNote")}</span>}
                </span>
              ),
            },
          ]}
        />
      )}
    </>
  );
}

type File = ExpertBooking & {
  topic: string | null;
  note: string | null;
  plan: string | null;
  comment: string | null;
  before: { id: number; starts_at: string; note: string | null; plan: string | null }[];
};

export async function ClientFile({ params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;
  const [t, answer] = await Promise.all([
    getTranslations("consultant"),
    /^\d{1,12}$/.test(id) ? apiAsVisitor<{ data: File }>(`/consultant/bookings/${id}`) : null,
  ]);
  if (!answer) notFound();
  const { data: file } = answer;
  return (
    <>
      <BackLink href="/consultant">← {t("back")}</BackLink>
      <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
        <Card className="flex flex-col gap-5">
          <Notice tone="info">{t("private")}</Notice>
          <NotesForm id={file.id} note={file.note} plan={file.plan} />
        </Card>
        <div className="flex min-w-0 flex-col gap-5">
          <Card className="flex flex-col items-start gap-3">
            <BookingBadge status={file.status} />
            <div>
              <h2 className="text-lg font-extrabold">{file.client}</h2>
              <p className="text-sm font-bold">
                <When value={file.starts_at} />
              </p>
              <p className="text-[13px] text-muted">
                <About booking={file} /> · {file.reference}
              </p>
            </div>
            <div>
              <h3 className="text-sm font-extrabold">{t("topic")}</h3>
              <p className="mt-1 text-sm leading-relaxed break-words whitespace-pre-line">{file.topic ?? t("noTopic")}</p>
            </div>
            {file.rating !== null && (
              <div>
                <Stars rating={file.rating} />
                {file.comment && <p className="mt-1 text-sm break-words">{file.comment}</p>}
              </div>
            )}
            {file.open && <ButtonLink href={`/room/consult/${file.id}`}>{t("enter")}</ButtonLink>}
            {!file.disputed && ["completed", "no_show", "expert_missed"].includes(file.status) && (
              <ReportBooking id={file.id} reference={file.reference} expert />
            )}
          </Card>
          {file.before.length > 0 && (
            <Card className="flex flex-col gap-3">
              <h2 className="text-[17px] font-extrabold">{t("before")}</h2>
              {file.before.map((old) => (
                <details key={old.id} className="border-t border-line pt-3 text-sm">
                  <summary className="cursor-pointer font-bold">
                    <When value={old.starts_at} />
                  </summary>
                  <p className="mt-2 break-words whitespace-pre-line">{old.note ?? t("noNote")}</p>
                  {old.plan && (
                    <p className="mt-2 break-words whitespace-pre-line text-muted">
                      <b>{t("plan")}:</b> {old.plan}
                    </p>
                  )}
                </details>
              ))}
            </Card>
          )}
        </div>
      </div>
    </>
  );
}

export async function ConsultantProfile() {
  const answer = await apiAsVisitor<{ data: ExpertProfile }>("/consultant/profile");
  if (!answer) return null;
  const { data: profile } = answer;
  return (
    <>
      <ProfileForm profile={profile} />
      <TimesForm times={profile.times} daysOff={profile.days_off} />
      <CredentialsCard profile={profile} />
    </>
  );
}
