"use client";

import { useEffect, useState } from "react";
import { useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { Dialog } from "@/components/ui/dialog";
import { SelectField, TextArea } from "@/components/ui/field";
import { Notice } from "@/features/auth/parts";
import { useSave } from "@/features/use-save";
import { formValues } from "@/features/use-submit";
import { useRouter } from "@/i18n/navigation";
import { apiPost } from "@/lib/api-client";

const EVERY_MS = 5_000;
const TIMES = 24;

/** Loads the page's data again for two minutes, while a payment is being checked. */
export function KeepChecking() {
  const router = useRouter();
  useEffect(() => {
    let left = TIMES;
    const timer = setInterval(() => {
      router.refresh();
      if (--left === 0) clearInterval(timer);
    }, EVERY_MS);
    return () => clearInterval(timer);
  }, [router]);
  return null;
}

export function PrintButton() {
  const t = useTranslations("checkout.result");
  return (
    <Button variant="outline" onClick={() => window.print()}>
      {t("print")}
    </Button>
  );
}

export function RefundRequest({ order }: { order: string }) {
  const t = useTranslations("checkout.refund");
  const { save, ready, pending, error, fields } = useSave();
  const [open, setOpen] = useState(false);
  return (
    <>
      <Button variant="ghost" disabled={!ready} onClick={() => setOpen(true)}>
        {t("ask")}
      </Button>
      <Dialog open={open} title={t("ask")} onClose={() => setOpen(false)}>
        <form
          method="post"
          noValidate
          className="flex flex-col gap-4"
          onSubmit={(event) => {
            event.preventDefault();
            const { reason, note } = formValues(event.currentTarget);
            save(() => apiPost(`/orders/${order}/refund`, { reason, note: note || null })).then(
              (done) => done && setOpen(false),
            );
          }}
        >
          {error && <Notice tone="error">{error}</Notice>}
          <SelectField label={t("why")} name="reason" error={fields.reason}>
            {(["by_mistake", "not_delivered", "not_happy", "other"] as const).map((reason) => (
              <option key={reason} value={reason}>
                {t(`reasons.${reason}`)}
              </option>
            ))}
          </SelectField>
          <TextArea label={t("note")} name="note" rows={3} maxLength={500} error={fields.note} />
          <Button type="submit" loading={pending}>
            {t("send")}
          </Button>
        </form>
      </Dialog>
    </>
  );
}
