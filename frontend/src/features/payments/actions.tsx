"use client";

import { useState, type FormEvent, type ReactNode } from "react";
import { useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/display";
import { Dialog } from "@/components/ui/dialog";
import { SelectField, Switch, TextArea, TextField } from "@/components/ui/field";
import { Notice } from "@/features/auth/parts";
import type { Currency, RefundStatus } from "@/features/checkout/types";
import { SaveBar } from "@/features/save-bar";
import { useSave } from "@/features/use-save";
import { formValues } from "@/features/use-submit";
import { apiPost, apiSend } from "@/lib/api-client";

const minor = (text: string) => Math.round(Number(text) * 100);

export function DecideTransfer({ payment }: { payment: string }) {
  const t = useTranslations("payments");
  const { save, ready, pending, error } = useSave();
  const decide = (received: boolean) =>
    save(() => apiPost(`/admin/payments/${payment}/decision`, { received }));
  return (
    <div className="flex flex-col gap-2">
      {error && <Notice tone="error">{error}</Notice>}
      <div className="flex gap-2">
        <Button size="sm" loading={pending} disabled={!ready} onClick={() => decide(true)}>
          {t("confirm")}
        </Button>
        <Button size="sm" variant="outline" disabled={!ready || pending} onClick={() => decide(false)}>
          {t("notFound")}
        </Button>
      </div>
    </div>
  );
}

function OrderForm({
  title,
  button,
  send,
  children,
}: {
  title: string;
  button: string;
  send: (values: Record<string, string>) => Promise<unknown>;
  children?: (fields: Record<string, string>) => ReactNode;
}) {
  const t = useTranslations("payments");
  const form = useSave();
  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const element = event.currentTarget;
    const values = formValues(element);
    form.save(() => send({ ...values, order: encodeURIComponent(values.order.trim().toUpperCase()) })).then(
      (done) => done && element.reset(),
    );
  }
  return (
    <Card>
      <form method="post" noValidate onSubmit={onSubmit} className="flex flex-col gap-3.5">
        <h2 className="font-extrabold">{title}</h2>
        <TextField label={t("cashOrder")} name="order" placeholder="ILM-40012" />
        {children?.(form.fields)}
        <SaveBar state={form} label={button} />
      </form>
    </Card>
  );
}

export function CashForm() {
  const t = useTranslations("payments");
  return (
    <OrderForm
      title={t("cashTitle")}
      button={t("cashSave")}
      send={({ order }) => apiPost(`/admin/orders/${order}/cash`)}
    />
  );
}

export function StartRefundForm() {
  const t = useTranslations("payments");
  return (
    <OrderForm
      title={t("startTitle")}
      button={t("start")}
      send={({ order, note }) => apiPost(`/admin/orders/${order}/refund`, { note })}
    >
      {(fields) => <TextArea label={t("startNote")} name="note" rows={2} error={fields.note} />}
    </OrderForm>
  );
}

export function RefundAction({
  refund,
}: {
  refund: {
    id: number;
    reference: string;
    status: RefundStatus;
    amount_minor: number;
    currency: Currency;
  };
}) {
  const t = useTranslations("payments");
  const { save, ready, pending, error, fields } = useSave();
  const [open, setOpen] = useState(false);
  const deciding = refund.status === "open";
  if (!deciding && refund.status !== "approved") return null;

  function send(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const values = formValues(event.currentTarget);
    const approve = (event.nativeEvent as SubmitEvent).submitter?.getAttribute("value") !== "decline";
    save(() =>
      deciding
        ? apiPost(
            `/admin/refunds/${refund.id}/decision`,
            approve
              ? { approve, amount_minor: minor(values.amount) }
              : { approve, answer: values.answer },
          )
        : apiPost(`/admin/refunds/${refund.id}/sent`, { reference: values.reference }),
    ).then((done) => done && setOpen(false));
  }

  return (
    <>
      <Button
        size="sm"
        variant="outline"
        disabled={!ready}
        aria-label={deciding ? t("decideOf", { reference: refund.reference }) : undefined}
        onClick={() => setOpen(true)}
      >
        {t(deciding ? "decide" : "markSent")}
      </Button>
      <Dialog open={open} title={refund.reference} onClose={() => setOpen(false)}>
        <form method="post" noValidate onSubmit={send} className="flex flex-col gap-4">
          {error && <Notice tone="error">{error}</Notice>}
          {deciding ? (
            <>
              <TextField
                label={`${t("refundAmount")} (${refund.currency})`}
                name="amount"
                type="number"
                step="0.01"
                defaultValue={refund.amount_minor / 100}
                error={fields.amount_minor}
              />
              <Button type="submit" value="approve" loading={pending}>
                {t("approve")}
              </Button>
              <TextArea label={t("answer")} name="answer" rows={2} maxLength={500} error={fields.answer} />
              <Button type="submit" value="decline" variant="danger" disabled={pending}>
                {t("declineRefund")}
              </Button>
            </>
          ) : (
            <>
              <p className="text-sm text-muted">{t("byHand")}</p>
              <TextField label={t("sentReference")} name="reference" error={fields.reference} />
              <Button type="submit" loading={pending}>
                {t("markSent")}
              </Button>
            </>
          )}
        </form>
      </Dialog>
    </>
  );
}

export function CouponCreate() {
  const t = useTranslations("payments.coupon");
  const form = useSave();
  const [kind, setKind] = useState("percent");
  return (
    <Card>
      <form
        method="post"
        noValidate
        className="flex flex-col gap-4"
        onSubmit={(event) => {
          event.preventDefault();
          const element = event.currentTarget;
          const { code, value, max_uses, ends_at } = formValues(element);
          form
            .save(() =>
              apiPost("/admin/coupons", {
                code,
                ...(kind === "percent" ? { percent: Number(value) } : { amount_minor: minor(value) }),
                max_uses: max_uses ? Number(max_uses) : null,
                ends_at: ends_at || null,
              }),
            )
            .then((done) => done && element.reset());
        }}
      >
        <p className="text-sm text-muted">{t("note")}</p>
        <div className="grid items-start gap-4 sm:grid-cols-2 lg:grid-cols-5">
          <TextField label={t("code")} name="code" maxLength={30} error={form.fields.code} />
          <SelectField label={t("kind")} name="kind" value={kind} onChange={(event) => setKind(event.target.value)}>
            <option value="percent">{t("percent")}</option>
            <option value="amount">{t("amount")}</option>
          </SelectField>
          <TextField
            label={t("value")}
            name="value"
            type="number"
            min={1}
            error={form.fields.percent ?? form.fields.amount_minor}
          />
          <TextField label={t("maxUses")} name="max_uses" type="number" min={1} error={form.fields.max_uses} />
          <TextField label={t("ends")} name="ends_at" type="date" error={form.fields.ends_at} />
        </div>
        <SaveBar state={form} label={t("add")} />
      </form>
    </Card>
  );
}

export function CouponSwitch({ id, code, active }: { id: number; code: string; active: boolean }) {
  const t = useTranslations("payments.coupon");
  const { save, ready, pending } = useSave();
  return (
    <Switch
      hideLabel
      label={t("active", { code })}
      checked={active}
      disabled={!ready || pending}
      onChange={(event) => {
        const is_active = event.target.checked;
        save(() => apiSend("PATCH", `/admin/coupons/${id}`, { is_active }));
      }}
    />
  );
}
