import type { FeeRules } from "@/features/settings/fees-forms";

export const END_REASONS = ["finished", "not_satisfied", "not_paid", "schedule_changed", "other"] as const;
export const FEE_REASONS = ["not_paid", "ended_early", "lower_salary"] as const;

export type FeeState = "waiting" | "due" | "overdue" | "paused" | "paid" | "waived";

export type Placement = {
  id: number;
  reference: string;
  requirement: number;
  status: "proposed" | "active" | "ended" | "declined";
  title: string;
  area: string | null;
  /** Days since the first class; negative before it. */
  day: number;
  salary_minor: number;
  starts_on: string;
  first_salary_on: string | null;
  ended_on: string | null;
  end_reason: (typeof END_REASONS)[number] | null;
  tutor: { name: string; slug: string };
  review: { rating: number; comment: string | null } | null;
};

export type GuardianPlacement = Placement & { can_review: boolean; can_replace: boolean };

export type FeePlacement = Placement & {
  guardian: string;
  fee: {
    state: FeeState;
    amount_minor: number;
    agreed_minor: number;
    rate_percent: number;
    due_on: string | null;
    settled_on: string | null;
    /** The tutor asked for a lower fee and waits for our answer. */
    reviewing: boolean;
    answer: string | null;
  };
};

export type Dues = {
  rows: FeePlacement[];
  due_minor: number;
  due_count: number;
  next_due_on: string | null;
  waiting: number;
  paid_minor: number;
  paid_count: number;
  trusted: { done: number; needed: number; reached: boolean };
  paused: boolean;
  rules: FeeRules;
};
