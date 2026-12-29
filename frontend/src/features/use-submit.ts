"use client";

import { useEffect, useState, useSyncExternalStore } from "react";
import { useTranslations } from "next-intl";
import { ApiError } from "@/lib/api-client";

const never = () => () => {};

/** False until the page can react. Submitting earlier would lose what was typed. */
function useReady() {
  return useSyncExternalStore(
    never,
    () => true,
    () => false,
  );
}

/**
 * Runs a form action and turns API refusals into translated text.
 * The button stays busy after success, because a new page is on its way.
 */
export function useSubmit() {
  const t = useTranslations("errors");
  const ready = useReady();
  const [pending, setPending] = useState(false);
  const [error, setError] = useState<string>();
  const [fields, setFields] = useState<Record<string, string>>({});

  // Next.js keeps visited pages in memory. This runs when the page is left, so
  // the button is ready again for someone who comes back.
  useEffect(() => () => setPending(false), []);

  function describe({ problem }: ApiError) {
    const key = problem.code as Parameters<typeof t>[0];
    return t(t.has(key) ? key : "unknown", {
      minutes: Math.max(1, Math.ceil((problem.retry_after ?? 0) / 60)),
      seconds: problem.retry_after ?? 0,
      left: problem.attempts_left ?? 0,
    });
  }

  async function submit(action: () => Promise<unknown>, { stayBusy = true } = {}) {
    setPending(true);
    setError(undefined);
    setFields({});
    try {
      await action();
      if (!stayBusy) setPending(false);
      return true;
    } catch (caught) {
      setPending(false);
      if (!(caught instanceof ApiError)) throw caught;
      const errors = Object.entries(caught.problem.errors ?? {});
      if (errors.length) {
        setFields(Object.fromEntries(errors.map(([name, texts]) => [name, texts[0]])));
      } else {
        setError(describe(caught));
      }
      return false;
    }
  }

  return { submit, ready, pending, error, fields };
}

export function formValues(form: HTMLFormElement) {
  return Object.fromEntries(new FormData(form)) as Record<string, string>;
}
