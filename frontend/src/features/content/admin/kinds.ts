/** The texts of each kind, with the most characters the API accepts. */
export const KINDS = {
  faq: { fields: { question: 200, answer: 2000 }, groups: ["fees", "guardians", "tutors", "families"] },
  team: { fields: { name: 80, role: 120 }, groups: [] },
  milestone: { fields: { date: 40, title: 80, text: 300 }, groups: ["done", "planned"] },
} as const;
export type Kind = keyof typeof KINDS;
