"use client";

import type { MouseEvent, ReactNode } from "react";
import { useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { useSave } from "@/features/use-save";
import { Link, useRouter } from "@/i18n/navigation";
import { apiPost } from "@/lib/api-client";

/** Opens the page a message is about, and marks the message as read. */
export function NotificationLink({
  id,
  path,
  read,
  className,
  children,
}: {
  id: number;
  path: string;
  read: boolean;
  className: string;
  children: ReactNode;
}) {
  const router = useRouter();

  async function open(event: MouseEvent) {
    // A new tab, for example, is left to the browser.
    if (read || event.ctrlKey || event.metaKey || event.shiftKey) return;
    event.preventDefault();
    // The page still opens when marking fails; the message then stays new.
    await apiPost(`/notifications/${id}/read`).catch(() => undefined);
    router.push(path);
    router.refresh();
  }

  return (
    <Link href={path} onClick={open} className={className}>
      {children}
    </Link>
  );
}

export function MarkAllButton() {
  const t = useTranslations("notifications");
  const { save, ready, pending, error } = useSave();
  return (
    <div className="flex flex-wrap items-center justify-end gap-3">
      {error && (
        <p role="alert" className="text-sm font-semibold text-danger-ink">
          {error}
        </p>
      )}
      <Button
        variant="outline"
        disabled={!ready || pending}
        onClick={() => save(() => apiPost("/notifications/read"))}
      >
        {t("markAll")}
      </Button>
    </div>
  );
}
