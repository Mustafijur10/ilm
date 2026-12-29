import { pageMeta } from "@/features/content/meta";
import { PublishedPage } from "@/features/content/page-view";

export const generateMetadata = () => pageMeta("terms");

export default function TermsPage() {
  return <PublishedPage slug="terms" />;
}
