export type Role =
  | "guardian"
  | "tutor"
  | "family"
  | "student"
  | "consultant"
  | "super_admin"
  | "operations"
  | "area_coordinator"
  | "finance"
  | "content_editor";

export type Permission =
  | "approve_users"
  | "verify_tutors"
  | "manage_placements"
  | "manage_classes"
  | "change_fees"
  | "approve_payouts"
  | "handle_reports"
  | "edit_pages"
  | "manage_catalog"
  | "manage_settings";

export type AccountStatus =
  | "pending_review"
  | "info_requested"
  | "active"
  | "rejected"
  | "suspended";

export type ReviewReason =
  | "false_information"
  | "duplicate"
  | "outside_area"
  | "unreachable";

export type CurrentUser = {
  id: number;
  name: string;
  role: Role;
  staff: boolean;
  status: AccountStatus;
  must_change_password: boolean;
  permissions: Permission[];
  review_reason: ReviewReason | null;
  offers_by_sms: boolean;
  unread_notifications: number;
};

export type Challenge = {
  id: number;
  purpose: "register" | "join" | "login" | "staff_login" | "reset_password";
  sent_to: string | null;
  expires_in: number;
  resend_in: number;
};

export type AuthFlow = {
  challenge: Challenge | null;
  can_reset_password: boolean;
};

const AREAS = {
  guardian: "/guardian",
  tutor: "/teacher",
  family: "/family",
  student: "/student",
  consultant: "/consultant",
} as const;

export type Area = keyof typeof AREAS | "admin";

/** People who can join live classes: students, and those who enrol their children. */
export const LEARNERS: Area[] = ["student", "guardian", "family"];

/** Accounts that staff have not finished reviewing. */
export function isWaiting(user: CurrentUser) {
  return user.status === "pending_review" || user.status === "info_requested";
}

export function areaOf(user: CurrentUser): Area {
  return user.staff ? "admin" : (user.role as keyof typeof AREAS);
}

/** Where a logged-in person belongs right now. */
export function homePath(user: CurrentUser): string {
  if (user.status !== "active") return "/account/pending";
  if (user.must_change_password) return "/set-password";
  const area = areaOf(user);
  return area === "admin" ? "/admin" : AREAS[area];
}
