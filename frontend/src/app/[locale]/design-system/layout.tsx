import type { Metadata } from "next";
import { notFound } from "next/navigation";
import type { ReactNode } from "react";
import { Texts } from "@/i18n/texts";

export const metadata: Metadata = {
  title: "Design system",
  robots: { index: false },
};

/** Internal preview. Never set DESIGN_PREVIEW on the live server. */
export default function PreviewLayout({ children }: { children: ReactNode }) {
  if (process.env.DESIGN_PREVIEW !== "1") notFound();
  return <Texts group="design-system">{children}</Texts>;
}
