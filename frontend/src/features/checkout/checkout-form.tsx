"use client";

import { useState, type FormEvent, type ReactNode } from "react";
import { useLocale, useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/display";
import { Checkbox, TextField } from "@/components/ui/field";
import { FileUpload } from "@/components/ui/file-upload";
import { Notice } from "@/features/auth/parts";
import { useSave } from "@/features/use-save";
import { formValues, useSubmit } from "@/features/use-submit";
import { Link } from "@/i18n/navigation";
import { apiPost, apiSend } from "@/lib/api-client";
import { cn } from "@/lib/cn";
import { formatMoney } from "@/lib/format";
import type { Order } from "./types";

export function CheckoutForm({ order, hotline }: { order: Order; hotline: string }) {
  const t = useTranslations("checkout");
  const locale = useLocale();
  const { submit, ready, pending, error, fields } = useSubmit();
  const [method, setMethod] = useState(order.methods[0]);
  const total = formatMoney(order.total_minor, order.currency, locale);
  const free = order.total_minor === 0;
  const b = (text: ReactNode) => <b className="text-ink">{text}</b>;
  const legal = (href: string) =>
    function Legal(text: ReactNode) {
      return (
        <Link href={href} target="_blank" className="font-bold text-primary underline">
          {text}
        </Link>
      );
    };

  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    data.set("method", method);
    if (method !== "bank" || !(data.get("slip") as File | null)?.size) data.delete("slip");
    submit(async () => {
      const { data: answer } = await apiPost<{ data: { url: string } }>(
        `/orders/${order.reference}/pay`,
        data,
      );
      window.location.assign(answer.url);
    });
  }

  return (
    <Card className="p-5 sm:p-7">
      <form method="post" noValidate onSubmit={onSubmit} className="flex flex-col gap-5">
        <h1 className="text-[26px] font-extrabold tracking-[-0.02em]">{t("title")}</h1>
        {error && <Notice tone="error">{error}</Notice>}
        {!free && (
          <fieldset>
            <legend className="sr-only">{t("title")}</legend>
            <div className="grid gap-3 xs:grid-cols-2">
              {order.methods.map((item) => (
                <label
                  key={item}
                  className={cn(
                    "flex cursor-pointer items-center gap-3 rounded-2xl border-2 p-4 has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-accent",
                    item === method ? "border-primary bg-primary-soft" : "border-line",
                  )}
                >
                  <input
                    type="radio"
                    name="method"
                    value={item}
                    checked={item === method}
                    onChange={() => setMethod(item)}
                    className="size-5 flex-none accent-primary"
                  />
                  <span>
                    <b className="block text-[15px]">{t(`methods.${item}`)}</b>
                    <span className="text-xs text-muted">{t(`notes.${item}`)}</span>
                  </span>
                </label>
              ))}
            </div>
            {fields.method && <p className="mt-2 text-sm text-danger">{fields.method}</p>}
          </fieldset>
        )}
        {!free && (method === "bkash" || method === "nagad") && (
          <p className="rounded-[14px] bg-canvas p-4 text-sm leading-relaxed text-muted">
            {t.rich("wallet", { method: t(`methods.${method}`), total, b })}
          </p>
        )}
        {!free && method === "card" && (
          <p className="rounded-[14px] bg-canvas p-4 text-sm leading-relaxed text-muted">{t("card")}</p>
        )}
        {!free && method === "bank" && (
          <>
            <div className="rounded-[14px] bg-accent-soft p-4 text-sm leading-relaxed text-accent-ink">
              <p>{t.rich("bank", { total, b })}</p>
              <p className="font-bold break-words">
                {order.bank.bank_account_name} · {order.bank.bank_name} · A/C{" "}
                {order.bank.bank_account_number} · {t("routing")} {order.bank.bank_routing}
              </p>
              <p>{t.rich("reference", { reference: order.reference, b })}</p>
            </div>
            <div className="grid items-start gap-4 sm:grid-cols-2">
              <TextField
                label={t("bankReference")}
                name="bank_reference"
                maxLength={60}
                error={fields.bank_reference}
              />
              <div>
                <FileUpload
                  label={t("slip")}
                  hint={t("slipHint")}
                  name="slip"
                  accept="image/jpeg,image/png,image/webp,application/pdf"
                />
                {fields.slip && <p className="mt-1.5 text-[13px] text-danger">{fields.slip}</p>}
              </div>
            </div>
          </>
        )}
        <div>
          <Checkbox
            name="agree"
            label={t.rich("agree", { refund: legal("/refund-policy"), terms: legal("/terms") })}
          />
          {fields.agree && (
            <p role="alert" className="text-[13px] font-semibold text-danger">
              {fields.agree}
            </p>
          )}
        </div>
        <Button type="submit" size="lg" loading={pending} disabled={!ready}>
          {free ? t("finish") : method === "bank" ? t("sent") : t("pay", { total })}
        </Button>
        <p className="text-center text-xs text-muted">
          {t("receiptBy")} · {t("help", { hotline })}
        </p>
      </form>
    </Card>
  );
}

export function CouponForm({ order }: { order: Order }) {
  const t = useTranslations("checkout");
  const { save, ready, pending, error, fields } = useSave();
  const path = `/orders/${order.reference}/coupon`;
  if (order.coupon) {
    return (
      <Button
        variant="ghost"
        size="sm"
        className="self-start"
        loading={pending}
        disabled={!ready}
        onClick={() => save(() => apiSend("DELETE", path))}
      >
        {t("remove")}
      </Button>
    );
  }
  return (
    <form
      method="post"
      noValidate
      className="flex items-end gap-2"
      onSubmit={(event) => {
        event.preventDefault();
        const { code } = formValues(event.currentTarget);
        save(() => apiPost(path, { code }));
      }}
    >
      <div className="min-w-0 flex-1">
        <TextField label={t("coupon")} name="code" maxLength={30} error={error ?? fields.code} />
      </div>
      <Button type="submit" variant="outline" className="min-h-12 self-start mt-[27px]" loading={pending} disabled={!ready}>
        {t("apply")}
      </Button>
    </form>
  );
}
