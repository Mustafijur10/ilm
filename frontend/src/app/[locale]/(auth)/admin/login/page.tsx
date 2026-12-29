import { StaffLoginForm } from "@/features/auth/login-form";
import { SkipIfLoggedIn } from "@/features/auth/skip-if-logged-in";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("auth.staff.title");

export default function StaffLoginPage() {
  return (
    <>
      <SkipIfLoggedIn />
      <StaffLoginForm />
    </>
  );
}
