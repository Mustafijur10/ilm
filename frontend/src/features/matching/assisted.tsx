"use client";

import { useLocale, useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/display";
import { SelectField } from "@/components/ui/field";
import { Notice } from "@/features/auth/parts";
import { formValues, useSubmit } from "@/features/use-submit";
import { useRouter } from "@/i18n/navigation";
import { apiPost } from "@/lib/api-client";
import { formatMoney } from "@/lib/format";

export type MatchingPackage = { slug: string; name: string; price_minor: number };

/** Offers a guardian that staff pick the tutors. */
export function BuyMatching({
  requirement,
  packages,
  hours,
}: {
  requirement: number;
  packages: MatchingPackage[];
  hours: number;
}) {
  const t = useTranslations("assisted");
  const locale = useLocale();
  const router = useRouter();
  const { submit, ready, pending, error } = useSubmit();
  return (
    <Card>
      <form
        method="post"
        className="flex flex-col gap-3"
        onSubmit={(event) => {
          event.preventDefault();
          const body = formValues(event.currentTarget);
          submit(async () => {
            const { data } = await apiPost<{ data: { order: string } }>(
              `/guardian/requirements/${requirement}/matching`,
              body,
            );
            router.push(`/checkout/${data.order}`);
          });
        }}
      >
        <h2 className="font-extrabold">{t("title")}</h2>
        <p className="text-sm text-muted">{t("text", { hours })}</p>
        {error && <Notice tone="error">{error}</Notice>}
        <SelectField label={t("choose")} name="package">
          {packages.map(({ slug, name, price_minor }) => (
            <option key={slug} value={slug}>
              {name} · {formatMoney(price_minor, "BDT", locale)}
            </option>
          ))}
        </SelectField>
        <Button type="submit" variant="accent" loading={pending} disabled={!ready}>
          {t("buy")}
        </Button>
      </form>
    </Card>
  );
}
