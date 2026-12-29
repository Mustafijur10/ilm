import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { OffersSwitch } from "@/features/notifications/offers-switch";
import { MyData } from "@/features/notifications/my-data";
import { NotificationList } from "@/features/notifications/notification-list";
import { getCurrentUser } from "@/lib/auth";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("shell.notifications");

async function Offers() {
  const user = await getCurrentUser();
  if (!user || user.staff) return null;
  return (
    <>
      <OffersSwitch on={user.offers_by_sms} />
      <MyData />
    </>
  );
}

export default function NotificationsPage({
  searchParams,
}: PageProps<"/[locale]/notifications">) {
  const t = useTranslations("shell");
  return (
    <GatedShell waiting title={t("notifications")}>
      <Suspense fallback={<Skeleton className="h-96" />}>
        <NotificationList searchParams={searchParams} />
        <Offers />
      </Suspense>
    </GatedShell>
  );
}
