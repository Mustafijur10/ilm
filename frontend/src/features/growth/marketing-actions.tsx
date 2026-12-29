"use client";

import { useState, type MouseEvent } from "react";
import { useLocale, useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { SelectField, TextArea, TextField } from "@/components/ui/field";
import { ActionDialog } from "@/features/action-dialog";
import { formValues } from "@/features/use-submit";
import { apiPost, apiSend } from "@/lib/api-client";
import { formatNumber } from "@/lib/format";
import { CHANNELS, type Channel } from "./types";

export const ROLES = ["guardian", "tutor", "family", "student"] as const;
type Choice = { id: number; name: string };
export type Lists = { areas: Choice[]; levels: Choice[] };
export type Campaign = {
  id: number;
  kind: "link" | "sms";
  name: string;
  channel: Channel;
  note: string | null;
  path: string;
  is_draft: boolean;
  role: (typeof ROLES)[number] | null;
  area_id: number | null;
  class_level_id: number | null;
  text_en: string | null;
  text_bn: string | null;
  sends_at: string | null;
  recipients: number | null;
  starts_on: string;
  ends_on: string | null;
  state: "draft" | "scheduled" | "running" | "ended" | "sent";
  area: string | null;
  level: string | null;
  people: number;
  link: string;
};

const HOURS_AHEAD = 6 * 60 * 60 * 1000;
/** The time in Bangladesh, as the browser's date field wants it. */
const inDhaka = (time: number) => new Date(time + HOURS_AHEAD).toISOString().slice(0, 16);
const audience = ({ role, area_id, class_level_id }: Record<string, string>) => ({
  role,
  area_id: area_id || null,
  class_level_id: (role === "guardian" && class_level_id) || null,
});

function Fields({
  fields,
  campaign,
  lists,
  today,
}: {
  fields: Record<string, string | undefined>;
  campaign?: Campaign;
  lists: Lists;
  today: string;
}) {
  const t = useTranslations("marketing");
  const roles = useTranslations("roles");
  const locale = useLocale();
  const [kind, setKind] = useState<string>(campaign?.kind ?? "link");
  const [role, setRole] = useState<string>(campaign?.role ?? "guardian");
  const [people, setPeople] = useState<number>();

  async function count(event: MouseEvent<HTMLButtonElement>) {
    const values = formValues(event.currentTarget.form!);
    const answer = await apiPost<{ data: { people: number } }>("/admin/marketing/audience", audience(values)).catch(
      () => null,
    );
    setPeople(answer?.data.people);
  }

  return (
    <>
      {campaign ? (
        <input type="hidden" name="kind" value={kind} />
      ) : (
        <SelectField label={t("kind")} name="kind" value={kind} onChange={(event) => setKind(event.target.value)}>
          <option value="link">{t("kinds.link")}</option>
          <option value="sms">{t("kinds.sms")}</option>
        </SelectField>
      )}
      <TextField label={t("name")} name="name" maxLength={120} defaultValue={campaign?.name} error={fields.name} />
      <TextField label={t("path")} hint={t("pathHint")} name="path" defaultValue={campaign?.path ?? "/"} error={fields.path} />
      {kind === "link" ? (
        <>
          <SelectField label={t("channelLabel")} name="channel" defaultValue={campaign?.channel} error={fields.channel}>
            {CHANNELS.filter((item) => item !== "sms" && item !== "phone").map((item) => (
              <option key={item} value={item}>
                {t(`channel.${item}`)}
              </option>
            ))}
          </SelectField>
          <div className="grid gap-4 xs:grid-cols-2">
            <TextField label={t("starts")} name="starts_on" type="date" defaultValue={campaign?.starts_on ?? today} error={fields.starts_on} />
            <TextField label={t("ends")} name="ends_on" type="date" defaultValue={campaign?.ends_on ?? ""} error={fields.ends_on} />
          </div>
        </>
      ) : (
        <>
          <div className="grid gap-4 xs:grid-cols-2">
            <SelectField label={t("to")} name="role" value={role} onChange={(event) => setRole(event.target.value)} error={fields.role}>
              {ROLES.map((item) => (
                <option key={item} value={item}>
                  {roles(item)}
                </option>
              ))}
            </SelectField>
            <SelectField label={t("area")} name="area_id" defaultValue={campaign?.area_id ?? ""} error={fields.area_id}>
              <option value="">{t("everywhere")}</option>
              {lists.areas.map((area) => (
                <option key={area.id} value={area.id}>
                  {area.name}
                </option>
              ))}
            </SelectField>
          </div>
          {role === "guardian" && (
            <SelectField label={t("level")} name="class_level_id" defaultValue={campaign?.class_level_id ?? ""} error={fields.class_level_id}>
              <option value="">{t("anyLevel")}</option>
              {lists.levels.map((level) => (
                <option key={level.id} value={level.id}>
                  {level.name}
                </option>
              ))}
            </SelectField>
          )}
          <div className="flex flex-wrap items-center gap-3">
            <Button variant="outline" size="sm" onClick={count}>
              {t("count")}
            </Button>
            <p role="status" className="text-sm">
              {people !== undefined && t("people", { count: people, number: formatNumber(people, locale) })}
            </p>
          </div>
          <TextArea label={t("textBn")} hint={t("textHint")} name="text_bn" rows={3} maxLength={300} defaultValue={campaign?.text_bn ?? ""} error={fields.text_bn} />
          <TextArea label={t("textEn")} name="text_en" rows={3} maxLength={300} defaultValue={campaign?.text_en ?? ""} error={fields.text_en} />
          <TextField
            label={t("sends")}
            hint={t("sendsHint")}
            name="sends_at"
            type="datetime-local"
            defaultValue={campaign?.sends_at ? inDhaka(Date.parse(campaign.sends_at)) : `${today}T18:00`}
            error={fields.sends_at}
          />
        </>
      )}
      <TextField label={t("note")} name="note" maxLength={200} defaultValue={campaign?.note ?? ""} error={fields.note} />
      <SelectField label={t("ready")} name="is_draft" defaultValue={String(campaign?.is_draft ?? true)}>
        <option value="true">{t("draft")}</option>
        <option value="false">{t(kind === "sms" ? "readySms" : "readyLink")}</option>
      </SelectField>
    </>
  );
}

export function CampaignForm({ campaign, lists, today }: { campaign?: Campaign; lists: Lists; today: string }) {
  const t = useTranslations("marketing");
  return (
    <ActionDialog
      label={t(campaign ? "edit" : "add")}
      name={campaign && t("editOf", { name: campaign.name })}
      submitLabel={t("save")}
      size={campaign ? "sm" : "md"}
      variant={campaign ? "outline" : "primary"}
      send={(values) => {
        const { name, path, note, kind } = values;
        const common = { kind, name, path, note: note || null, is_draft: values.is_draft === "true" };
        return apiSend(
          campaign ? "PUT" : "POST",
          `/admin/marketing/campaigns${campaign ? `/${campaign.id}` : ""}`,
          kind === "link"
            ? { ...common, channel: values.channel, starts_on: values.starts_on, ends_on: values.ends_on || null }
            : {
                ...common,
                ...audience(values),
                text_en: values.text_en,
                text_bn: values.text_bn,
                sends_at: values.sends_at && `${values.sends_at}:00+06:00`,
              },
        );
      }}
    >
      {(fields) => <Fields fields={fields} campaign={campaign} lists={lists} today={today} />}
    </ActionDialog>
  );
}

export function DeleteCampaign({ id, name }: { id: number; name: string }) {
  const t = useTranslations("marketing");
  return (
    <ActionDialog
      label={t("delete")}
      name={t("deleteOf", { name })}
      size="sm"
      variant="outline"
      danger
      send={() => apiSend("DELETE", `/admin/marketing/campaigns/${id}`)}
    >
      <p className="text-sm leading-relaxed">{t("deleteText")}</p>
    </ActionDialog>
  );
}

/** Falls back to selecting the text where the browser forbids copying. */
export function CopyLink({ link, label }: { link: string; label: string }) {
  const t = useTranslations("marketing");
  const [copied, setCopied] = useState(false);
  return (
    <div className="flex max-w-xl flex-wrap items-center gap-2">
      <input
        readOnly
        aria-label={label}
        value={link}
        onFocus={(event) => event.target.select()}
        className="min-h-11 min-w-0 flex-[1_1_220px] rounded-xl border border-line-strong bg-surface-2 px-3.5 text-sm"
      />
      <Button
        variant="outline"
        aria-label={`${t("copy")}: ${label}`}
        onClick={(event) => {
          const field = event.currentTarget.previousElementSibling as HTMLInputElement;
          field.select();
          navigator.clipboard?.writeText(link).then(
            () => setCopied(true),
            () => setCopied(false),
          );
        }}
      >
        {t("copy")}
      </Button>
      <span role="status" className="text-sm font-bold text-success-ink">
        {copied && t("copied")}
      </span>
    </div>
  );
}
