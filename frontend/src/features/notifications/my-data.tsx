"use client";

import { useTranslations } from "next-intl";
import { buttonClass } from "@/components/ui/button";
import { Card } from "@/components/ui/display";
import { TextField } from "@/components/ui/field";
import { ActionDialog } from "@/features/action-dialog";
import { apiPost } from "@/lib/api-client";

const HOME = "/";

/** Take the data along, or end the account. */
export function MyData() {
  const t = useTranslations("myData");
  return (
    <Card className="flex w-full max-w-3xl flex-col gap-3">
      <h2 className="text-[17px] font-extrabold">{t("title")}</h2>
      <p className="text-sm text-muted">{t("text")}</p>
      <div className="flex flex-wrap gap-2.5">
        <a href="/api/v1/auth/my-data" download className={buttonClass({ variant: "outline" })}>
          {t("download")}
        </a>
        <ActionDialog
          label={t("delete")}
          title={t("deleteTitle")}
          submitLabel={t("deleteNow")}
          variant="danger"
          danger
          send={async (values) => {
            await apiPost("/auth/my-data/delete", values);
            // A fresh page: nothing private stays in the memory of the browser.
            window.location.replace(HOME);
          }}
        >
          {(fields) => (
            <>
              <p className="text-sm leading-relaxed">{t("deleteText")}</p>
              <TextField label={t("password")} name="password" type="password" autoComplete="current-password" error={fields.password} />
            </>
          )}
        </ActionDialog>
      </div>
    </Card>
  );
}
