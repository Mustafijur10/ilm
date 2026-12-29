import type { MetadataRoute } from "next";

const SITE_URL = process.env.SITE_URL ?? "http://localhost:3000";

export default function robots(): MetadataRoute.Robots {
  return {
    rules: {
      userAgent: "*",
      allow: "/",
      disallow: [
        "/admin",
        "/api/",
        "/account",
        "/checkout",
        "/consultant",
        "/design-system",
        "/family",
        "/guardian",
        "/notifications",
        "/student",
        "/teacher",
      ],
    },
    sitemap: `${SITE_URL}/sitemap.xml`,
  };
}
