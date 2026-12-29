type Problem = {
  code: string;
  errors?: Record<string, string[]>;
  retry_after?: number;
  attempts_left?: number;
};

export class ApiError extends Error {
  constructor(readonly problem: Problem) {
    super(problem.code);
  }
}

const BASE = "/api/v1";

function csrfToken() {
  const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);
  return match && decodeURIComponent(match[1]);
}

function send(path: string, method: string, body: unknown) {
  return fetch(BASE + path, {
    method,
    headers: {
      Accept: "application/json",
      "Accept-Language": document.documentElement.lang,
      "X-XSRF-TOKEN": csrfToken() ?? "",
      // The browser sets the type itself when files are sent.
      ...(!(body instanceof FormData) && { "Content-Type": "application/json" }),
    },
    body:
      body === undefined || body instanceof FormData ? body : JSON.stringify(body),
  });
}

/** Sends a change to the API from the browser. Throws ApiError when refused. */
export async function apiSend<T = undefined>(
  method: "POST" | "PUT" | "PATCH" | "DELETE",
  path: string,
  body?: unknown,
): Promise<T> {
  try {
    if (!csrfToken()) await fetch(`${BASE}/csrf-cookie`);
    let response = await send(path, method, body);

    // The page was open longer than the session: get a new token and retry once.
    if (response.status === 419) {
      await fetch(`${BASE}/csrf-cookie`);
      response = await send(path, method, body);
    }
    const text = await response.text();
    if (response.ok && !text) return undefined as T;

    const json = JSON.parse(text);
    if (!response.ok) throw new ApiError(json as Problem);
    return json as T;
  } catch (error) {
    throw error instanceof ApiError ? error : new ApiError({ code: "offline" });
  }
}

export const apiPost = <T = undefined>(path: string, body?: unknown) =>
  apiSend<T>("POST", path, body);

/** Reads from the API in the browser, for help that follows what people type. */
export async function apiGet<T>(path: string, signal?: AbortSignal): Promise<T | null> {
  try {
    const response = await fetch(BASE + path, {
      signal,
      headers: { Accept: "application/json", "Accept-Language": document.documentElement.lang },
    });
    return response.ok ? ((await response.json()) as T) : null;
  } catch {
    return null;
  }
}
