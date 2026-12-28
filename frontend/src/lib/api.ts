import "server-only";

const API_URL = process.env.API_URL ?? "http://127.0.0.1:8000";

export type Health = {
  status: "ok" | "degraded";
  checks: { database: boolean };
};

/** Returns null when the API cannot be reached or answers unexpectedly. */
export async function getHealth(): Promise<Health | null> {
  try {
    const response = await fetch(`${API_URL}/api/v1/health`, {
      cache: "no-store",
      headers: { Accept: "application/json" },
      signal: AbortSignal.timeout(5000),
    });

    // 503 still carries a health body describing what is down.
    if (!response.ok && response.status !== 503) return null;

    const body = (await response.json()) as { data?: Health };
    return body.data ?? null;
  } catch {
    return null;
  }
}
