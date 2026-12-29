import type { ReactNode } from "react";
import { Texts } from "@/i18n/texts";

export default function Layout({ children }: { children: ReactNode }) {
  return <Texts group="(site)/post-requirement">{children}</Texts>;
}
