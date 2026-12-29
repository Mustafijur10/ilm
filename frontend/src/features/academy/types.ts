import type { Time } from "@/features/classes/types";
import type { Currency } from "@/features/checkout/types";

/** Country code to the clocks used there. */
export type Zones = Record<string, string[]>;

export type Course = { id: number; slug: string; topic: "quran" | "language" | "school"; title: string; body: string; ages: string };
export type Plan = {
  id: number;
  name: string;
  days_per_week: number;
  classes: number;
  minutes: number;
  price_minor: number;
  features: string[];
  is_popular: boolean;
};
export type SessionStatus = "planned" | "done" | "missed" | "teacher_missed" | "cancelled";

export type Subscription = {
  id: number;
  student_name: string;
  student_age: number;
  country: string;
  timezone: string;
  meeting_link: string;
  currency: Currency;
  price_minor: number;
  classes: number;
  minutes: number;
  status: "waiting" | "active" | "ended";
  end_reason: "left" | "not_paid" | null;
  course: string;
  plan: string;
  teacher: { id: number; name: string };
  family: string;
  left: number;
  times: Time[];
};
