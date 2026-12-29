"use client";

import { useState, type FormEvent } from "react";
import { useLocale, useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { Dialog } from "@/components/ui/dialog";
import { Badge, DataTable, type Tone } from "@/components/ui/display";
import { SelectField, TextField } from "@/components/ui/field";
import { SaveBar } from "@/features/save-bar";
import { useSave } from "@/features/use-save";
import { formValues } from "@/features/use-submit";
import { apiSend } from "@/lib/api-client";
import { cn } from "@/lib/cn";
import { formatNumber } from "@/lib/format";
import { NameFields } from "./areas-panel";
import { flatten, type Category } from "./types";

const PARENT = { category: null, subcategory: "category", skill: "subcategory" } as const;
const STATUS_TONES: Record<Category["status"], Tone> = {
  live: "success",
  review: "warning",
  off: "neutral",
};
type Editing = { kind: Category["kind"]; category?: Category };

export function CategoriesPanel({ data }: { data: Category[] }) {
  const t = useTranslations("catalog");
  const locale = useLocale();
  const [open, setOpen] = useState(new Set<number>());
  const [editing, setEditing] = useState<Editing>();
  const name = (item: Category) => (locale === "bn" ? item.name_bn : item.name_en);
  const tutors = (item: Category): number =>
    item.tutors +
    data
      .filter(({ parent_id }) => parent_id === item.id)
      .reduce((sum, child) => sum + tutors(child), 0);

  function flip(id: number) {
    const next = new Set(open);
    if (!next.delete(id)) next.add(id);
    setOpen(next);
  }

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap gap-2">
        {(["category", "subcategory", "skill"] as const).map((kind) => (
          <Button key={kind} size="sm" variant="outline" onClick={() => setEditing({ kind })}>
            {t(`add.${kind}`)}
          </Button>
        ))}
      </div>
      <p className="text-sm leading-normal text-muted">{t("policy")}</p>
      <DataTable
        caption={t("categories")}
        rows={flatten(data, open)}
        rowKey={({ item }) => String(item.id)}
        columns={[
          {
            key: "name",
            header: t("columns.category"),
            cell: ({ item, depth, children }) => (
              <span
                style={{ paddingInlineStart: depth * 22 }}
                className="flex items-center gap-1"
              >
                {children.length > 0 && (
                  <button
                    type="button"
                    aria-expanded={open.has(item.id)}
                    aria-label={t("showInside", { name: name(item) })}
                    onClick={() => flip(item.id)}
                    className="flex size-9 flex-none items-center justify-center rounded-lg hover:bg-surface-2"
                  >
                    <span
                      aria-hidden="true"
                      className={cn("transition", open.has(item.id) && "rotate-90")}
                    >
                      ›
                    </span>
                  </button>
                )}
                <button
                  type="button"
                  onClick={() => setEditing({ kind: item.kind, category: item })}
                  className={cn(
                    "py-1 text-left hover:underline",
                    depth === 0 && "font-bold",
                    children.length === 0 && "pl-10",
                  )}
                >
                  {name(item)}
                </button>
              </span>
            ),
          },
          {
            key: "inside",
            header: t("columns.inside"),
            cell: ({ children }) => children.map(name).join(", ") || "—",
          },
          {
            key: "credentials",
            header: t("columns.credentials"),
            cell: ({ item }) =>
              (locale === "bn" ? item.credentials_bn : item.credentials_en) ?? "—",
          },
          {
            key: "mode",
            header: t("columns.mode"),
            cell: ({ item }) => t(`modes.${item.mode}`),
          },
          {
            key: "tutors",
            header: t("columns.tutors"),
            cell: ({ item }) => formatNumber(tutors(item), locale),
          },
          {
            key: "status",
            header: t("columns.status"),
            cell: ({ item }) => (
              <Badge tone={STATUS_TONES[item.status]}>{t(`status.${item.status}`)}</Badge>
            ),
          },
        ]}
      />
      <Dialog
        open={editing !== undefined}
        title={
          editing?.category
            ? t("edit")
            : editing
              ? t(`add.${editing.kind}`).replace("+ ", "")
              : ""
        }
        onClose={() => setEditing(undefined)}
      >
        {editing && (
          <CategoryForm
            {...editing}
            parents={flatten(data)
              .filter(({ item }) => item.kind === PARENT[editing.kind])
              .map(({ item }) => {
                const above = data.find(({ id }) => id === item.parent_id);
                return {
                  id: item.id,
                  name: above ? `${name(above)} › ${name(item)}` : name(item),
                };
              })}
            onDone={() => setEditing(undefined)}
          />
        )}
      </Dialog>
    </div>
  );
}

function CategoryForm({
  kind,
  category,
  parents,
  onDone,
}: Editing & { parents: { id: number; name: string }[]; onDone: () => void }) {
  const t = useTranslations("catalog");
  const form = useSave();

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const { parent_id, ...values } = formValues(event.currentTarget);
    const body = { ...values, ...(parent_id && { parent_id: Number(parent_id) }) };
    const done = await form.save(() =>
      category
        ? apiSend("PATCH", `/admin/categories/${category.id}`, body)
        : apiSend("POST", "/admin/categories", body),
    );
    if (done) onDone();
  }

  return (
    <form onSubmit={onSubmit} noValidate className="flex flex-col gap-4">
      {!category && kind !== "category" && (
        <SelectField label={t("inside")} name="parent_id" error={form.fields.parent_id}>
          {parents.map(({ id, name }) => (
            <option key={id} value={id}>
              {name}
            </option>
          ))}
        </SelectField>
      )}
      <NameFields item={category} errors={form.fields} />
      <div className="grid items-start gap-4 xs:grid-cols-2">
        <TextField
          label={t("credentialsBn")}
          name="credentials_bn"
          lang="bn"
          defaultValue={category?.credentials_bn ?? ""}
          error={form.fields.credentials_bn}
        />
        <TextField
          label={t("credentialsEn")}
          name="credentials_en"
          lang="en"
          defaultValue={category?.credentials_en ?? ""}
          error={form.fields.credentials_en}
        />
        <SelectField
          label={t("columns.mode")}
          name="mode"
          defaultValue={category?.mode ?? "both"}
          error={form.fields.mode}
        >
          {(["both", "home", "online"] as const).map((mode) => (
            <option key={mode} value={mode}>
              {t(`modes.${mode}`)}
            </option>
          ))}
        </SelectField>
        <SelectField
          label={t("columns.status")}
          name="status"
          hint={t("statusHint")}
          defaultValue={category?.status ?? "off"}
          error={form.fields.status}
        >
          {(["live", "review", "off"] as const).map((status) => (
            <option key={status} value={status}>
              {t(`status.${status}`)}
            </option>
          ))}
        </SelectField>
      </div>
      <SaveBar state={form} />
    </form>
  );
}
