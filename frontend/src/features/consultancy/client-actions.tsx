"use client";

import { useEffect, useState } from "react";
import { useTranslations } from "next-intl";
import { Checkbox, SelectField, TextArea } from "@/components/ui/field";
import { Skeleton } from "@/components/ui/display";
import { ActionDialog } from "@/features/action-dialog";
import { useWhen } from "@/features/classes/parts";
import { apiGet, apiPost } from "@/lib/api-client";
import { SlotPicker } from "./slot-picker";
import type { Reason } from "./types";

const CLIENT_REASONS: Reason[] = ["expert_missed", "expert_late", "technical", "not_professional", "other"];
const EXPERT_REASONS: Reason[] = ["client_missed", "technical", "other"];

function MoveForm({ id, value, onChange, error }: { id: number; value: string; onChange: (slot: string) => void; error?: string }) {
  const [slots, setSlots] = useState<string[]>();
  useEffect(() => {
    let left = false;
    void apiGet<{ data: string[] }>(`/consult-bookings/${id}/slots`).then((answer) => {
      if (!left) setSlots(answer?.data ?? []);
    });
    return () => {
      left = true;
    };
  }, [id]);
  return slots ? (
    <SlotPicker slots={slots} value={value} onChange={onChange} error={error} />
  ) : (
    <Skeleton className="h-40" />
  );
}

export function MoveBooking({ id, reference }: { id: number; reference: string }) {
  const t = useTranslations("consult.mine");
  const panel = useTranslations("consult.panel");
  const [slot, setSlot] = useState("");
  return (
    <ActionDialog
      label={t("move")}
      name={t("moveOf", { reference })}
      submitLabel={t("moveSend")}
      size="sm"
      variant="outline"
      send={() => apiPost(`/consult-bookings/${id}/move`, { starts_at: slot })}
    >
      {(fields) => (
        <>
          <p className="text-sm text-muted">{t("moveText")}</p>
          <MoveForm id={id} value={slot} onChange={setSlot} error={fields.starts_at && panel("chooseTime")} />
        </>
      )}
    </ActionDialog>
  );
}

export function CancelBooking({ id, starts, expert = false }: { id: number; starts: string; expert?: boolean }) {
  const t = useTranslations("consult.mine");
  const when = useWhen()(starts);
  return (
    <ActionDialog
      label={t("cancel")}
      name={t("cancelOf", { when })}
      size="sm"
      variant="ghost"
      danger
      send={() => apiPost(`/consult-bookings/${id}/cancel`)}
    >
      <p className="text-sm leading-relaxed">{t(expert ? "cancelExpertText" : "cancelText", { when })}</p>
    </ActionDialog>
  );
}

export function RateBooking({ id, name }: { id: number; name: string }) {
  const t = useTranslations("consult.mine");
  return (
    <ActionDialog
      label={t("rate")}
      name={t("rateOf", { name })}
      submitLabel={t("rateSend")}
      size="sm"
      send={({ rating, comment }) =>
        apiPost(`/consult-bookings/${id}/review`, { rating: rating ? Number(rating) : null, comment: comment || null })
      }
    >
      {(fields) => (
        <>
          <fieldset>
            <legend className="text-sm font-bold">{t("rating")}</legend>
            {[5, 4, 3, 2, 1].map((stars) => (
              <Checkbox
                key={stars}
                type="radio"
                name="rating"
                value={stars}
                label={
                  <>
                    <span aria-hidden="true" className="text-accent">
                      {"★".repeat(stars)}
                    </span>{" "}
                    {t(`stars.${stars as 1}`)}
                  </>
                }
              />
            ))}
            {fields.rating && <p className="text-[13px] font-semibold text-danger">{fields.rating}</p>}
          </fieldset>
          <TextArea label={t("comment")} hint={t("commentNote")} name="comment" maxLength={500} error={fields.comment} />
        </>
      )}
    </ActionDialog>
  );
}

export function ReportBooking({ id, reference, expert = false }: { id: number; reference: string; expert?: boolean }) {
  const t = useTranslations("consult.mine");
  const reasons = useTranslations("consult.reasons");
  return (
    <ActionDialog
      label={t("problem")}
      name={t("problemOf", { reference })}
      submitLabel={t("problemSend")}
      size="sm"
      variant="ghost"
      send={({ reason, detail }) => apiPost(`/consult-bookings/${id}/dispute`, { reason, detail: detail || null })}
    >
      {(fields) => (
        <>
          <SelectField label={t("why")} name="reason" error={fields.reason}>
            {(expert ? EXPERT_REASONS : CLIENT_REASONS).map((reason) => (
              <option key={reason} value={reason}>
                {reasons(reason)}
              </option>
            ))}
          </SelectField>
          <TextArea label={t("detail")} hint={t("detailNote")} name="detail" maxLength={1000} error={fields.detail} />
        </>
      )}
    </ActionDialog>
  );
}
