import { redirect } from "next/navigation";
import { Suspense } from "react";
import { Skeleton } from "@/components/ui/display";
import { VerifyForm } from "@/features/auth/verify-form";
import { getAuthFlow } from "@/lib/auth";
import { pageTitle } from "@/lib/page-title";

export const generateMetadata = pageTitle("auth.verify.title");

async function Verify() {
  const { challenge, can_reset_password } = await getAuthFlow();
  if (!challenge) redirect(can_reset_password ? "/reset-password" : "/login");
  // Next.js keeps visited pages in memory; the key gives each code a fresh form.
  return <VerifyForm key={challenge.id} challenge={challenge} />;
}

export default function VerifyPage() {
  return (
    <Suspense fallback={<Skeleton className="h-72" />}>
      <Verify />
    </Suspense>
  );
}
