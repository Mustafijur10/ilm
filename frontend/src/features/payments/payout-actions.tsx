"use client";

import { useTranslations } from "next-intl";
import { TextArea } from "@/components/ui/field";
import { ActionButton, ActionDialog } from "@/features/action-dialog";
import type { PayoutStatus } from "@/features/earnings/earnings";
import { apiPost } from "@/lib/api-client";

export function ApproveBatch({ id, count }: { id: number; count: number }) {
  const t = useTranslations("payouts");
  return (
    <ActionDialog label={t("approve", { count })} send={() => apiPost(`/admin/payout-batches/${id}/approve`)}>
      <p className="text-sm leading-relaxed">{t("approveText")}</p>
    </ActionDialog>
  );
}

export function BatchSent({ id, count }: { id: number; count: number }) {
  const t = useTranslations("payouts");
  return (
    <ActionDialog label={t("allSent", { count })} variant="outline" send={() => apiPost(`/admin/payout-batches/${id}/sent`)}>
      <p className="text-sm leading-relaxed">{t("sentText")}</p>
    </ActionDialog>
  );
}

export function PayoutActions({ id, name, status }: { id: number; name: string; status: PayoutStatus }) {
  const t = useTranslations("payouts");
  const post = (path: string, body?: object) => apiPost(`/admin/payouts/${id}/${path}`, body);
  if (status === "sent") return null;
  if (status === "held") {
    return (
      <ActionButton size="sm" variant="outline" name={`${t("release")}: ${name}`} send={() => post("release")}>
        {t("release")}
      </ActionButton>
    );
  }
  return (
    <div className="flex flex-wrap gap-2">
      {status === "approved" && (
        <ActionDialog label={t("sent")} name={`${t("sent")}: ${name}`} title={name} size="sm" send={() => post("sent")}>
          <p className="text-sm leading-relaxed">{t("sentText")}</p>
        </ActionDialog>
      )}
      <ActionDialog
        label={t("hold")}
        name={`${t("hold")}: ${name}`}
        title={name}
        submitLabel={t("hold")}
        size="sm"
        variant="outline"
        send={(values) => post("hold", values)}
      >
        {(fields) => <TextArea label={t("why")} name="reason" maxLength={300} error={fields.reason} />}
      </ActionDialog>
    </div>
  );
}
