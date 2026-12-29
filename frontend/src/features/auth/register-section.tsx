import { Suspense } from "react";
import { Skeleton } from "@/components/ui/display";
import { apiAsVisitor } from "@/lib/auth";
import { getSite } from "@/lib/site";
import { RegisterForm, type AreaNode } from "./register-form";
import { ROLES } from "./types";

type Props = {
  only?: "tutor";
  /** `?as=consultant` opens the form for that kind of account. */
  searchParams?: Promise<Record<string, string | string[] | undefined>>;
};

async function Loaded({ only, searchParams }: Props) {
  const [query, areas, site] = await Promise.all([
    searchParams,
    apiAsVisitor<{ data: AreaNode[] }>("/areas"),
    getSite(),
  ]);
  return (
    <RegisterForm
      cities={areas?.data ?? []}
      requireEmail={site.require_email}
      only={only}
      start={ROLES.find((role) => role === query?.as)}
    />
  );
}

/** The register form with the areas and rules that admin has set. */
export function RegisterSection(props: Props) {
  return (
    <Suspense fallback={<Skeleton className="h-[560px]" />}>
      <Loaded {...props} />
    </Suspense>
  );
}
