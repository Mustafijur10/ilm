import type { Metadata } from "next";
import { Hind_Siliguri, Plus_Jakarta_Sans, Poppins } from "next/font/google";
import { hasLocale } from "next-intl";
import { getTranslations } from "next-intl/server";
import { locale as getLocale } from "next/root-params";
import { notFound } from "next/navigation";
import { routing } from "@/i18n/routing";
import { Texts } from "@/i18n/texts";
import "../globals.css";

const jakarta = Plus_Jakarta_Sans({
  variable: "--font-jakarta",
  subsets: ["latin"],
});
const hind = Hind_Siliguri({
  variable: "--font-hind",
  subsets: ["bengali"],
  weight: ["400", "500", "600", "700"],
});
const poppins = Poppins({
  variable: "--font-poppins",
  subsets: ["latin"],
  weight: "700",
});

export function generateStaticParams() {
  return routing.locales.map((locale) => ({ locale }));
}

export async function generateMetadata(): Promise<Metadata> {
  const t = await getTranslations("meta");
  return {
    metadataBase: new URL(process.env.SITE_URL ?? "http://localhost:3000"),
    openGraph: { siteName: "ILM", images: ["/share.png"] },
    title: { default: t("title"), template: "%s · ILM" },
    description: t("description"),
  };
}

export default async function RootLayout({ children }: LayoutProps<"/[locale]">) {
  const locale = await getLocale();
  if (!hasLocale(routing.locales, locale)) notFound();

  return (
    <html
      lang={locale}
      className={`${jakarta.variable} ${hind.variable} ${poppins.variable} antialiased`}
    >
      <body>
        <Texts>{children}</Texts>
      </body>
    </html>
  );
}
