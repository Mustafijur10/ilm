import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { getTranslations } from "next-intl/server";
import { Suspense } from "react";
import { Skeleton } from "@/components/ui/display";
import { ClassPage } from "@/features/classes/class-page";
import { getClassroom } from "@/features/classes/load";

type Props = PageProps<"/[locale]/classes/[slug]">;

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const [t, classroom] = await Promise.all([
    getTranslations("classes"),
    params.then(({ slug }) => getClassroom(slug)),
  ]);
  if (!classroom) return { title: t("meta"), robots: { index: false } };
  return {
    title: `${classroom.title} · ${classroom.teacher.name}`,
    description: classroom.about?.slice(0, 160) ?? t("metaText"),
    openGraph: { images: ["/share.png"] },
  };
}

async function Content({ params }: Pick<Props, "params">) {
  const classroom = await getClassroom((await params).slug);
  if (!classroom) notFound();
  return <ClassPage classroom={classroom} />;
}

export default function Page({ params }: Props) {
  return (
    <Suspense fallback={<Skeleton className="m-6 h-[700px]" />}>
      <Content params={params} />
    </Suspense>
  );
}
