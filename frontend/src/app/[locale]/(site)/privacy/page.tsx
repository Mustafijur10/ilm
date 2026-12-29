import { pageMeta } from "@/features/content/meta";
import { PublishedPage } from "@/features/content/page-view";

export const generateMetadata = () => pageMeta("privacy");

export default function PrivacyPage() {
  return <PublishedPage slug="privacy" />;
}
