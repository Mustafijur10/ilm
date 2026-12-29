"use client";

import { useState } from "react";
import { useRouter } from "@/i18n/navigation";
import { useSubmit } from "./use-submit";

/** For forms that stay open: saves, says so, and reloads the page's data. */
export function useSave() {
  const router = useRouter();
  const { submit, ...state } = useSubmit();
  const [saved, setSaved] = useState(false);

  async function save(action: () => Promise<unknown>) {
    setSaved(false);
    const done = await submit(action, { stayBusy: false });
    if (done) {
      setSaved(true);
      router.refresh();
    }
    return done;
  }

  return { save, saved, ...state };
}
