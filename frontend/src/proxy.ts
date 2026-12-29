import { NextRequest, NextResponse } from "next/server";
import createMiddleware from "next-intl/middleware";
import { routing } from "./i18n/routing";

const API_URL = process.env.API_URL ?? "http://127.0.0.1:8000";

const handleLocale = createMiddleware(routing);

/** The API stores this on a new account, so staff see which adverts work. */
const SOURCE_COOKIE = "ILM_SOURCE";

/** What brought this visitor here, or nothing when it is unknown or already kept. */
function sourceOf({ nextUrl, headers, cookies }: NextRequest) {
  const kept = cookies.get(SOURCE_COOKIE)?.value;
  const query = nextUrl.searchParams;
  const find = (name: string, pattern: RegExp) => query.get(name)?.match(pattern)?.[0];
  const referral = find("ref", /^[A-Za-z0-9]{4,12}$/);
  const campaign = find("k", /^[a-z0-9-]{1,40}$/);
  // The first visit counts, but a personal invitation or an advert still gets its credit later.
  if (kept !== undefined && !referral && !campaign) return;

  const source = new URLSearchParams(kept);
  if (referral) source.set("r", referral);
  if (campaign) source.set("k", campaign);
  if (!source.has("c")) {
    const channel = channelOf(query, headers.get("referer"));
    if (channel) source.set("c", channel);
  }
  return source.toString();
}

function channelOf(query: URLSearchParams, referer: string | null) {
  const medium = query.get("utm_medium") ?? "";
  if (query.has("gclid") || /^(cpc|ppc|paid.*|ads?)$/i.test(medium)) return "ads";
  const from = query.get("utm_source") ?? (referer && URL.canParse(referer) ? new URL(referer).hostname : "");
  if (/(^|\.)(facebook|fb|messenger|instagram)(\.|$)/i.test(from)) return "facebook";
  if (/(^|\.)(google|bing|yahoo|duckduckgo)(\.|$)/i.test(from)) return "search";
}

export default function proxy(request: NextRequest) {
  const { pathname, search } = request.nextUrl;

  // The browser calls the API on the website's own address, so login cookies
  // stay first-party.
  if (pathname.startsWith("/api/")) {
    const headers = new Headers(request.headers);
    // Links that hide where they come from, such as files in a new tab, are still
    // ours: the API reads the login only when it knows the website. Changes always
    // name their origin themselves, and messages of payment companies never do.
    if (request.method === "GET" && !headers.has("referer") && !headers.has("origin")) {
      headers.set("referer", `${request.nextUrl.protocol}//${headers.get("host")}/`);
    }
    return NextResponse.rewrite(new URL(pathname + search, API_URL), { request: { headers } });
  }

  // Everyone starts in Bangla, whatever language their browser prefers.
  const headers = new Headers(request.headers);
  headers.set("accept-language", routing.defaultLocale);
  const response = handleLocale(new NextRequest(request, { headers }));
  const source = sourceOf(request);
  if (source) {
    response.cookies.set(SOURCE_COOKIE, source, {
      maxAge: 30 * 24 * 60 * 60,
      httpOnly: true,
      sameSite: "lax",
      secure: request.nextUrl.protocol === "https:",
      path: "/",
    });
  }
  return response;
}

export const config = {
  matcher: [
    "/api/:path*",
    // Skip Next.js internals and files with an extension.
    "/((?!_next|.*\\..*).*)",
  ],
};
