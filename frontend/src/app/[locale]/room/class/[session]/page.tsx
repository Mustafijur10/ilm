import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { getTranslations } from "next-intl/server";
import { Suspense } from "react";
import { LiveRoom } from "@/features/room/live-room";
import type { ClassRoomInfo } from "@/features/room/types";
import { apiAsVisitor, requireArea } from "@/lib/auth";
import { LEARNERS } from "@/lib/session";

type Props = PageProps<"/[locale]/room/class/[session]">;

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations("room");
  return { title: t("meta"), robots: { index: false } };
}

async function Room({ params, searchParams }: Props) {
  await requireArea([...LEARNERS, "tutor"], { waiting: true });
  const [{ session }, { enrolment }] = await Promise.all([params, searchParams]);
  const child = /^\d{1,12}$/.test(String(enrolment)) ? `?enrolment=${enrolment}` : "";
  const answer = /^\d{1,12}$/.test(session)
    ? await apiAsVisitor<{ data: ClassRoomInfo }>(`/class-sessions/${session}${child}`)
    : null;
  if (!answer) notFound();
  const { me, classroom_id } = answer.data;
  return <LiveRoom info={answer.data} back={me === null ? `/teacher/classrooms/${classroom_id}` : `/student/classes/${me}`} />;
}

export default function Page(props: Props) {
  return (
    <Suspense fallback={<div className="min-h-screen bg-[#071614]" />}>
      <Room {...props} />
    </Suspense>
  );
}
