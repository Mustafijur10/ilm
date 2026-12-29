import { useTranslations } from "next-intl";
import { AppShell } from "@/components/shell/app-shell";
import { Samples } from "../samples";

const BASE = "/design-system/account";

export default function AccountPreview() {
  const t = useTranslations("shell");
  return (
    <AppShell
      variant="account"
      subtitle={t("student")}
      section={t("student")}
      title="Design system"
      hotline="[HOTLINE NUMBER]"
      user={{ name: "Sample student", role: "Student", initials: "SS" }}
      groups={[
        {
          items: [
            { href: BASE, label: "Overview", icon: "dashboard" },
            { href: `${BASE}/classes`, label: "My classes", icon: "classes" },
            { href: `${BASE}/payments`, label: "Payments", icon: "payments", badge: 1 },
          ],
        },
      ]}
    >
      <Samples />
    </AppShell>
  );
}
