import { pageMeta } from "@/features/content/meta";
import { PublishedPage } from "@/features/content/page-view";

export const generateMetadata = () => pageMeta("code-of-conduct");

export default function CodeOfConductPage() {
  return <PublishedPage slug="code-of-conduct" />;
}
