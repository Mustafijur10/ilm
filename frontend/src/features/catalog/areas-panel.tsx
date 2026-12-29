"use client";

import { useState, type FormEvent } from "react";
import { useLocale, useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { Dialog } from "@/components/ui/dialog";
import { Badge, DataTable } from "@/components/ui/display";
import { SelectField, Switch, TextField } from "@/components/ui/field";
import { Notice } from "@/features/auth/parts";
import { SaveBar } from "@/features/save-bar";
import { useSave } from "@/features/use-save";
import { formValues } from "@/features/use-submit";
import { apiSend } from "@/lib/api-client";
import { cn } from "@/lib/cn";
import { formatNumber } from "@/lib/format";
import { flatten, type Area, type AreaList } from "./types";

const PARENT = { city: null, area: "city", sub_area: "area" } as const;
type Editing = { kind: Area["kind"]; area?: Area };

export function AreasPanel({ data, gate, coordinators }: AreaList) {
  const t = useTranslations("catalog");
  const locale = useLocale();
  const number = (value: number) => formatNumber(value, locale);
  const name = (area: Area) => (locale === "bn" ? area.name_bn : area.name_en);
  const toggle = useSave();
  const [editing, setEditing] = useState<Editing>();
  const rows = flatten(data);

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap gap-2">
        {(["city", "area", "sub_area"] as const).map((kind) => (
          <Button key={kind} size="sm" variant="outline" onClick={() => setEditing({ kind })}>
            {t(`add.${kind}`)}
          </Button>
        ))}
      </div>
      <Notice tone="info">
        {t.rich("gate", {
          b: (text) => <b>{text}</b>,
          tutors: number(gate.min_tutors),
          percent: number(gate.min_female_percent),
        })}
      </Notice>
      {toggle.error && <Notice tone="error">{toggle.error}</Notice>}
      <DataTable
        caption={t("areas")}
        rows={rows}
        rowKey={({ item }) => String(item.id)}
        columns={[
          {
            key: "name",
            header: t("columns.area"),
            cell: ({ item, depth }) => (
              <button
                type="button"
                onClick={() => setEditing({ kind: item.kind, area: item })}
                style={{ paddingInlineStart: depth * 22 }}
                className={cn("py-1 text-left hover:underline", depth < 2 && "font-bold")}
              >
                {name(item)}
              </button>
            ),
          },
          {
            key: "tutors",
            header: t("columns.tutors"),
            cell: ({ item }) => number(item.tutors),
          },
          {
            key: "female",
            header: t("columns.female"),
            cell: ({ item }) =>
              item.female_percent === null ? "—" : `${number(item.female_percent)}%`,
          },
          {
            key: "coordinator",
            header: t("columns.coordinator"),
            cell: ({ item }) => item.coordinator?.name ?? "—",
          },
          {
            key: "gate",
            header: t("columns.gate"),
            cell: ({ item }) => (
              <Badge tone={item.passes ? "success" : "warning"}>
                {t(item.passes ? "passes" : "building")}
              </Badge>
            ),
          },
          {
            key: "live",
            header: t("columns.live"),
            cell: ({ item }) => (
              <Switch
                label={t("liveLabel", { name: name(item) })}
                hideLabel
                checked={item.is_live}
                disabled={toggle.pending}
                onChange={(event) => {
                  const is_live = event.target.checked;
                  toggle.save(() => apiSend("PATCH", `/admin/areas/${item.id}`, { is_live }));
                }}
              />
            ),
          },
        ]}
      />
      <Dialog
        open={editing !== undefined}
        title={
          editing?.area ? t("edit") : editing ? t(`add.${editing.kind}`).replace("+ ", "") : ""
        }
        onClose={() => setEditing(undefined)}
      >
        {editing && (
          <AreaForm
            {...editing}
            parents={data.filter(({ kind }) => kind === PARENT[editing.kind])}
            coordinators={coordinators}
            onDone={() => setEditing(undefined)}
          />
        )}
      </Dialog>
    </div>
  );
}

function AreaForm({
  kind,
  area,
  parents,
  coordinators,
  onDone,
}: Editing & {
  parents: Area[];
  coordinators: AreaList["coordinators"];
  onDone: () => void;
}) {
  const t = useTranslations("catalog");
  const locale = useLocale();
  const form = useSave();

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const { parent_id, coordinator_id, ...names } = formValues(event.currentTarget);
    const body = {
      ...names,
      coordinator_id: coordinator_id ? Number(coordinator_id) : null,
      ...(parent_id && { parent_id: Number(parent_id) }),
    };
    const done = await form.save(() =>
      area
        ? apiSend("PATCH", `/admin/areas/${area.id}`, body)
        : apiSend("POST", "/admin/areas", body),
    );
    if (done) onDone();
  }

  return (
    <form onSubmit={onSubmit} noValidate className="flex flex-col gap-4">
      {!area && kind !== "city" && (
        <SelectField label={t("inside")} name="parent_id" error={form.fields.parent_id}>
          {parents.map((parent) => (
            <option key={parent.id} value={parent.id}>
              {locale === "bn" ? parent.name_bn : parent.name_en}
            </option>
          ))}
        </SelectField>
      )}
      <NameFields item={area} errors={form.fields} />
      <SelectField
        label={t("columns.coordinator")}
        name="coordinator_id"
        hint={t("coordinatorHint")}
        defaultValue={area?.coordinator?.id ?? ""}
        error={form.fields.coordinator_id}
      >
        <option value="">—</option>
        {coordinators.map(({ id, name }) => (
          <option key={id} value={id}>
            {name}
          </option>
        ))}
      </SelectField>
      <SaveBar state={form} />
    </form>
  );
}

export function NameFields({
  item,
  errors,
}: {
  item?: { name_en: string; name_bn: string };
  errors: Record<string, string>;
}) {
  const t = useTranslations("catalog");
  return (
    <div className="grid items-start gap-4 xs:grid-cols-2">
      <TextField
        label={t("nameBn")}
        name="name_bn"
        lang="bn"
        defaultValue={item?.name_bn}
        error={errors.name_bn}
      />
      <TextField
        label={t("nameEn")}
        name="name_en"
        lang="en"
        defaultValue={item?.name_en}
        error={errors.name_en}
      />
    </div>
  );
}
