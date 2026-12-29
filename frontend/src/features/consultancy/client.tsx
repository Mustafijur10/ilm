import { getLocale, getTranslations } from "next-intl/server";
import { ButtonLink } from "@/components/ui/button";
import { Card, EmptyState } from "@/components/ui/display";
import { Notice, TextLink } from "@/features/auth/parts";
import { When } from "@/features/classes/parts";
import { Stars } from "@/features/placements/parts";
import { apiAsVisitor } from "@/lib/auth";
import { formatMoney } from "@/lib/format";
import { CancelBooking, MoveBooking, RateBooking, ReportBooking } from "./client-actions";
import { About, BookingBadge } from "./parts";
import type { MyBooking } from "./types";

const passed = (moment: string) => Date.parse(moment) <= Date.now();

export async function MyConsultations() {
  const [t, reasons, locale, answer] = await Promise.all([
    getTranslations("consult.mine"),
    getTranslations("consult.reasons"),
    getLocale(),
    apiAsVisitor<{ data: MyBooking[]; rules: { cancel_hours: number } }>("/consult-bookings"),
  ]);
  if (!answer) return null;
  const book = (
    <ButtonLink href="/consultancy" className="self-start">
      {t("book")}
    </ButtonLink>
  );
  if (!answer.data.length) return <EmptyState title={t("empty")} text={t("emptyText")} action={book} />;
  const next = answer.data.filter(({ status }) => status === "held" || status === "confirmed").reverse();
  const past = answer.data.filter((item) => !next.includes(item));
  return (
    <>
      <div className="flex flex-wrap items-center justify-between gap-3">
        <p className="text-sm text-muted">{t("rule", { hours: answer.rules.cancel_hours })}</p>
        {book}
      </div>
      {([["next", next], ["past", past]] as const).map(
        ([key, bookings]) =>
          bookings.length > 0 && (
            <section key={key} className="flex flex-col gap-3.5" aria-label={t(key)}>
              <h2 className="text-[17px] font-extrabold">{t(key)}</h2>
              {bookings.map((booking) => (
                <Card key={booking.id} className="flex flex-col gap-3">
                  <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="min-w-0">
                      <p className="text-lg font-extrabold">
                        <When value={booking.starts_at} />
                      </p>
                      <p className="font-bold">
                        {booking.expert.name} <span className="font-normal text-muted">· {booking.category}</span>
                      </p>
                      <p className="text-[13px] text-muted">
                        <About booking={booking} /> · {formatMoney(booking.price_minor, "BDT", locale)} · {booking.reference}
                      </p>
                    </div>
                    <BookingBadge status={booking.status} />
                  </div>
                  {booking.moved_from && booking.status === "confirmed" && (
                    <p className="text-[13px] text-muted">
                      {t("moved")} <When value={booking.moved_from} />
                    </p>
                  )}
                  {booking.topic && (
                    <p className="text-sm break-words">
                      <b>{t("topic")}</b> {booking.topic}
                    </p>
                  )}
                  {booking.plan && (
                    <div className="rounded-2xl bg-primary-soft p-4 text-primary-ink">
                      <h3 className="text-sm font-extrabold">{t("plan")}</h3>
                      <p className="mt-1.5 text-sm leading-relaxed break-words whitespace-pre-line">{booking.plan}</p>
                    </div>
                  )}
                  {booking.dispute && (
                    <Notice tone="info">
                      {t("sent", { reason: reasons(booking.dispute.reason) })} {booking.dispute.answer ?? t("sentText")}
                    </Notice>
                  )}
                  <div className="flex flex-wrap items-center gap-2">
                    {booking.status === "held" && (
                      <ButtonLink href={`/checkout/${booking.order}`} size="sm">
                        {t("pay")}
                      </ButtonLink>
                    )}
                    {booking.open && (
                      <ButtonLink href={`/room/consult/${booking.id}`} size="sm">
                        {t("enter")}
                      </ButtonLink>
                    )}
                    {booking.may_change && (
                      <>
                        <MoveBooking id={booking.id} reference={booking.reference} />
                        <CancelBooking id={booking.id} starts={booking.starts_at} />
                      </>
                    )}
                    {booking.status === "completed" &&
                      (booking.rating === null ? (
                        <RateBooking id={booking.id} name={booking.expert.name} />
                      ) : (
                        <Stars rating={booking.rating} />
                      ))}
                    {booking.status === "completed" && (
                      <TextLink
                        href={`/consultancy?expert=${booking.expert.slug}#book`}
                        className="px-1 text-sm"
                        aria-label={t("againWith", { name: booking.expert.name })}
                      >
                        {t("again")}
                      </TextLink>
                    )}
                    {passed(booking.starts_at) && !booking.dispute && !["held", "cancelled"].includes(booking.status) && (
                      <ReportBooking id={booking.id} reference={booking.reference} />
                    )}
                  </div>
                </Card>
              ))}
            </section>
          ),
      )}
    </>
  );
}
