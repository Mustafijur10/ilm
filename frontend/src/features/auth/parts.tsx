import type { ComponentProps, ReactNode } from "react";
import { Link } from "@/i18n/navigation";
import { cn } from "@/lib/cn";

/** `as="h2"` is for pages where the bar at the top already has the main heading. */
export function Heading({ title, text, as: Tag = "h1" }: { title: string; text?: ReactNode; as?: "h1" | "h2" }) {
  return (
    <div>
      <Tag className="text-[28px] leading-tight font-extrabold tracking-[-0.02em]">
        {title}
      </Tag>
      {text && <p className="mt-1.5 text-[15px] leading-normal text-muted">{text}</p>}
    </div>
  );
}

export function Notice({
  tone,
  children,
}: {
  tone: "error" | "success" | "info";
  children: ReactNode;
}) {
  return (
    <div
      role={tone === "error" ? "alert" : "status"}
      className={cn(
        "rounded-xl px-3.5 py-3 text-sm leading-normal",
        tone === "error" && "bg-danger-soft font-bold text-danger-ink",
        tone === "success" && "bg-success-soft font-bold text-success-ink",
        tone === "info" && "bg-primary-soft text-primary-ink",
      )}
    >
      {children}
    </div>
  );
}

export function TextLink({ className, ...props }: ComponentProps<typeof Link>) {
  return (
    <Link
      className={cn("font-extrabold text-primary hover:underline", className)}
      {...props}
    />
  );
}

export function BackLink(props: ComponentProps<typeof Link>) {
  return (
    <Link
      className="self-start py-1 text-sm font-bold text-muted hover:text-ink"
      {...props}
    />
  );
}
