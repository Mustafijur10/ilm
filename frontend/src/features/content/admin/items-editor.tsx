"use client";

import { useState } from "react";
import { useLocale, useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { Dialog } from "@/components/ui/dialog";
import { Badge, Card, EmptyState } from "@/components/ui/display";
import { SelectField, Switch } from "@/components/ui/field";
import { BackLink, Notice } from "@/features/auth/parts";
import { ActionButton } from "@/features/action-dialog";
import { useSave } from "@/features/use-save";
import { refreshContent } from "@/lib/actions";
import { apiSend } from "@/lib/api-client";
import {
  BothFields,
  bothOf,
  MoveButtons,
  moved,
  NO_TEXT,
  PictureField,
  type Both,
} from "./fields";
import { KINDS, type Kind } from "./kinds";

export type Item = {
  id: number;
  group: string | null;
  content: Record<string, Both>;
  image: string | null;
  image_url: string | null;
  is_visible: boolean;
};

type Group = "fees" | "guardians" | "tutors" | "families" | "done" | "planned";

export function ItemsEditor({ kind, items }: { kind: Kind; items: Item[] }) {
  const t = useTranslations("adminContent");
  const locale = useLocale() as "bn" | "en";
  const order = useSave();
  const [editing, setEditing] = useState<Item | "new">();
  const [first, second] = Object.keys(KINDS[kind].fields);
  const say = (item: Item, field: string) => item.content[field]?.[locale] ?? "";

  function move(index: number, step: -1 | 1) {
    const ids = moved(items, index, step).map(({ id }) => id);
    order.save(async () => {
      await apiSend("PUT", `/admin/content/${kind}/order`, { ids });
      await refreshContent();
    });
  }

  return (
    <div className="flex max-w-4xl flex-col gap-4">
      <BackLink href="/admin/pages">← {t("back")}</BackLink>
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h2 className="text-xl font-extrabold">{t(`kinds.${kind}`)}</h2>
        <Button onClick={() => setEditing("new")}>{t(`add.${kind}`)}</Button>
      </div>
      {order.error && <Notice tone="error">{order.error}</Notice>}
      {items.length === 0 && <EmptyState title={t("empty")} />}
      <ul className="flex flex-col gap-2.5">
        {items.map((item, index) => (
          <li key={item.id}>
            <Card className="flex flex-wrap items-center gap-3 py-3.5">
              <MoveButtons
                name={say(item, first)}
                index={index}
                last={items.length - 1}
                disabled={order.pending}
                onMove={(step) => move(index, step)}
              />
              <div className="min-w-0 flex-[1_1_240px]">
                <h2 className="font-bold">{say(item, first)}</h2>
                <p className="line-clamp-2 text-sm text-muted">{say(item, second)}</p>
              </div>
              {item.group && <Badge>{t(`groups.${item.group as Group}`)}</Badge>}
              {!item.is_visible && <Badge tone="warning">{t("hidden")}</Badge>}
              <Button
                size="sm"
                variant="outline"
                aria-label={t("editName", { name: say(item, first) })}
                onClick={() => setEditing(item)}
              >
                {t("edit")}
              </Button>
            </Card>
          </li>
        ))}
      </ul>
      <Dialog
        open={editing !== undefined}
        title={t(editing === "new" ? `add.${kind}` : "edit")}
        onClose={() => setEditing(undefined)}
      >
        {editing && (
          <ItemForm
            kind={kind}
            item={editing === "new" ? undefined : editing}
            onDone={() => setEditing(undefined)}
          />
        )}
      </Dialog>
    </div>
  );
}

function ItemForm({ kind, item, onDone }: { kind: Kind; item?: Item; onDone: () => void }) {
  const t = useTranslations("adminContent");
  const { save, ready, pending, error, fields } = useSave();
  const { fields: texts, groups } = KINDS[kind];

  return (
    <form
      method="post"
      noValidate
      className="flex flex-col gap-4"
      onSubmit={(event) => {
        event.preventDefault();
        const form = new FormData(event.currentTarget);
        save(async () => {
          await apiSend(
            item ? "PUT" : "POST",
            item ? `/admin/content/items/${item.id}` : `/admin/content/${kind}`,
            {
              content: Object.fromEntries(
                Object.keys(texts).map((field) => [field, bothOf(form, field)]),
              ),
              ...(groups.length > 0 && { group: form.get("group") }),
              image: form.get("image") || null,
              is_visible: form.has("is_visible"),
            },
          );
          await refreshContent();
        }).then((done) => done && onDone());
      }}
    >
      {error && <Notice tone="error">{error}</Notice>}
      {Object.entries(texts).map(([field, max]) => (
        <BothFields
          key={field}
          label={t(`fields.${field as "question"}`)}
          name={field}
          value={item?.content[field] ?? NO_TEXT}
          max={max}
          rows={max >= 300 ? 5 : undefined}
          rich={field === "answer"}
          errors={fields}
          errorName={`content.${field}`}
        />
      ))}
      {groups.length > 0 && (
        <SelectField label={t("group")} name="group" defaultValue={item?.group ?? undefined}>
          {groups.map((group) => (
            <option key={group} value={group}>
              {t(`groups.${group}`)}
            </option>
          ))}
        </SelectField>
      )}
      {kind === "team" && (
        <PictureField
          label={t("photo")}
          hint={t("photoHint")}
          name="image"
          use="person"
          value={item?.image ?? null}
          url={item?.image_url ?? null}
        />
      )}
      <Switch label={t("visible")} name="is_visible" defaultChecked={item?.is_visible ?? true} />
      <div className="flex flex-wrap items-start justify-between gap-3">
        <Button type="submit" loading={pending} disabled={!ready}>
          {t("save")}
        </Button>
        {item && (
          <ActionButton
            variant="danger"
            send={async () => {
              await apiSend("DELETE", `/admin/content/items/${item.id}`);
              await refreshContent();
              onDone();
            }}
          >
            {t("delete")}
          </ActionButton>
        )}
      </div>
    </form>
  );
}
