"use client";

import type { ChangeEvent, FormEvent } from "react";
import { useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { Checkbox, TextField } from "@/components/ui/field";
import { Tabs } from "@/components/ui/tabs";
import { formValues, useSubmit } from "@/features/use-submit";
import { useRouter } from "@/i18n/navigation";
import { apiPost } from "@/lib/api-client";
import { homePath, type CurrentUser } from "@/lib/session";
import { Heading, Notice, TextLink } from "./parts";

type Result = { data: { next: "verify" | "home"; user?: CurrentUser } };

/**
 * Switching tabs keeps what was typed. React does not hold the text itself:
 * it would erase whatever people type before the page has fully loaded.
 */
function copyToOtherTab(event: ChangeEvent<HTMLInputElement>) {
  const { form, name, value } = event.target;
  for (const other of document.querySelectorAll<HTMLInputElement>(`input[name="${name}"]`)) {
    if (other.form !== form) other.value = value;
  }
}

function PasswordForm({ staff }: { staff: boolean }) {
  const t = useTranslations("auth");
  const router = useRouter();
  const { submit, ready, pending, error, fields } = useSubmit();

  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const values = formValues(event.currentTarget);
    submit(async () => {
      const { data } = await apiPost<Result>("/auth/login", {
        login: values.login,
        password: values.password,
        remember: values.remember === "on",
      });
      if (data.user) window.location.assign(homePath(data.user));
      else router.push("/verify");
    });
  }

  return (
    <form method="post" onSubmit={onSubmit} noValidate className="flex flex-col gap-[18px]">
      {error && <Notice tone="error">{error}</Notice>}
      <TextField
        label={staff ? t("staff.login") : t("fields.login")}
        name="login"
        autoComplete="username"
        placeholder="01XXXXXXXXX"
        onChange={copyToOtherTab}
        error={fields.login}
      />
      <TextField
        label={t("fields.password")}
        name="password"
        type="password"
        autoComplete="current-password"
        error={fields.password}
      />
      {!staff && (
        <div className="flex flex-wrap items-center justify-between gap-x-4">
          <Checkbox name="remember" defaultChecked label={t("login.remember")} />
          <TextLink href="/forgot-password" className="py-2 text-sm">
            {t("login.forgot")}
          </TextLink>
        </div>
      )}
      <Button type="submit" size="lg" loading={pending} disabled={!ready}>
        {t("login.submit")}
      </Button>
    </form>
  );
}

function CodeForm() {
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
        const values = formValues(event.currentTarget);
        submit(async () => {
          await apiPost("/auth/otp/send", { login: values.login });
          router.push("/verify");
        });
      }}
    >
      {error && <Notice tone="error">{error}</Notice>}
      <TextField
        label={t("fields.login")}
        name="login"
        autoComplete="username"
        placeholder="01XXXXXXXXX"
        onChange={copyToOtherTab}
        error={fields.login}
      />
      <Button type="submit" size="lg" loading={pending} disabled={!ready}>
        {t("login.sendCode")}
      </Button>
    </form>
  );
}

export function LoginForm() {
  const t = useTranslations("auth.login");

  return (
    <>
      <Heading title={t("title")} text={t("text")} />
      <Tabs
        fill
        label={t("method")}
        tabs={[
          {
            id: "password",
            label: t("password"),
            content: <PasswordForm staff={false} />,
          },
          { id: "code", label: t("code"), content: <CodeForm /> },
        ]}
      />
      <p className="text-center text-sm text-muted">
        {t("new")} <TextLink href="/register">{t("create")}</TextLink>
      </p>
    </>
  );
}

export function StaffLoginForm() {
  const t = useTranslations("auth.staff");

  return (
    <>
      <Heading title={t("title")} text={t("text")} />
      <PasswordForm staff />
      <p className="text-[13px] leading-normal text-muted">{t("forgot")}</p>
    </>
  );
}
