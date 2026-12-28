import { useTranslations } from "next-intl";
import { ButtonLink } from "@/components/ui/button";

export default function NotFound() {
  const t = useTranslations("notFound");
  return (
    <div className="mx-auto flex max-w-md flex-col items-center gap-4 px-5 py-24 text-center">
      <h1 className="text-3xl font-extrabold">{t("title")}</h1>
      <p className="text-muted">{t("text")}</p>
      <ButtonLink href="/">{t("home")}</ButtonLink>
    </div>
  );
}
