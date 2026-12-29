import "server-only";
import { cacheLife, cacheTag } from "next/cache";
import { API_URL, timeLimit } from "@/lib/api-server";

export type Company = {
  name: string;
  hotline: string;
  whatsapp: string;
  support_email: string;
  safety_line: string;
  address: string;
  trade_license: string;
};

type Site = { company: Company; require_email: boolean };

/** Used only while the API cannot be reached, for example during a build. */
let lastKnown: Site = {
  company: {
    name: "ILM",
    hotline: "[HOTLINE NUMBER]",
    whatsapp: "[WHATSAPP NUMBER]",
    support_email: "[SUPPORT EMAIL]",
    safety_line: "[SAFETY NUMBER]",
    address: "[OFFICE ADDRESS]",
    trade_license: "[NUMBER]",
  },
  require_email: false,
};

/** Company details from admin settings. Saving them refreshes every page. */
export async function getSite(): Promise<Site> {
  "use cache";
  cacheTag("site");
  cacheLife({ stale: 60, revalidate: 60, expire: 86_400 });
  try {
    const response = await fetch(`${API_URL}/api/v1/site`, {
      headers: { Accept: "application/json" },
      signal: timeLimit(5),
    });
    if (response.ok) lastKnown = ((await response.json()) as { data: Site }).data;
  } catch {
    // Keep showing what we know.
  }
  return lastKnown;
}
