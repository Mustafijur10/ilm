import { redirect } from "next/navigation";
import { Suspense } from "react";
import { getCurrentUser } from "@/lib/auth";
import { homePath } from "@/lib/session";

async function Check() {
  // The form must still appear when the API cannot be reached.
  const user = await getCurrentUser().catch(() => null);
  if (user) redirect(homePath(user));
  return null;
}

export function SkipIfLoggedIn() {
  return (
    <Suspense>
      <Check />
    </Suspense>
  );
}
