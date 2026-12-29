"use client";

import { useState } from "react";
import { useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { SelectField, TextArea } from "@/components/ui/field";
import { Notice } from "@/features/auth/parts";
import { useSubmit } from "@/features/use-submit";
import { useRouter } from "@/i18n/navigation";
import { apiPost } from "@/lib/api-client";
import type { ReviewReason } from "@/lib/session";

const REASONS: ReviewReason[] = [
  "false_information",
  "duplicate",
  "outside_area",
  "unreachable",
];

type Decision = "approved" | "info_requested" | "rejected";

export function DecisionForm({ userId, next }: { userId: number; next: string }) {
  const t = useTranslations("approvals");
  const reasons = useTranslations("reviewReasons");
  const router = useRouter();
  const { submit, pending, error, fields } = useSubmit();
  const [reason, setReason] = useState("");
  const [note, setNote] = useState("");
  const [chosen, setChosen] = useState<Decision>();

  function decide(decision: Decision) {
    setChosen(decision);
    submit(async () => {
      await apiPost(`/admin/approvals/${userId}/decision`, {
        decision,
        reason: decision === "approved" ? null : reason || null,
        note: note || null,
      });
      router.replace(next);
      router.refresh();
    });
  }

  const button = (decision: Decision) => ({
    loading: pending && chosen === decision,
    disabled: pending,
    onClick: () => decide(decision),
  });

  return (
    <div className="flex flex-col gap-4">
      {error && <Notice tone="error">{error}</Notice>}
      <SelectField
        label={t("reason")}
        value={reason}
        onChange={(event) => setReason(event.target.value)}
        error={fields.reason}
      >
        <option value="">—</option>
        {REASONS.map((id) => (
          <option key={id} value={id}>
            {reasons(id)}
          </option>
        ))}
      </SelectField>
      <TextArea
        label={t("note")}
        hint={t("noteHint")}
        rows={2}
        maxLength={1000}
        value={note}
        onChange={(event) => setNote(event.target.value)}
        error={fields.note}
      />
      <div className="flex flex-wrap gap-2">
        <Button className="flex-[1_1_120px]" {...button("approved")}>
          {t("approve")}
        </Button>
        <Button
          variant="outline"
          className="flex-[1_1_120px]"
          {...button("info_requested")}
        >
          {t("askInfo")}
        </Button>
        <Button variant="danger" className="flex-[1_1_100%]" {...button("rejected")}>
          {t("reject")}
        </Button>
      </div>
      <p className="text-xs text-muted">{t("logged")}</p>
    </div>
  );
}
