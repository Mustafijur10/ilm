"use client";

import { useState } from "react";
import { useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { TextField } from "@/components/ui/field";
import { formValues, useSubmit } from "@/features/use-submit";
import { useRouter } from "@/i18n/navigation";
import { apiPost } from "@/lib/api-client";
import { cn } from "@/lib/cn";
import { homePath, type CurrentUser } from "@/lib/session";
import { BackLink, Heading, Notice } from "./parts";

export function ForgotForm() {
  const t = useTranslations("auth");
  const router = useRouter();
  const { submit, ready, pending, error, fields } = useSubmit();

  return (
    <form
      method="post"
      noValidate
      className="flex flex-col gap-[18px]"
      onSubmit={(event) => {
        event.preventDefault();
        const { login } = formValues(event.currentTarget);
        submit(async () => {
          await apiPost("/auth/password/forgot", { login });
          router.push("/verify");
        });
      }}
    >
      <BackLink href="/login">← {t("forgot.back")}</BackLink>
      <Heading title={t("forgot.title")} text={t("forgot.text")} />
      {error && <Notice tone="error">{error}</Notice>}
      <TextField
        label={t("fields.login")}
        name="login"
        autoComplete="username"
        placeholder="01XXXXXXXXX"
        error={fields.login}
      />
      <Button type="submit" size="lg" loading={pending} disabled={!ready}>
        {t("forgot.submit")}
      </Button>
      <p className="text-[13px] text-muted">{t("forgot.limit")}</p>
    </form>
  );
}

const LEVELS = ["empty", "weak", "fair", "good", "strong"] as const;

/** 0 to 4. Anything below 2 does not meet the minimum rule. */
function strength(password: string) {
  if (!password) return 0;
  if (password.length < 8 || !/\d/.test(password)) return 1;
  const extra =
    Number(password.length >= 12) +
    Number(/[^\p{L}\d]/u.test(password) || /\p{Lu}/u.test(password));
  return 2 + extra;
}

/** Used for a forgotten password and to replace a temporary one. */
export function NewPasswordForm({ mode }: { mode: "reset" | "first" }) {
  const t = useTranslations("auth");
  const { submit, ready, pending, error, fields } = useSubmit();
  const router = useRouter();
  const [password, setPassword] = useState("");
  const score = strength(password);

  return (
    <form
      method="post"
      noValidate
      className="flex flex-col gap-[18px]"
      onSubmit={(event) => {
        event.preventDefault();
        const values = formValues(event.currentTarget);
        submit(async () => {
          if (mode === "reset") {
            await apiPost("/auth/password/reset", values);
            router.replace("/login?reset=1");
          } else {
            const { data } = await apiPost<{ data: CurrentUser }>(
              "/auth/password/first",
              values,
            );
            window.location.assign(homePath(data));
          }
        });
      }}
    >
      <Heading title={t(`${mode}.title`)} text={t(`${mode}.text`)} />
      {error && <Notice tone="error">{error}</Notice>}
      <TextField
        label={t("fields.newPassword")}
        name="password"
        type="password"
        autoComplete="new-password"
        onChange={(event) => setPassword(event.target.value)}
        error={fields.password}
      />
      <div className="flex flex-col gap-1.5">
        <div aria-hidden="true" className="grid grid-cols-4 gap-1">
          {[1, 2, 3, 4].map((step) => (
            <span
              key={step}
              className={cn(
                "h-1.5 rounded-full",
                step > score ? "bg-line-strong" : score < 2 ? "bg-danger" : "bg-primary",
              )}
            />
          ))}
        </div>
        <p
          aria-live="polite"
          className={cn(
            "text-[13px] font-bold",
            score >= 2 ? "text-primary" : "text-muted",
          )}
        >
          {score > 0 && `${t(`password.${LEVELS[score]}`)} · `}
          {t("password.rule")}
        </p>
      </div>
      <TextField
        label={t("fields.confirmNew")}
        name="password_confirmation"
        type="password"
        autoComplete="new-password"
      />
      <Button type="submit" size="lg" loading={pending} disabled={!ready}>
        {t("password.save")}
      </Button>
    </form>
  );
}
