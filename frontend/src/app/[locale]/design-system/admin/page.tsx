import { useTranslations } from "next-intl";
import { AppShell } from "@/components/shell/app-shell";
import { Samples } from "../samples";

const BASE = "/design-system/admin";

export default function AdminPreview() {
  const t = useTranslations("shell");
  return (
    <AppShell
      variant="admin"
      subtitle={t("admin")}
      section="Overview"
      title="Design system"
      hotline="[HOTLINE NUMBER]"
      user={{ name: "Sample admin", role: "Super admin", initials: "SA" }}
      groups={[
        {
          label: "Overview",
          items: [{ href: BASE, label: "Dashboard", icon: "dashboard" }],
        },
        {
          label: "Operations",
          items: [
            { href: `${BASE}/approvals`, label: "New user approvals", icon: "approvals", badge: 26 },
            { href: `${BASE}/tutors`, label: "Tutors & verification", icon: "people" },
          ],
        },
      ]}
    >
      <Samples />
    </AppShell>
  );
}
