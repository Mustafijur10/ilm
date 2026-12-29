"use client";

import { useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/field";
import { ActionDialog } from "@/features/action-dialog";
import { Notice } from "@/features/auth/parts";
import { useSubmit } from "@/features/use-submit";
import { useRouter } from "@/i18n/navigation";
import { apiPost } from "@/lib/api-client";

export function PayPlan({ id, label, name }: { id: number; label: string; name: string }) {
  const router = useRouter();
  const { submit, ready, pending, error } = useSubmit();
  return (
    <span className="inline-flex flex-col gap-2">
      <Button
        loading={pending}
        disabled={!ready}
        aria-label={name}
        onClick={() =>
          submit(async () => {
            const { data } = await apiPost<{ data: { order: string } }>(`/family/students/${id}/pay`);
            router.push(`/checkout/${data.order}`);
          })
        }
      >
        {label}
      </Button>
      {error && <Notice tone="error">{error}</Notice>}
    </span>
  );
}

export function CancelSession({ id, time, hours }: { id: number; time: string; hours: number }) {
  const t = useTranslations("family");
  return (
    <ActionDialog
      label={t("cancel")}
      name={t("cancelOf", { time })}
      size="sm"
      variant="outline"
      danger
      send={() => apiPost(`/family/classes/${id}/cancel`)}
    >
      <p className="text-sm leading-relaxed">{t("cancelText", { time, hours })}</p>
    </ActionDialog>
  );
}

export function StopPlan({ id, student, left, amount }: { id: number; student: string; left: number; amount: string }) {
  const t = useTranslations("family");
  return (
    <ActionDialog
      label={t("stop")}
      name={t("stopOf", { student })}
      variant="outline"
      danger
      send={({ rest }) => apiPost(`/family/students/${id}/stop`, { refund: rest === "refund" })}
    >
      <p className="text-sm leading-relaxed">{t("stopText")}</p>
      {left > 0 && (
        <fieldset>
          <legend className="mb-1 text-sm font-bold">{t("rest", { count: left })}</legend>
          <Checkbox type="radio" name="rest" value="use" defaultChecked label={t("restUse")} />
          <Checkbox type="radio" name="rest" value="refund" label={t("restRefund", { amount })} />
        </fieldset>
      )}
    </ActionDialog>
  );
}
