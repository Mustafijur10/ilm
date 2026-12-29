import { Link } from "@/i18n/navigation";
import { cn } from "@/lib/cn";

/** Tabs where each one is its own address. */
export function LinkTabs({
  label,
  tabs,
  current,
}: {
  label: string;
  tabs: { id: string; href: string; label: string }[];
  current: string;
}) {
  return (
    <nav
      aria-label={label}
      className="flex max-w-full gap-1 self-start overflow-x-auto rounded-xl border border-line bg-surface p-1"
    >
      {tabs.map((tab) => (
        <Link
          key={tab.id}
          href={tab.href}
          aria-current={tab.id === current ? "page" : undefined}
          className={cn(
            "flex min-h-10 items-center rounded-[10px] px-3.5 text-sm font-bold whitespace-nowrap",
            tab.id === current ? "bg-primary text-on-primary" : "text-muted",
          )}
        >
          {tab.label}
        </Link>
      ))}
    </nav>
  );
}
