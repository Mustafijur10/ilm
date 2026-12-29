import "server-only";
import { cookies } from "next/headers";
import { redirect } from "next/navigation";
import { getLocale } from "next-intl/server";
import { cache } from "react";
import {
  areaOf,
  homePath,
  isWaiting,
  type Area,
  type AuthFlow,
  type CurrentUser,
  type Permission,
} from "./session";
import { API_URL, timeLimit } from "@/lib/api-server";

const SITE_URL = process.env.SITE_URL ?? "http://localhost:3000";

/**
 * Calls the API as the visitor. Returns null for 401 and 404.
 * Server actions must pass a language, because they belong to no page.
 */
export async function apiAsVisitor<T>(
  path: string,
  language?: string,
): Promise<T | null> {
  const [jar, locale] = await Promise.all([cookies(), language ?? getLocale()]);
  const response = await fetch(`${API_URL}/api/v1${path}`, {
    cache: "no-store",
    headers: {
      Accept: "application/json",
      "Accept-Language": locale,
      Cookie: jar.toString(),
      // Tells the API that the request comes from our own website.
      Origin: SITE_URL,
    },
    signal: timeLimit(10),
  });
  if (response.status === 401 || response.status === 404) return null;
  if (!response.ok) throw new Error(`API answered ${response.status} for ${path}`);
  return (await response.json()) as T;
}

export const getCurrentUser = cache(async (): Promise<CurrentUser | null> => {
  const known = (await cookies())
    .getAll()
    .some(({ name }) => name === "ilm-session" || name.startsWith("remember_web"));
  if (!known) return null;
  return (await apiAsVisitor<{ data: CurrentUser }>("/auth/me"))?.data ?? null;
});

export async function getAuthFlow(): Promise<AuthFlow> {
  const flow = await apiAsVisitor<{ data: AuthFlow }>("/auth/otp");
  return flow?.data ?? { challenge: null, can_reset_password: false };
}

export type Access = {
  /** One of these is enough. */
  permission?: Permission[];
  /** Also open while the account waits for approval. */
  waiting?: boolean;
  /** Also open before a temporary password was replaced. */
  first?: boolean;
};

/**
 * Sends visitors who do not belong here to the right page. This keeps the
 * website tidy; the API checks every request again and is the real lock.
 * Without an area, the page is open to everyone who is logged in.
 */
export async function requireArea(
  area?: Area | Area[],
  { permission, waiting = false, first = false }: Access = {},
): Promise<CurrentUser> {
  const user = await getCurrentUser();
  if (!user) redirect(area === "admin" ? "/admin/login" : "/login");

  const home = homePath(user);
  const ready =
    (user.status === "active" || (waiting && isWaiting(user))) &&
    (first || !user.must_change_password);
  if (!ready || (area && ![area].flat().includes(areaOf(user)))) redirect(home);
  if (permission && !permission.some((item) => user.permissions.includes(item))) {
    redirect(home);
  }
  return user;
}
