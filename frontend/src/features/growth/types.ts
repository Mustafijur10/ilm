export const CHANNELS = ["search", "facebook", "referral", "partner", "ads", "sms", "phone"] as const;
export type Channel = (typeof CHANNELS)[number];

export const CATEGORIES = ["salaries", "coordinators", "marketing", "software", "office", "other"] as const;
export type Category = (typeof CATEGORIES)[number];

export const INCOME = ["placement_income", "matching_income", "class_income", "academy_income", "consult_income"] as const;
export const COSTS = [
  "cost_salaries",
  "cost_coordinators",
  "cost_marketing",
  "referral_costs",
  "cost_software",
  "gateway_fees",
  "cost_office",
  "cost_other",
] as const;
export type Income = Record<(typeof INCOME)[number], number>;
export type Costs = Record<(typeof COSTS)[number], number>;

export const METHODS = ["bank", "bkash", "nagad", "card", "cash"] as const;
