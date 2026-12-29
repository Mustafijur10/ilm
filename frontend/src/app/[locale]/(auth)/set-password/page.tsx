import { redirect } from "next/navigation";
import { Suspense } from "react";
import { Skeleton } from "@/components/ui/display";
import { NewPasswordForm } from "@/features/auth/password-forms";
import { getCurrentUser } from "@/lib/auth";
import { pageTitle } from "@/lib/page-title";
import { homePath } from "@/lib/session";

export const generateMetadata = pageTitle("auth.first.title");

async function FirstPassword() {
  const user = await getCurrentUser();
  if (!user) redirect("/login");
  if (!user.must_change_password) redirect(homePath(user));
  return <NewPasswordForm mode="first" />;
}

export default function SetPasswordPage() {
  return (
    <Suspense fallback={<Skeleton className="h-72" />}>
      <FirstPassword />
    </Suspense>
  );
}
