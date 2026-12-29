import type { NextConfig } from "next";
import createNextIntlPlugin from "next-intl/plugin";

/** Sent with every page: nobody can show ILM inside another site or load it without HTTPS. */
const SAFETY = [
  { key: "Content-Security-Policy", value: "frame-ancestors 'none'; object-src 'none'; base-uri 'self'" },
  { key: "X-Frame-Options", value: "DENY" },
  { key: "X-Content-Type-Options", value: "nosniff" },
  { key: "Referrer-Policy", value: "strict-origin-when-cross-origin" },
  { key: "Permissions-Policy", value: "camera=(self), microphone=(self), display-capture=(self), geolocation=()" },
  // Browsers ignore this on http://localhost.
  { key: "Strict-Transport-Security", value: "max-age=31536000" },
];

const nextConfig: NextConfig = {
  // Browser tests use their own build, so they never disturb a running site.
  distDir: process.env.NEXT_DIST_DIR ?? ".next",
  poweredByHeader: false,
  headers: async () => [{ source: "/:path*", headers: SAFETY }],
  cacheComponents: true,
  partialPrefetching: true,
  // Tutors upload videos up to 25 MB through the website to the API.
  experimental: { proxyClientMaxBodySize: "30mb" },
  turbopack: {
    rules: {
      "*.css": {
        loaders: ["@tailwindcss/turbopack"],
        as: "*.css",
      },
    },
  },
};

export default createNextIntlPlugin("./src/i18n/request.ts")(nextConfig);
