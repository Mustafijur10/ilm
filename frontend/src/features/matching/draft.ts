import type { Values } from "./requirement-fields";

const KEY = "ilm-requirement";
const KEEP_MS = 7 * 24 * 60 * 60 * 1000;

export type Draft = { step: number; values: Values; saved: number };

/** Visitors must register before posting, so their answers wait in the browser. */
export function readDraft(): Draft | null {
  try {
    const draft = JSON.parse(localStorage.getItem(KEY) ?? "null") as Draft | null;
    if (draft && draft.values && Date.now() - draft.saved < KEEP_MS) return draft;
    localStorage.removeItem(KEY);
  } catch {
    // A browser without storage simply has no draft.
  }
  return null;
}

export function saveDraft(step: number, values: Values) {
  try {
    localStorage.setItem(KEY, JSON.stringify({ step, values, saved: Date.now() }));
  } catch {
    // The form still works; it only starts empty next time.
  }
}

export function clearDraft() {
  try {
    localStorage.removeItem(KEY);
  } catch {
    // Nothing was stored.
  }
}
