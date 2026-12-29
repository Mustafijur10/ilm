import { pageMeta } from "@/features/content/meta";
import { PublishedPage } from "@/features/content/page-view";

export const generateMetadata = () => pageMeta("refund-policy");

export default function RefundPolicyPage() {
  return <PublishedPage slug="refund-policy" />;
}
