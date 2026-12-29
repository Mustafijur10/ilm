import "server-only";
import { cacheLife, cacheTag } from "next/cache";
import type { AreaNode } from "@/features/auth/register-form";
import type { SubjectOptions } from "@/features/tutors/types";
import { API_URL, timeLimit } from "@/lib/api-server";

async function read<T>(path: string, language: string): Promise<T> {
  const response = await fetch(`${API_URL}/api/v1${path}`, {
    headers: { Accept: "application/json", "Accept-Language": language },
    signal: timeLimit(10),
  });
  if (!response.ok) throw new Error(`API answered ${response.status} for ${path}`);
  return ((await response.json()) as { data: T }).data;
}

/** Cities, areas and sub-areas. Changes by staff show within a minute. */
export async function getAreas(language: string) {
  "use cache";
  cacheTag("catalog");
  cacheLife({ stale: 60, revalidate: 60, expire: 3_600 });
  return read<AreaNode[]>("/areas", language);
}

/** Skills, class levels and curricula. */
export async function getSubjects(language: string) {
  "use cache";
  cacheTag("catalog");
  cacheLife({ stale: 60, revalidate: 60, expire: 3_600 });
  return read<SubjectOptions>("/subjects", language);
}
