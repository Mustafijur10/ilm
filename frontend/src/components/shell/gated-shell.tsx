import { getTranslations } from "next-intl/server";
import { Suspense, type ReactNode } from "react";
import { requireArea, type Access } from "@/lib/auth";
import { areaOf, isWaiting, type Area, type CurrentUser, type Permission } from "@/lib/session";
import { initials } from "@/lib/format";
import { getSite } from "@/lib/site";
import { AppShell, type NavGroup, type NavItem } from "./app-shell";

type Props = Access & {
  /** Leave out for pages that every logged-in person has. */
  area?: Area | Area[];
  /** The name of the dashboard, unless the page says otherwise. */
  section?: string;
  title: string;
  children: ReactNode;
};

const HOME = {
  guardian: "/guardian",
  tutor: "/teacher",
  family: "/family",
  student: "/student",
  consultant: "/consultant",
  admin: "/admin",
} as const;

/** Each step adds its pages here. Staff see only what they may open. */
async function navigation(area: Area, user: CurrentUser): Promise<NavGroup[]> {
  const t = await getTranslations("shell");
  if (area === "student") {
    return [
      {
        items: [
          { href: "/student", label: t("overview"), icon: "dashboard" },
          { href: "/student/classes", label: t("myClasses"), icon: "classes" },
          { href: "/student/schedule", label: t("schedule"), icon: "calendar" },
          { href: "/student/notes", label: t("notes"), icon: "document" },
          { href: "/consultations", label: t("consultations"), icon: "chat" },
          { href: "/student/payments", label: t("receipts"), icon: "payments" },
          { href: "/student/profile", label: t("studentProfile"), icon: "user" },
          { href: "/refer", label: t("refer"), icon: "megaphone" },
        ],
      },
    ];
  }
  if (area !== "admin") {
    const home: NavItem = isWaiting(user)
      ? { href: "/account/pending", label: t("review"), icon: "approvals" }
      : { href: HOME[area], label: t("overview"), icon: "dashboard" };
    const waiting = isWaiting(user);
    const pages: NavItem[] =
      area === "tutor"
        ? [
            ...(waiting
              ? []
              : ([
                  { href: "/teacher/jobs", label: t("jobs"), icon: "search" },
                  { href: "/teacher/placements", label: t("applications"), icon: "placements" },
                  { href: "/teacher/dues", label: t("dues"), icon: "payments" },
                  { href: "/teacher/classrooms", label: t("classrooms"), icon: "classes" },
                  { href: "/teacher/students", label: t("students"), icon: "people" },
                  { href: "/teacher/schedule", label: t("schedule"), icon: "calendar" },
                  { href: "/teacher/notes", label: t("notes"), icon: "requirements" },
                  { href: "/teacher/academy", label: t("academy"), icon: "play" },
                  { href: "/teacher/earnings", label: t("earnings"), icon: "finance" },
                ] satisfies NavItem[])),
            { href: "/teacher/profile", label: t("myProfile"), icon: "user" },
            { href: "/teacher/verification", label: t("verification"), icon: "shield" },
          ]
        : area === "guardian"
          ? [
              ...(waiting
                ? ([
                    { href: "/guardian", label: t("myRequirements"), icon: "requirements" },
                  ] satisfies NavItem[])
                : ([
                    { href: "/guardian/placements", label: t("placements"), icon: "placements" },
                  ] satisfies NavItem[])),
              { href: "/post-requirement", label: t("post"), icon: "document" },
              { href: "/student/classes", label: t("liveClasses"), icon: "classes" },
            ]
          : area === "family"
            ? [
                { href: "/family/plan", label: t("familyPlan"), icon: "payments" },
                { href: "/student/classes", label: t("liveClasses"), icon: "classes" },
              ]
            : [
                { href: "/consultant/profile", label: t("myProfile"), icon: "user" },
                { href: "/consultant/earnings", label: t("earnings"), icon: "finance" },
              ];
    if (area !== "consultant") pages.push({ href: "/consultations", label: t("consultations"), icon: "chat" });
    pages.push({ href: "/refer", label: t("refer"), icon: "megaphone" });
    return [{ items: [home, ...pages] }];
  }
  const can = (...any: Permission[]) =>
    any.some((permission) => user.permissions.includes(permission));
  const groups: NavGroup[] = [
    {
      label: t("overview"),
      items: [{ href: "/admin", label: t("dashboard"), icon: "dashboard" }],
    },
  ];
  const operations: NavItem[] = [];
  if (can("approve_users")) {
    operations.push({ href: "/admin/approvals", label: t("approvals"), icon: "approvals" });
  }
  if (can("verify_tutors")) {
    operations.push({ href: "/admin/tutors", label: t("tutors"), icon: "people" });
  }
  if (can("manage_placements")) {
    operations.push({ href: "/admin/requirements", label: t("requirements"), icon: "requirements" });
    operations.push({ href: "/admin/placements", label: t("placementsAdmin"), icon: "placements" });
  }
  if (can("manage_classes", "approve_payouts")) {
    operations.push({ href: "/admin/classes", label: t("classesAdmin"), icon: "classes" });
  }
  if (can("manage_classes", "change_fees")) {
    operations.push({ href: "/admin/academy", label: t("academyAdmin"), icon: "play" });
    operations.push({ href: "/admin/consultancy", label: t("consultancyAdmin"), icon: "chat" });
  }
  if (can("manage_classes")) {
    operations.push({ href: "/admin/access", label: t("access"), icon: "key" });
  }
  const money: NavItem[] = [];
  if (can("approve_payouts")) {
    money.push({ href: "/admin/payments", label: t("payments"), icon: "payments" });
    money.push({ href: "/admin/finance", label: t("finance"), icon: "finance" });
  }
  const trust: NavItem[] = can("handle_reports")
    ? [
        { href: "/admin/reports", label: t("reports"), icon: "shield" },
        { href: "/admin/messages", label: t("messages"), icon: "chat" },
      ]
    : [];
  const website: NavItem[] = [];
  if (can("edit_pages")) {
    website.push({ href: "/admin/banners", label: t("banners"), icon: "image" });
    website.push({ href: "/admin/pages", label: t("pages"), icon: "document" });
    website.push({ href: "/admin/marketing", label: t("marketing"), icon: "megaphone" });
  }
  if (can("manage_catalog")) {
    website.push({ href: "/admin/catalog", label: t("catalog"), icon: "map" });
  }
  if (can("manage_settings", "change_fees")) {
    website.push({ href: "/admin/settings", label: t("settings"), icon: "settings" });
  }
  if (operations.length) groups.push({ label: t("operations"), items: operations });
  if (money.length) groups.push({ label: t("money"), items: money });
  if (trust.length) groups.push({ label: t("trust"), items: trust });
  if (website.length) groups.push({ label: t("website"), items: website });
  return groups;
}

async function Gate({ area: only, permission, waiting, section, title, children }: Props) {
  // The children are not even rendered for people who do not belong here.
  const user = await requireArea(only, { permission, waiting });
  const area = areaOf(user);
  const [t, roles, groups, { company }] = await Promise.all([
    getTranslations("shell"),
    getTranslations("roles"),
    navigation(area, user),
    getSite(),
  ]);

  return (
    <AppShell
      variant={area === "admin" ? "admin" : "account"}
      subtitle={t(area)}
      section={section ?? t(area)}
      title={title}
      groups={groups}
      hotline={company.hotline}
      unread={user.unread_notifications}
      user={{
        name: user.name,
        role: roles(user.role),
        initials: initials(user.name),
      }}
    >
      {children}
    </AppShell>
  );
}

/** The dashboard frame for one kind of user. */
export function GatedShell(props: Props) {
  return (
    <Suspense fallback={<div aria-busy="true" className="min-h-screen bg-canvas" />}>
      <Gate {...props} />
    </Suspense>
  );
}
