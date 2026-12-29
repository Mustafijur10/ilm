import { RegisterSection } from "@/features/auth/register-section";
import { SkipIfLoggedIn } from "@/features/auth/skip-if-logged-in";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("auth.register.title");

export default function RegisterPage({ searchParams }: PageProps<"/[locale]/register">) {
  return (
    <>
      <SkipIfLoggedIn />
      <RegisterSection searchParams={searchParams} />
    </>
  );
}
