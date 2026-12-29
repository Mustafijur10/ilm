"use client";

import { useState } from "react";
import { useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { Dialog } from "@/components/ui/dialog";
import { SelectField } from "@/components/ui/field";
import { Notice } from "@/features/auth/parts";
import { useSave } from "@/features/use-save";
import { formValues } from "@/features/use-submit";
import { apiPost } from "@/lib/api-client";

/** Shortlist or decline a tutor who applied. */
export function DecisionButtons({
  requirement,
  application,
  shortlisted,
}: {
  requirement: number;
  application: number;
  shortlisted: boolean;
}) {
  const t = useTranslations("guardian");
  const { save, ready, pending, error } = useSave();
  const decide = (shortlist: boolean) =>
    save(() =>
      apiPost(`/guardian/requirements/${requirement}/applications/${application}/decision`, {
        shortlist,
      }),
    );
  return (
    <div className="flex flex-col gap-2">
      {error && <Notice tone="error">{error}</Notice>}
      <div className="flex flex-wrap gap-2">
        {!shortlisted && (
          <Button loading={pending} disabled={!ready} onClick={() => decide(true)}>
            {t("shortlist")}
          </Button>
        )}
        <Button
          variant={shortlisted ? "ghost" : "outline"}
          disabled={!ready || pending}
          onClick={() => decide(false)}
        >
          {t("decline")}
        </Button>
      </div>
      {!shortlisted && <p className="text-[13px] text-muted">{t("shortlistNote")}</p>}
    </div>
  );
}

const REASONS = ["found_elsewhere", "not_needed", "other"] as const;

/** For guardians, and with `staff` for the admin board. */
export function CloseRequirement({ id, staff = false }: { id: number; staff?: boolean }) {
  const t = useTranslations("guardian");
  const { save, ready, pending, error } = useSave();
  const [open, setOpen] = useState(false);
  const reasons = staff ? ([...REASONS, "unreachable"] as const) : REASONS;

  return (
    <>
      <Button variant="ghost" className="self-start" disabled={!ready} onClick={() => setOpen(true)}>
        {t("close")}
      </Button>
      <Dialog open={open} title={t("close")} onClose={() => setOpen(false)}>
        <form
          method="post"
          noValidate
          className="flex flex-col gap-4"
          onSubmit={(event) => {
            event.preventDefault();
            const { reason } = formValues(event.currentTarget);
            save(() =>
              apiPost(`/${staff ? "admin" : "guardian"}/requirements/${id}/close`, { reason }),
            ).then((done) => done && setOpen(false));
          }}
        >
          {error && <Notice tone="error">{error}</Notice>}
          <p className="text-sm text-muted">{t("closeText")}</p>
          <SelectField label={t("closeWhy")} name="reason">
            {reasons.map((reason) => (
              <option key={reason} value={reason}>
                {t(`reasons.${reason}`)}
              </option>
            ))}
          </SelectField>
          <Button type="submit" variant="danger" loading={pending}>
            {t("close")}
          </Button>
        </form>
      </Dialog>
    </>
  );
}
