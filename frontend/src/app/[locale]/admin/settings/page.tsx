import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { getTranslations } from "next-intl/server";
import { GatedShell } from "@/components/shell/gated-shell";
import { Skeleton } from "@/components/ui/display";
import { Tabs } from "@/components/ui/tabs";
import { CompanyForm } from "@/features/settings/company-form";
import {
  FeeRulesForm,
  PackagesForm,
  ReferralForm,
  SlabsForm,
  type FeeRules,
  type Pricing,
  type ReferralRules,
} from "@/features/settings/fees-forms";
import { PaymentsForm, type PaymentRules } from "@/features/settings/payments-form";
import {
  AreaGateForm,
  RegistrationForm,
  type AreaGate,
  type RegistrationRules,
} from "@/features/settings/registration-form";
import { Team, type TeamData } from "@/features/settings/team";
import { apiAsVisitor, getCurrentUser } from "@/lib/auth";
import { pageTitle } from "@/lib/page-title";
import type { Company } from "@/lib/site";

export const generateMetadata = pageTitle("shell.settings");

/** The page's own check already ran; an empty answer means the login just ended. */
async function load<T>(path: string) {
  const answer = await apiAsVisitor<{ data: T }>(path);
  if (!answer) throw new Error(`No answer for ${path}`);
  return answer.data;
}

async function Fees() {
  const [t, rules, pricing, payments, referrals] = await Promise.all([
    getTranslations("settings"),
    load<FeeRules>("/admin/settings/fees"),
    load<Pricing>("/admin/pricing"),
    load<PaymentRules>("/admin/settings/payments"),
    load<ReferralRules>("/admin/settings/referrals"),
  ]);
  return (
    <div className="flex flex-col gap-5">
      <p className="text-sm text-muted">{t("feesNote")}</p>
      <div className="grid items-start gap-5 xl:grid-cols-2">
        <SlabsForm slabs={pricing.slabs} />
        <FeeRulesForm rules={rules} />
        <PackagesForm packages={pricing.packages} />
        <PaymentsForm rules={payments} />
        <ReferralForm rules={referrals} />
      </div>
    </div>
  );
}

async function Settings() {
  const user = await getCurrentUser();
  if (!user) return null;
  const t = await getTranslations("settings");
  const fees = { id: "fees", label: t("tabs.fees"), content: <Fees /> };
  if (!user.permissions.includes("manage_settings")) {
    return <Tabs label={t("title")} tabs={[fees]} />;
  }

  const [company, registration, gate, team] = await Promise.all([
    load<Company>("/admin/settings/company"),
    load<RegistrationRules>("/admin/settings/registration"),
    load<AreaGate>("/admin/settings/areas"),
    apiAsVisitor<TeamData>("/admin/team"),
  ]);
  return (
    <Tabs
      label={t("title")}
      tabs={[
        {
          id: "company",
          label: t("tabs.company"),
          content: <CompanyForm company={company} />,
        },
        fees,
        {
          id: "team",
          label: t("tabs.team"),
          content: team && <Team {...team} ownId={user.id} />,
        },
        {
          id: "registration",
          label: t("tabs.registration"),
          content: (
            <div className="flex flex-col gap-5">
              <RegistrationForm rules={registration} />
              <AreaGateForm gate={gate} />
            </div>
          ),
        },
      ]}
    />
  );
}

export default function SettingsPage() {
  const t = useTranslations("shell");
  return (
    <GatedShell
      area="admin"
      permission={["manage_settings", "change_fees"]}
      section={t("website")}
      title={t("settings")}
    >
      <Suspense fallback={<Skeleton className="h-96" />}>
        <Settings />
      </Suspense>
    </GatedShell>
  );
}
