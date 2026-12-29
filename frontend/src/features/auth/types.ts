export const ROLES = ["guardian", "tutor", "family", "consultant"] as const;
export type RegisterRole = (typeof ROLES)[number];
