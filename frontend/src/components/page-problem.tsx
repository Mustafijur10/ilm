"use client";

import { useTranslations } from "next-intl";
import { Button, ButtonLink } from "@/components/ui/button";

/** Shown when a page fails, for example because the API does not answer. The server logs the reason. */
export function PageProblem({ retry }: { retry: () => void }) {
  const t = useTranslations("problem");
  return (
    <div className="mx-auto flex max-w-md flex-col items-center gap-4 px-5 py-24 text-center">
      <h1 className="text-3xl font-extrabold">{t("title")}</h1>
      <p className="text-muted">{t("text")}</p>
      <div className="flex flex-wrap justify-center gap-3">
        <Button onClick={() => retry()}>{t("again")}</Button>
        <ButtonLink href="/" variant="outline">
          {t("home")}
        </ButtonLink>
      </div>
    </div>
  );
}
