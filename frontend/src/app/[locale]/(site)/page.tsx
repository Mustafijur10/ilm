import { pageMeta } from "@/features/content/meta";
import { PublishedPage } from "@/features/content/page-view";

export const generateMetadata = () => pageMeta("home", true);

export default function HomePage() {
  return <PublishedPage slug="home" />;
}
