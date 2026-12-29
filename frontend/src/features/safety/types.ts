export const REPORT_TYPES = [
  "safety",
  "fee_dispute",
  "missed_classes",
  "fake_profile",
  "guardian_conduct",
  "advance_fee",
  "other",
] as const;
export type ReportType = (typeof REPORT_TYPES)[number];

export type Person = { key: string; name: string; placement: string | null };

export type SentReport = {
  reference: string;
  type: ReportType;
  created_at: string;
  resolved_at: string | null;
  answer: string | null;
};
