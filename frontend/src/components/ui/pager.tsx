import { Link } from "@/i18n/navigation";

/** Links to the page before and after this one. */
export function Pager({
  current,
  last,
  href,
  labels,
}: {
  current: number;
  last: number;
  href: (page: number) => string;
  labels: { pages: string; previous: string; next: string };
}) {
  if (last <= 1) return null;
  return (
    <nav aria-label={labels.pages} className="flex justify-between text-sm font-bold">
      {current > 1 ? <Link href={href(current - 1)}>← {labels.previous}</Link> : <span />}
      {current < last && <Link href={href(current + 1)}>{labels.next} →</Link>}
    </nav>
  );
}
