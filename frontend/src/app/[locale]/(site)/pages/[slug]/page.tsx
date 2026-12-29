import { pageMeta } from "@/features/content/meta";
import { PublishedPage } from "@/features/content/page-view";

type Props = PageProps<"/[locale]/pages/[slug]">;

export const generateMetadata = async ({ params }: Props) => pageMeta((await params).slug);

/** Pages that staff added themselves. */
export default function CustomPage({ params }: Props) {
  return <PublishedPage slug={params.then(({ slug }) => slug)} />;
}
