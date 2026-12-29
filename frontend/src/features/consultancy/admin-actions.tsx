"use client";

import { useTranslations } from "next-intl";
import { Card } from "@/components/ui/display";
import { Checkbox, SelectField, TextArea, TextField } from "@/components/ui/field";
import { ActionDialog } from "@/features/action-dialog";
import { SaveBar } from "@/features/save-bar";
import { useSave } from "@/features/use-save";
import { formValues } from "@/features/use-submit";
import { apiPost, apiSend } from "@/lib/api-client";
import { PROOFS, type Proof } from "./types";

export type AdminCategory = {
  id: number;
  name_en: string;
  name_bn: string;
  body_en: string | null;
  body_bn: string | null;
  proof: Proof;
  commission_percent: number;
  is_private: boolean;
  is_featured: boolean;
  is_active: boolean;
  consultants_count: number;
  consultants_min_fee_minor: number | null;
  consultants_max_fee_minor: number | null;
};

const RULES = [
  "hold_minutes",
  "cancel_hours",
  "early_hours",
  "days_ahead",
  "short_percent",
  "follow_up_percent",
  "follow_up_days",
  "chat_days",
] as const;
export type ConsultRules = Record<(typeof RULES)[number], number>;

/** Empty and wrong numbers are left for the API to refuse. */
const whole = (text: string) => (/^\d+$/.test(text.trim()) ? Number(text) : text || null);

export function AddConsultant() {
  const t = useTranslations("consultAdmin");
  return (
    <ActionDialog
      label={t("add")}
      submitLabel={t("addSend")}
      send={({ name, phone, locale }) => apiPost("/admin/consultancy/consultants", { name, phone, locale })}
    >
      {(fields) => (
        <>
          <p className="text-sm text-muted">{t("addText")}</p>
          <TextField label={t("name")} name="name" error={fields.name} />
          <TextField label={t("phone")} name="phone" type="tel" placeholder="01XXXXXXXXX" error={fields.phone} />
          <SelectField label={t("smsLanguage")} name="locale">
            <option value="bn">বাংলা</option>
            <option value="en">English</option>
          </SelectField>
        </>
      )}
    </ActionDialog>
  );
}

export function DecideConsultant({ id, to }: { id: number; to: "verified" | "returned" | "paused" }) {
  const t = useTranslations("consultAdmin.decide");
  return (
    <ActionDialog
      label={t(`${to}.label`)}
      variant={to === "verified" ? "primary" : "outline"}
      danger={to === "paused"}
      send={({ staff_note }) =>
        apiPost(`/admin/consultancy/consultants/${id}/decision`, { status: to, staff_note: staff_note || null })
      }
    >
      {(fields) => (
        <>
          <p className="text-sm leading-relaxed">{t(`${to}.text`)}</p>
          {to !== "verified" && <TextArea label={t("note")} name="staff_note" maxLength={500} error={fields.staff_note} />}
        </>
      )}
    </ActionDialog>
  );
}

export function DecideDispute({ id, reference, left }: { id: number; reference: string; left: string }) {
  const t = useTranslations("consultAdmin.decide");
  return (
    <ActionDialog
      label={t("case")}
      name={t("caseOf", { reference })}
      size="sm"
      className="self-start"
      send={({ refund, warn, answer }) =>
        apiPost(`/admin/consultancy/disputes/${id}/decision`, {
          refund_minor: refund.trim() ? Math.round(Number(refund) * 100) || refund : null,
          warn: warn === "on",
          answer,
        })
      }
    >
      {(fields) => (
        <>
          <TextField label={t("refund")} hint={t("refundHint", { left })} name="refund" inputMode="decimal" error={fields.refund_minor} />
          <Checkbox name="warn" label={t("warn")} />
          <TextArea label={t("answer")} hint={t("answerHint")} name="answer" maxLength={500} error={fields.answer} />
        </>
      )}
    </ActionDialog>
  );
}

export function CategoryForm({ category }: { category?: AdminCategory }) {
  const t = useTranslations("consultAdmin");
  const papers = useTranslations("consult.papers");
  return (
    <ActionDialog
      label={t(category ? "edit" : "addCategory")}
      name={category && t("editOf", { name: category.name_en })}
      submitLabel={t("save")}
      size={category ? "sm" : "md"}
      variant={category ? "outline" : "primary"}
      send={(values) =>
        apiSend(category ? "PUT" : "POST", `/admin/consultancy/categories${category ? `/${category.id}` : ""}`, {
          name_en: values.name_en,
          name_bn: values.name_bn,
          body_en: values.body_en || null,
          body_bn: values.body_bn || null,
          proof: values.proof,
          commission_percent: whole(values.commission_percent),
          is_private: values.is_private === "on",
          is_featured: values.is_featured === "on",
          is_active: values.is_active === "on",
        })
      }
    >
      {(fields) => (
        <>
          <TextField label={t("nameEn")} name="name_en" defaultValue={category?.name_en} error={fields.name_en} />
          <TextField label={t("nameBn")} name="name_bn" lang="bn" defaultValue={category?.name_bn} error={fields.name_bn} />
          <TextArea label={t("bodyEn")} name="body_en" rows={2} maxLength={300} defaultValue={category?.body_en ?? ""} error={fields.body_en} />
          <TextArea
            label={t("bodyBn")}
            name="body_bn"
            lang="bn"
            rows={2}
            maxLength={300}
            defaultValue={category?.body_bn ?? ""}
            error={fields.body_bn}
          />
          <SelectField label={t("columns.proof")} name="proof" defaultValue={category?.proof ?? "none"} error={fields.proof}>
            {PROOFS.map((proof) => (
              <option key={proof} value={proof}>
                {proof === "none" ? t("noProof") : papers(proof)}
              </option>
            ))}
          </SelectField>
          <TextField
            label={t("commission")}
            hint={t("commissionHint")}
            name="commission_percent"
            inputMode="numeric"
            defaultValue={category?.commission_percent ?? 12}
            error={fields.commission_percent}
          />
          <div>
            <Checkbox name="is_private" defaultChecked={category?.is_private} label={t("isPrivate")} />
            <Checkbox name="is_featured" defaultChecked={category?.is_featured} label={t("isFeatured")} />
            <Checkbox name="is_active" defaultChecked={category?.is_active ?? true} label={t("isActive")} />
          </div>
        </>
      )}
    </ActionDialog>
  );
}

export function RulesForm({ rules }: { rules: ConsultRules }) {
  const t = useTranslations("consultAdmin");
  const form = useSave();
  return (
    <Card>
      <form
        method="post"
        noValidate
        className="flex flex-col gap-4"
        onSubmit={(event) => {
          event.preventDefault();
          const values = formValues(event.currentTarget);
          form.save(() =>
            apiSend("PUT", "/admin/settings/consult", Object.fromEntries(RULES.map((name) => [name, whole(values[name])]))),
          );
        }}
      >
        <h2 className="text-[17px] font-extrabold">{t("tabs.rules")}</h2>
        <div className="grid items-start gap-4 sm:grid-cols-2">
          {RULES.map((name) => (
            <TextField
              key={name}
              label={t(`rule.${name}`)}
              name={name}
              inputMode="numeric"
              defaultValue={rules[name]}
              error={form.fields[name]}
            />
          ))}
        </div>
        <SaveBar state={form} />
      </form>
    </Card>
  );
}
