import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { getTranslations } from "next-intl/server";
import { Suspense } from "react";
import { ConsultRoom } from "@/features/consultancy/consult-room";
import type { ConsultRoomInfo } from "@/features/consultancy/types";
import { apiAsVisitor, requireArea } from "@/lib/auth";
import { LEARNERS } from "@/lib/session";

type Props = PageProps<"/[locale]/room/consult/[booking]">;

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations("consult.room");
  return { title: t("meta"), robots: { index: false } };
}

async function Room({ params }: Props) {
  await requireArea([...LEARNERS, "tutor", "consultant"], { waiting: true });
  const { booking } = await params;
  const answer = /^\d{1,12}$/.test(booking)
    ? await apiAsVisitor<{ data: ConsultRoomInfo }>(`/consult-bookings/${booking}`)
    : null;
  if (!answer) notFound();
  return <ConsultRoom info={answer.data} />;
}

export default function Page(props: Props) {
  return (
    <Suspense fallback={<div className="min-h-screen bg-[#071614]" />}>
      <Room {...props} />
    </Suspense>
  );
}
