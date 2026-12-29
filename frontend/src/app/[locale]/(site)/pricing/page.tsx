import { pageMeta } from "@/features/content/meta";
import { PublishedPage } from "@/features/content/page-view";

export const generateMetadata = () => pageMeta("pricing");

export default function PricingPage() {
  return <PublishedPage slug="pricing" />;
}
