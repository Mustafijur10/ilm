/** The week starts on Saturday here. 0 is Sunday, as in JavaScript. */
export const WEEK = [6, 0, 1, 2, 3, 4, 5];

export const SLOTS = ["morning", "afternoon", "evening"] as const;

/** Any date on this weekday, to write its name in the reader's language. */
export function dateOn(weekday: number) {
  return new Date(Date.UTC(2026, 0, 4 + weekday));
}
