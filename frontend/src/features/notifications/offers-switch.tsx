"use client";

import { useState } from "react";
import { useTranslations } from "next-intl";
import { Card } from "@/components/ui/display";
import { Switch } from "@/components/ui/field";
import { Notice } from "@/features/auth/parts";
import { useSave } from "@/features/use-save";
import { apiSend } from "@/lib/api-client";

/** Everybody may say no to adverts. Messages about their own account go on. */
export function OffersSwitch({ on }: { on: boolean }) {
  const t = useTranslations("notifications");
  const { save, ready, pending, error } = useSave();
  const [chosen, setChosen] = useState(on);
  return (
    <Card className="flex w-full max-w-3xl flex-col gap-3">
      {error && <Notice tone="error">{error}</Notice>}
      <Switch
        label={t("offers")}
        note={t("offersNote")}
        checked={chosen}
        disabled={!ready || pending}
        onChange={async (event) => {
          const next = event.target.checked;
          setChosen(next);
          if (!(await save(() => apiSend("PUT", "/offers", { offers_by_sms: next })))) setChosen(!next);
        }}
      />
    </Card>
  );
}
