"use client";

import { useState } from "react";
import { useTranslations } from "next-intl";
import { Checkbox, SelectField, TextArea, TextField } from "@/components/ui/field";
import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/display";
import { ActionButton, ActionDialog } from "@/features/action-dialog";
import { SaveBar } from "@/features/save-bar";
import { useSave } from "@/features/use-save";
import { formValues, useSubmit } from "@/features/use-submit";
import { Notice } from "@/features/auth/parts";
import { useRouter } from "@/i18n/navigation";
import { ApiError, apiGet, apiPost } from "@/lib/api-client";
import { END_REASONS, FEE_REASONS, type FeePlacement, type Placement } from "./types";

const minor = (text: string) => Math.round(Number(text) * 100);
const today = () => new Date(Date.now() + 6 * 3_600_000).toISOString().slice(0, 10);

type Who = "guardian" | "tutor" | "admin";

/** The guardian chooses the tutor; staff write down what both agreed on the phone. */
export function StartPlacement({
  application,
  tutor,
  salaryMinor,
  staff = false,
}: {
  application: number;
  tutor: string;
  salaryMinor: number;
  staff?: boolean;
}) {
  const t = useTranslations("placements");
  return (
    <ActionDialog
      label={t("start")}
      name={t("startWith", { name: tutor })}
      title={t("startWith", { name: tutor })}
      submitLabel={t(staff ? "startNow" : "propose")}
      size={staff ? "sm" : undefined}
      className="self-start"
      send={({ starts_on, salary }) => {
        const agreement = { starts_on, salary_minor: minor(salary) };
        return staff
          ? apiPost("/admin/placements", { ...agreement, application_id: application })
          : apiPost(`/guardian/applications/${application}/placement`, agreement);
      }}
    >
      {(fields) => (
        <>
          <p className="text-sm text-muted">{t(staff ? "startStaffText" : "startText")}</p>
          <TextField label={t("firstDay")} name="starts_on" type="date" defaultValue={today()} error={fields.starts_on} />
          <TextField
            label={t("salary")}
            name="salary"
            type="number"
            defaultValue={salaryMinor / 100}
            error={fields.salary_minor}
          />
        </>
      )}
    </ActionDialog>
  );
}

export function AnswerOffer({ placement }: { placement: number }) {
  const t = useTranslations("placements");
  const answer = (accept: boolean) => () => apiPost(`/tutor/placements/${placement}/answer`, { accept });
  return (
    <div className="flex flex-wrap gap-2">
      <ActionButton send={answer(true)}>{t("accept")}</ActionButton>
      <ActionButton variant="outline" send={answer(false)}>
        {t("decline")}
      </ActionButton>
    </div>
  );
}

export function SalaryPaid({ item, who }: { item: Placement; who: "guardian" | "tutor" }) {
  const t = useTranslations("placements");
  const label = t(who === "tutor" ? "salaryReceived" : "salaryPaid");
  return (
    <ActionDialog
      label={label}
      name={`${label} · ${item.reference}`}
      variant="outline"
      size="sm"
      send={(values) => apiPost(`/${who}/placements/${item.id}/salary`, values)}
    >
      {(fields) => (
        <>
          <p className="text-sm text-muted">{t(who === "tutor" ? "salaryTutorText" : "salaryGuardianText")}</p>
          <TextField label={t("salaryDay")} name="paid_on" type="date" defaultValue={today()} error={fields.paid_on} />
        </>
      )}
    </ActionDialog>
  );
}

export function EndPlacement({ item, who, canReplace = false }: { item: Placement; who: Who; canReplace?: boolean }) {
  const t = useTranslations("placements");
  return (
    <ActionDialog
      label={t("end")}
      name={`${t("end")} · ${item.reference}`}
      variant="ghost"
      size="sm"
      danger
      send={({ reason, replace }) =>
        apiPost(`/${who}/placements/${item.id}/end`, { reason, replace: replace === "on" })
      }
    >
      <p className="text-sm text-muted">{t("endText")}</p>
      <SelectField label={t("endWhy")} name="reason">
        {END_REASONS.map((reason) => (
          <option key={reason} value={reason}>
            {t(`reasons.${reason}`)}
          </option>
        ))}
      </SelectField>
      {canReplace && <Checkbox name="replace" label={t("replace")} />}
    </ActionDialog>
  );
}

export function WriteReview({ item }: { item: Placement }) {
  const t = useTranslations("placements");
  return (
    <ActionDialog
      label={t("review")}
      name={t("reviewOf", { name: item.tutor.name })}
      title={t("reviewOf", { name: item.tutor.name })}
      submitLabel={t("sendReview")}
      size="sm"
      send={({ rating, comment }) =>
        apiPost(`/guardian/placements/${item.id}/review`, { rating: Number(rating), comment: comment || null })
      }
    >
      {(fields) => (
        <>
          <SelectField label={t("rating")} name="rating" error={fields.rating}>
            {([5, 4, 3, 2, 1] as const).map((rating) => (
              <option key={rating} value={rating}>
                {t(`ratings.${rating}`)}
              </option>
            ))}
          </SelectField>
          <TextArea label={t("comment")} name="comment" rows={4} maxLength={1000} error={fields.comment} />
          <p className="text-[13px] text-muted">{t("reviewNote")}</p>
        </>
      )}
    </ActionDialog>
  );
}

export function PayFee({ item }: { item: FeePlacement }) {
  const t = useTranslations("placements");
  const router = useRouter();
  const { submit, ready, pending, error } = useSubmit();
  return (
    <span className="inline-flex flex-col gap-2">
      <Button
        size="sm"
        aria-label={`${t("payNow")} · ${item.reference}`}
        loading={pending}
        disabled={!ready}
        onClick={() =>
          submit(async () => {
            const { data } = await apiPost<{ data: { order: string } }>(`/tutor/placements/${item.id}/pay`);
            router.push(`/checkout/${data.order}`);
          })
        }
      >
        {t("payNow")}
      </Button>
      {error && <Notice tone="error">{error}</Notice>}
    </span>
  );
}

export function AskFeeReview({ items }: { items: FeePlacement[] }) {
  const t = useTranslations("placements");
  const form = useSave();
  return (
    <Card>
      <form
        method="post"
        noValidate
        className="flex flex-col gap-3.5"
        onSubmit={(event) => {
          event.preventDefault();
          const { placement, reason, note } = formValues(event.currentTarget);
          form.save(() => apiPost(`/tutor/placements/${placement}/fee-review`, { reason, note: note || null }));
        }}
      >
        <h2 className="font-extrabold">{t("problem")}</h2>
        <p className="text-sm text-muted">{t("problemText")}</p>
        <SelectField label={t("tuition")} name="placement">
          {items.map((item) => (
            <option key={item.id} value={item.id}>
              {item.reference} · {item.title}
            </option>
          ))}
        </SelectField>
        <SelectField label={t("feeWhy")} name="reason" error={form.fields.reason}>
          {FEE_REASONS.map((reason) => (
            <option key={reason} value={reason}>
              {t(`feeReasons.${reason}`)}
            </option>
          ))}
        </SelectField>
        <TextArea label={t("note")} name="note" rows={2} maxLength={500} error={form.fields.note} />
        <SaveBar state={form} label={t("ask")} />
      </form>
    </Card>
  );
}

export function Contacts({ placement }: { placement: number }) {
  const t = useTranslations("placements");
  const { submit, ready, pending } = useSubmit();
  const [phones, setPhones] = useState<{ guardian: string; tutor: string }>();
  if (phones) {
    return (
      <p className="text-xs">
        {t("tutor")}: <a href={`tel:${phones.tutor}`}>{phones.tutor}</a>
        <br />
        {t("guardian")}: <a href={`tel:${phones.guardian}`}>{phones.guardian}</a>
      </p>
    );
  }
  return (
    <Button
      size="sm"
      variant="ghost"
      loading={pending}
      disabled={!ready}
      onClick={() =>
        submit(
          async () => {
            const reply = await apiGet<{ data: { guardian: string; tutor: string } }>(
              `/admin/placements/${placement}/contacts`,
            );
            if (!reply) throw new ApiError({ code: "offline" });
            setPhones(reply.data);
          },
          { stayBusy: false },
        )
      }
    >
      {t("numbers")}
    </Button>
  );
}

export function CheckIn({ item, kind }: { item: Placement; kind: "week_one" | "fee_call" }) {
  const t = useTranslations("placements");
  const label = t(`calls.${kind}`);
  const outcomes = kind === "week_one" ? (["going_well", "problem", "no_answer"] as const) : (["will_pay", "problem", "no_answer"] as const);
  return (
    <ActionDialog
      label={label}
      name={`${label} · ${item.reference}`}
      size="sm"
      variant="outline"
      submitLabel={t("saveCall")}
      send={({ outcome, note }) => apiPost(`/admin/placements/${item.id}/check-in`, { kind, outcome, note: note || null })}
    >
      <SelectField label={t("outcome")} name="outcome">
        {outcomes.map((outcome) => (
          <option key={outcome} value={outcome}>
            {t(`outcomes.${outcome}`)}
          </option>
        ))}
      </SelectField>
      <TextArea label={t("note")} name="note" rows={3} maxLength={500} />
    </ActionDialog>
  );
}

export function Remind({ item }: { item: Placement }) {
  const t = useTranslations("placements");
  return (
    <ActionButton
      size="sm"
      variant="outline"
      name={`${t("remind")} · ${item.reference}`}
      send={() => apiPost(`/admin/placements/${item.id}/remind`)}
    >
      {t("remind")}
    </ActionButton>
  );
}

export function DecideFee({ item }: { item: FeePlacement }) {
  const t = useTranslations("placements");
  return (
    <ActionDialog
      label={t("decideFee")}
      name={`${t("decideFee")} · ${item.reference}`}
      size="sm"
      send={({ decision, fee, answer }) =>
        apiPost(`/admin/placements/${item.id}/fee-decision`, {
          decision,
          fee_minor: decision === "reduce" ? minor(fee) : null,
          answer,
        })
      }
    >
      {(fields) => (
        <>
          <SelectField label={t("decision")} name="decision">
            {(["waive", "reduce", "keep"] as const).map((decision) => (
              <option key={decision} value={decision}>
                {t(`decisions.${decision}`)}
              </option>
            ))}
          </SelectField>
          <TextField
            label={t("newFee")}
            name="fee"
            type="number"
            defaultValue={item.fee.amount_minor / 200}
            error={fields.fee_minor}
          />
          <TextArea label={t("answer")} name="answer" rows={3} maxLength={500} error={fields.answer} />
        </>
      )}
    </ActionDialog>
  );
}

export function HideReview({ item, hidden }: { item: Placement; hidden: boolean }) {
  const t = useTranslations("placements");
  const label = t(hidden ? "showReview" : "hideReview");
  return (
    <ActionButton
      size="sm"
      variant="ghost"
      name={`${label} · ${item.reference}`}
      send={() => apiPost(`/admin/placements/${item.id}/review`, { hide: !hidden })}
    >
      {label}
    </ActionButton>
  );
}
