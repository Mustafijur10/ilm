import { pageMeta } from "@/features/content/meta";
import { PublishedPage } from "@/features/content/page-view";

export const generateMetadata = () => pageMeta("about");

export default function AboutPage() {
  return <PublishedPage slug="about" />;
}
