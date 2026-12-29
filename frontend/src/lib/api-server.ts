/** Where the website's own server finds the API. */
export const API_URL = process.env.API_URL ?? "http://127.0.0.1:8000";

/**
 * Ends a request that takes too long. While developing it waits longer: PHP's
 * own server answers one request at a time, and first loads are slow.
 */
export const timeLimit = (seconds: number) =>
  AbortSignal.timeout(seconds * (process.env.NODE_ENV === "development" ? 6 : 1) * 1000);
