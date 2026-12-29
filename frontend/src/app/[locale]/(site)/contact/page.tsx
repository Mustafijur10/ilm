import { pageMeta } from "@/features/content/meta";
import { PublishedPage } from "@/features/content/page-view";

export const generateMetadata = () => pageMeta("contact");

export default function ContactPage() {
  return <PublishedPage slug="contact" />;
}
