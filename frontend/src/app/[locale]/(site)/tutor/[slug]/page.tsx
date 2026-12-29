import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { getTranslations } from "next-intl/server";
import { cache, Suspense } from "react";
import { Skeleton } from "@/components/ui/display";
import { PublicProfile, type PublicTutor } from "@/features/search/public-profile";
import { apiAsVisitor } from "@/lib/auth";

type Props = PageProps<"/[locale]/tutor/[slug]">;

const getTutor = cache(async (slug: string) =>
  /^[a-z0-9-]+$/.test(slug)
    ? ((await apiAsVisitor<{ data: PublicTutor }>(`/tutors/${slug}`))?.data ?? null)
    : null,
);

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const [t, tutor] = await Promise.all([
    getTranslations("publicProfile"),
    params.then(({ slug }) => getTutor(slug)),
  ]);
  if (!tutor) return { title: t("meta"), robots: { index: false } };
  return {
    title: `${tutor.name} · ${tutor.subjects.slice(0, 3).join(", ")}`,
    description: tutor.headline ?? tutor.about?.slice(0, 160),
    openGraph: { images: [tutor.photo_url ?? "/share.png"] },
  };
}

async function Profile({ params }: Pick<Props, "params">) {
  const tutor = await getTutor((await params).slug);
  if (!tutor) notFound();
  return <PublicProfile tutor={tutor} />;
}

export default function TutorPage({ params }: Props) {
  return (
    <Suspense fallback={<Skeleton className="m-6 h-[900px]" />}>
      <Profile params={params} />
    </Suspense>
  );
}
