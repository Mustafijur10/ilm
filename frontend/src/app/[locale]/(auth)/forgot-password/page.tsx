import { ForgotForm } from "@/features/auth/password-forms";
import { SkipIfLoggedIn } from "@/features/auth/skip-if-logged-in";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("auth.forgot.title");

export default function ForgotPasswordPage() {
  return (
    <>
      <SkipIfLoggedIn />
      <ForgotForm />
    </>
  );
}
