import { redirect } from "next/navigation";
import { Suspense } from "react";
import { Skeleton } from "@/components/ui/display";
import { NewPasswordForm } from "@/features/auth/password-forms";
import { getAuthFlow } from "@/lib/auth";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("auth.reset.title");

async function Reset() {
  if (!(await getAuthFlow()).can_reset_password) redirect("/forgot-password");
  return <NewPasswordForm mode="reset" />;
}

export default function ResetPasswordPage() {
  return (
    <Suspense fallback={<Skeleton className="h-72" />}>
      <Reset />
    </Suspense>
  );
}
