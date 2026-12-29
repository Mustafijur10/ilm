import { NextIntlClientProvider, type AbstractIntlMessages } from "next-intl";
import { getMessages } from "next-intl/server";
import type { ReactNode } from "react";
import { CLIENT_TEXTS, EVERYWHERE, type TextGroup } from "./client-texts";

/** Takes "pricingPage.calculator" and the like out of all texts. */
function pick(all: AbstractIntlMessages, paths: readonly string[]) {
  const picked: AbstractIntlMessages = {};
  for (const path of paths) {
    const keys = path.split(".");
    const last = keys.pop()!;
    let from = all;
    let to = picked;
    for (const key of keys) {
      from = from[key] as AbstractIntlMessages;
      to = (to[key] ??= {}) as AbstractIntlMessages;
    }
    to[last] = from[last];
  }
  return picked;
}

/** Gives the interactive parts of one folder their texts. */
export async function Texts({ group, children }: { group?: TextGroup; children: ReactNode }) {
  const paths = [...EVERYWHERE, ...(group ? CLIENT_TEXTS[group] : [])];
  return <NextIntlClientProvider messages={pick(await getMessages(), paths)}>{children}</NextIntlClientProvider>;
}
