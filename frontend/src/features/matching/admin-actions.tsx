"use client";

import { useState, type FormEvent } from "react";
import { useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { Badge, Card, DataTable } from "@/components/ui/display";
import { Checkbox, TextField } from "@/components/ui/field";
import { Notice } from "@/features/auth/parts";
import { StartPlacement } from "@/features/placements/actions";
import { useSave } from "@/features/use-save";
import { useSubmit } from "@/features/use-submit";
import { useRouter } from "@/i18n/navigation";
import { apiPost } from "@/lib/api-client";
import {
  readValues,
  RelationField,
  RequirementFields,
  toRequirement,
  type FieldsProps,
} from "./requirement-fields";
import type { ApplicationStatus } from "./types";

const FACTORS = [
  "subject",
  "location",
  "time",
  "budget",
  "qualification",
  "experience",
  "reviews",
] as const;

export type Candidate = {
  id: number;
  slug: string;
  name: string;
  institution: string | null;
  areas: string[];
  percent: number;
  points: Record<(typeof FACTORS)[number], { points: number | null; of: number }>;
  application: ApplicationStatus | null;
  application_id: number | null;
  /** A guardian did not pay this tutor before. */
  priority: boolean;
};

const MOST = 5;

export function ManualMatch({
  requirement,
  candidates,
  salaryMinor,
}: {
  requirement: number;
  salaryMinor: number;
  candidates: Candidate[];
}) {
  const t = useTranslations("board");
  const { save, saved, ready, pending, error } = useSave();
  const [picked, setPicked] = useState<number[]>([]);
  const max = candidates[0]?.points;

  return (
    <div className="flex flex-col gap-4">
      {error && <Notice tone="error">{error}</Notice>}
      {saved && <Notice tone="success">{t("sent")}</Notice>}
      <DataTable
        caption={t("candidates")}
        rows={candidates}
        rowKey={(row) => String(row.id)}
        columns={[
          {
            key: "pick",
            header: t("pick"),
            cell: (row) =>
              row.application === "shortlisted" && row.application_id ? (
                <StartPlacement application={row.application_id} tutor={row.name} salaryMinor={salaryMinor} staff />
              ) : row.application ? (
                <Badge>{t("alreadyIn")}</Badge>
              ) : (
                <Checkbox
                  label={<span className="sr-only">{t("pickOf", { name: row.name })}</span>}
                  checked={picked.includes(row.id)}
                  disabled={!picked.includes(row.id) && picked.length >= MOST}
                  onChange={(event) =>
                    setPicked(
                      event.target.checked
                        ? [...picked, row.id]
                        : picked.filter((id) => id !== row.id),
                    )
                  }
                />
              ),
          },
          {
            key: "tutor",
            header: t("tutor"),
            cell: (row) => (
              <>
                <a href={`/tutor/${row.slug}`} target="_blank" className="font-bold hover:underline">
                  {row.name}
                </a>
                {row.priority && <Badge tone="warning">{t("priority")}</Badge>}
                <div className="text-xs text-muted">
                  {[row.institution, row.areas.slice(0, 2).join(", ")].filter(Boolean).join(" · ")}
                </div>
              </>
            ),
          },
          ...FACTORS.map((factor) => ({
            key: factor,
            header: `${t(`factors.${factor}`)} ${max?.[factor].of ?? ""}`,
            cell: (row: Candidate) => row.points[factor].points ?? "—",
          })),
          {
            key: "score",
            header: t("score"),
            cell: (row) => <b className="text-primary-ink">{row.percent}%</b>,
          },
        ]}
      />
      <div className="flex flex-wrap items-center justify-between gap-3">
        <p className="text-sm text-muted">
          {t.rich("selected", {
            count: picked.length,
            b: (text) => <b className="text-ink">{text}</b>,
          })}
        </p>
        <Button
          loading={pending}
          disabled={!ready || !picked.length}
          onClick={() =>
            save(() =>
              apiPost(`/admin/requirements/${requirement}/suggestions`, { tutor_ids: picked }),
            ).then((done) => done && setPicked([]))
          }
        >
          {t("send")}
        </Button>
      </div>
    </div>
  );
}

export function PhoneRequirementForm(props: Pick<FieldsProps, "options" | "cities">) {
  const t = useTranslations("board");
  const router = useRouter();
  const { submit, ready, pending, error, fields } = useSubmit();

  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const values = readValues(event.currentTarget);
    submit(async () => {
      const { data } = await apiPost<{ data: { id: number } }>("/admin/requirements", {
        ...toRequirement(values),
        name: values.name[0],
        phone: values.phone[0],
      });
      router.push(`/admin/requirements?job=${data.id}`);
    });
  }

  return (
    <Card className="max-w-3xl">
      <form method="post" noValidate onSubmit={onSubmit} className="flex flex-col gap-7">
        <Notice tone="info">{t("phoneText")}</Notice>
        <div className="flex flex-col gap-[18px]">
          <h2 className="text-xl font-extrabold">{t("caller")}</h2>
          <div className="grid items-start gap-4 sm:grid-cols-2">
            <TextField label={t("name")} name="name" error={fields.name} />
            <TextField
              label={t("phone")}
              name="phone"
              type="tel"
              placeholder="01XXXXXXXXX"
              error={fields.phone}
            />
            <RelationField error={fields.relation} />
          </div>
        </div>
        <RequirementFields {...props} errors={fields} />
        {error && <Notice tone="error">{error}</Notice>}
        <Button type="submit" size="lg" loading={pending} disabled={!ready}>
          {t("save")}
        </Button>
      </form>
    </Card>
  );
}
