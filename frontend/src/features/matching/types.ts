import type { Slot } from "@/features/tutors/types";

export type RequirementStatus =
  | "waitlisted"
  | "open"
  | "shortlisted"
  | "demo"
  | "started"
  | "closed";

export type Requirement = {
  id: number;
  reference: string;
  title: string;
  status: RequirementStatus;
  subjects: string[];
  class: string | null;
  curriculum: string | null;
  student_gender: "female" | "male";
  mode: "home" | "online";
  area: string | null;
  landmark: string | null;
  days: number[];
  slot: Slot;
  tutor_gender: "female" | "male" | null;
  salary_minor: number;
  start_date: string | null;
  note: string | null;
  created_at: string;
};

export type Demo = {
  starts_at: string;
  status: "proposed" | "accepted" | "declined" | "replaced";
  /** The reader proposed this time. */
  mine: boolean;
} | null;

export type ApplicationStatus = "applied" | "shortlisted" | "chosen" | "declined" | "withdrawn";

export type Application = {
  id: number;
  status: ApplicationStatus;
  source: "tutor" | "staff";
  message: string | null;
  match_percent: number;
  demo: Demo;
};

export type Fee = {
  salary_minor: number;
  rate_percent: number;
  fee_minor: number;
  keep_minor: number;
};

export const isActive = (status: RequirementStatus) => status !== "started" && status !== "closed";
export const sharesContact = (status: ApplicationStatus) =>
  status === "shortlisted" || status === "chosen";
