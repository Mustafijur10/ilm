import { Suspense } from "react";
import { getTranslations } from "next-intl/server";
import { LoginForm } from "@/features/auth/login-form";
import { Notice } from "@/features/auth/parts";
import { SkipIfLoggedIn } from "@/features/auth/skip-if-logged-in";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("auth.login.title");

async function ResetNotice({ searchParams }: Pick<PageProps<"/[locale]/login">, "searchParams">) {
  if ((await searchParams).reset !== "1") return null;
  const t = await getTranslations("auth.login");
  return <Notice tone="success">{t("resetDone")}</Notice>;
}

export default function LoginPage({ searchParams }: PageProps<"/[locale]/login">) {
  return (
    <>
      <SkipIfLoggedIn />
      <Suspense>
        <ResetNotice searchParams={searchParams} />
      </Suspense>
      <LoginForm />
    </>
  );
}
