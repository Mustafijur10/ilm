"use client";

import { useEffect, useState } from "react";
import { useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { CodeInput } from "@/components/ui/code-input";
import { useSubmit } from "@/features/use-submit";
import { useRouter } from "@/i18n/navigation";
import { apiPost } from "@/lib/api-client";
import { homePath, type Challenge, type CurrentUser } from "@/lib/session";
import { BackLink, Heading, Notice } from "./parts";

const BACK = {
  register: "/register",
  join: "/classes",
  login: "/login",
  staff_login: "/admin/login",
  reset_password: "/forgot-password",
};

/** Mount with a new key to start again. */
function ResendButton({
  seconds,
  pending,
  onResend,
}: {
  seconds: number;
  pending: boolean;
  onResend: () => void;
}) {
  const t = useTranslations("auth.verify");
  const [left, setLeft] = useState(seconds);

  useEffect(() => {
    const end = Date.now() + seconds * 1000;
    const timer = setInterval(() => {
      const next = Math.max(0, Math.ceil((end - Date.now()) / 1000));
      setLeft(next);
      if (next === 0) clearInterval(timer);
    }, 500);
    return () => clearInterval(timer);
  }, [seconds]);

  return (
    <p className="flex min-h-8 flex-wrap items-center gap-x-1.5 text-sm text-muted">
      {t("missing")}
      {left > 0 ? (
        <span>
          {t.rich("resendIn", {
            time: `${Math.floor(left / 60)}:${String(left % 60).padStart(2, "0")}`,
            b: (text) => <b className="text-ink">{text}</b>,
          })}
        </span>
      ) : (
        <button
          type="button"
          onClick={onResend}
          disabled={pending}
          className="py-1 font-extrabold text-primary hover:underline disabled:opacity-50"
        >
          {t("resend")}
        </button>
      )}
    </p>
  );
}

export function VerifyForm({ challenge: initial }: { challenge: Challenge }) {
  const t = useTranslations("auth.verify");
  const router = useRouter();
  const verify = useSubmit();
  const resend = useSubmit();
  const [challenge, setChallenge] = useState(initial);
  const [sends, setSends] = useState(0);
  const [code, setCode] = useState("");
  const error = verify.error ?? verify.fields.code ?? resend.error;

  async function onVerify() {
    const ok = await verify.submit(async () => {
      const { data } = await apiPost<{
        data: { next: "home" | "open" | "reset_password"; path?: string; user?: CurrentUser };
      }>("/auth/otp/verify", { code });
      if (data.path) window.location.assign(data.path);
      else if (data.user) window.location.assign(homePath(data.user));
      else router.replace("/reset-password");
    });
    if (!ok) setCode("");
  }

  function onResend() {
    resend.submit(
      async () => {
        const { data } = await apiPost<{ data: { challenge: Challenge } }>(
          "/auth/otp/resend",
        );
        setChallenge(data.challenge);
        setSends((count) => count + 1);
        setCode("");
      },
      { stayBusy: false },
    );
  }

  return (
    <form
      method="post"
      noValidate
      className="flex flex-col gap-[18px]"
      onSubmit={(event) => {
        event.preventDefault();
        onVerify();
      }}
    >
      <BackLink href={BACK[challenge.purpose]}>← {t("back")}</BackLink>
      <Heading
        title={t("title")}
        text={t.rich(challenge.sent_to ? "sentTo" : "sentToAccount", {
          phone: () => (
            <b dir="ltr" className="whitespace-nowrap text-ink">
              {challenge.sent_to}
            </b>
          ),
        })}
      />
      {error ? (
        <Notice tone="error">{error}</Notice>
      ) : (
        sends > 0 && <Notice tone="success">{t("sentAgain")}</Notice>
      )}
      <CodeInput label={t("code")} value={code} onChange={setCode} />
      <Button
        type="submit"
        size="lg"
        loading={verify.pending}
        disabled={code.length !== 6}
      >
        {t("submit")}
      </Button>
      <ResendButton
        key={sends}
        seconds={challenge.resend_in}
        pending={resend.pending}
        onResend={onResend}
      />
    </form>
  );
}
