"use server";

import { updateTag } from "next/cache";
import { apiAsVisitor } from "./auth";
import type { CurrentUser } from "./session";

async function isStaff() {
  return !!(await apiAsVisitor<{ data: CurrentUser }>("/auth/me", "en"))?.data.staff;
}

/** Shows new company details on every page at once, after staff saved them. */
export async function refreshSite() {
  if (await isStaff()) updateTag("site");
}

/** The same for pages, banners and prices. */
export async function refreshContent() {
  if (await isStaff()) updateTag("content");
}
