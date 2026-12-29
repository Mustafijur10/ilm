"use client";

import { useRef, useState } from "react";
import { useFormatter, useLocale, useTranslations } from "next-intl";
import { Button, ButtonLink } from "@/components/ui/button";
import { Badge, Card } from "@/components/ui/display";
import { Switch, TextField } from "@/components/ui/field";
import { ActionDialog } from "@/features/action-dialog";
import { BackLink, Notice } from "@/features/auth/parts";
import { useSave } from "@/features/use-save";
import { useRouter } from "@/i18n/navigation";
import { refreshContent } from "@/lib/actions";
import { apiPost, apiSend } from "@/lib/api-client";
import {
  BothFields,
  bothOf,
  MoveButtons,
  moved,
  NO_TEXT,
  PictureField,
  type Both,
} from "./fields";

type Block = { block: string | null; visible: boolean; title: Both; text: Both };
export type EditedPage = {
  id: number;
  slug: string;
  kind: "built_in" | "policy" | "custom";
  in_footer: boolean;
  published_at: string | null;
  updated_at: string;
  editor: string | null;
  is_live: boolean;
  has_draft: boolean;
  content: {
    title: Both;
    intro: Both;
    meta_title: Both;
    meta_description: Both;
    share_image: string | null;
    sections: Block[];
  };
  share_image_url: string | null;
};

/** Designed parts whose heading or text is not shown need no boxes for them. */
const PLAIN = ["carousel", "numbers", "mission", "promises"];
const TITLE_ONLY = ["categories", "steps", "levels", "journey", "team"];

export function NewPage() {
  const t = useTranslations("adminPages");
  const router = useRouter();
  return (
    <ActionDialog
      label={t("new")}
      submitLabel={t("create")}
      send={async (values) => {
        const { data } = await apiPost<{ data: { id: number } }>("/admin/pages", {
          title: { en: values["title.en"], bn: values["title.bn"] },
          slug: values.slug,
        });
        router.push(`/admin/pages/${data.id}`);
      }}
    >
      {(fields) => (
        <>
          <BothFields
            label={t("pageTitle")}
            name="title"
            value={NO_TEXT}
            max={120}
            errors={fields as Record<string, string>}
          />
          <TextField
            label={t("slug")}
            name="slug"
            maxLength={80}
            hint={t("slugHint")}
            error={fields.slug}
          />
        </>
      )}
    </ActionDialog>
  );
}

export function PageEditor({ page }: { page: EditedPage }) {
  const t = useTranslations("adminPages");
  const locale = useLocale() as "bn" | "en";
  const format = useFormatter();
  const router = useRouter();
  const form = useRef<HTMLFormElement>(null);
  const { save, saved, ready, pending, error, fields } = useSave();
  const [sections, setSections] = useState(() =>
    page.content.sections.map((section, key) => ({ key, ...section })),
  );
  const next = useRef(sections.length);
  const base = `/admin/pages/${page.id}`;
  const address =
    page.slug === "home" ? "/" : page.kind === "custom" ? `/pages/${page.slug}` : `/${page.slug}`;

  function send(publish: boolean) {
    const data = new FormData(form.current!);
    const content = {
      title: bothOf(data, "title"),
      intro: bothOf(data, "intro"),
      meta_title: bothOf(data, "meta_title"),
      meta_description: bothOf(data, "meta_description"),
      share_image: data.get("share_image") || null,
      sections: sections.map(({ key, block, visible, title, text }) => ({
        block,
        visible,
        title: data.has(`title-${key}.en`) ? bothOf(data, `title-${key}`) : title,
        text: data.has(`text-${key}.en`) ? bothOf(data, `text-${key}`) : text,
      })),
    };
    return save(async () => {
      await apiSend("PUT", base, { content, in_footer: data.has("in_footer"), publish });
      if (publish) await refreshContent();
    });
  }

  const change = (index: number, part: Partial<Block>) =>
    setSections(sections.map((item, at) => (at === index ? { ...item, ...part } : item)));
  const problem = error ?? Object.values(fields)[0];

  return (
    <div className="flex max-w-5xl flex-col gap-5">
      <BackLink href="/admin/pages">← {t("back")}</BackLink>
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="flex flex-wrap items-center gap-2 text-xl font-extrabold">
            {page.content.title[locale] ?? page.content.title.en ?? page.slug}
            <Badge tone={page.is_live ? "success" : "neutral"}>
              {t(page.is_live ? "live" : "hidden")}
            </Badge>
            {page.has_draft && <Badge tone="warning">{t("draft")}</Badge>}
          </h2>
          <p className="text-[13px] text-muted">
            {address} ·{" "}
            {t("saved", {
              time: format.dateTime(new Date(page.updated_at), {
                dateStyle: "medium",
                timeStyle: "short",
              }),
            })}
            {page.editor && ` · ${page.editor}`}
          </p>
        </div>
        <div className="flex flex-wrap gap-2.5">
          {page.is_live && page.has_draft && (
            <ActionDialog
              variant="ghost"
              label={t("discard")}
              send={async () => {
                await apiSend("DELETE", `${base}/draft`);
                window.location.reload();
              }}
            >
              <p className="text-sm text-muted">{t("discardText")}</p>
            </ActionDialog>
          )}
          <ButtonLink href={`${base}/preview`} variant="outline" target="_blank">
            {t("preview")}
          </ButtonLink>
        </div>
      </div>
      <form
        ref={form}
        method="post"
        noValidate
        onSubmit={(event) => {
          event.preventDefault();
          send(false);
        }}
        className="flex flex-col gap-5"
      >
      {page.kind === "policy" && <Notice tone="info">{t("lawyer")}</Notice>}

      <Card className="flex flex-col gap-4">
        <BothFields
          label={t("pageTitle")}
          name="title"
          value={page.content.title}
          max={120}
          errors={fields}
          errorName="content.title"
        />
        {page.slug !== "home" && (
          <BothFields
            label={t("introText")}
            name="intro"
            value={page.content.intro}
            max={600}
            rows={3}
            rich
            errors={fields}
            errorName="content.intro"
          />
        )}
        {page.kind !== "built_in" && (
          <Switch label={t("inFooter")} name="in_footer" defaultChecked={page.in_footer} />
        )}
      </Card>

      {(sections.length > 0 || page.kind !== "built_in") && (
        <h2 className="text-[17px] font-extrabold">{t("sections")}</h2>
      )}
      {sections.map((section, index) => {
        const own = section.block === null;
        const name = own
          ? section.title[locale] || t("section", { n: index + 1 })
          : t(`blocks.${section.block as "numbers"}`);
        const hasTitle = own || !PLAIN.includes(section.block!);
        return (
          <Card
            key={section.key}
            aria-label={name}
            className="flex flex-col gap-4"
          >
            <div className="flex flex-wrap items-center gap-3">
              <MoveButtons
                name={name}
                index={index}
                last={sections.length - 1}
                onMove={(step) => setSections(moved(sections, index, step))}
              />
              <h3 className="flex-1 font-extrabold">{name}</h3>
              <Switch
                label={t("show", { name })}
                hideLabel
                checked={section.visible}
                onChange={(event) => change(index, { visible: event.target.checked })}
              />
              {own && (
                <Button
                  size="sm"
                  variant="danger"
                  aria-label={t("removeName", { name })}
                  onClick={() => setSections(sections.filter((_, at) => at !== index))}
                >
                  {t("remove")}
                </Button>
              )}
            </div>
            {hasTitle && (
              <BothFields
                label={t("heading")}
                name={`title-${section.key}`}
                value={section.title}
                max={160}
                errors={fields}
                errorName={`content.sections.${index}.title`}
              />
            )}
            {hasTitle && !TITLE_ONLY.includes(section.block ?? "") && (
              <BothFields
                label={t("text")}
                name={`text-${section.key}`}
                value={section.text}
                max={8000}
                rows={own ? 6 : 3}
                rich={own || section.block === "story"}
                errors={fields}
                errorName={`content.sections.${index}.text`}
              />
            )}
          </Card>
        );
      })}
      {page.kind !== "built_in" && (
        <Button
          variant="outline"
          className="self-start"
          onClick={() =>
            setSections([
              ...sections,
              {
                key: next.current++,
                block: null,
                visible: true,
                title: { ...NO_TEXT },
                text: { ...NO_TEXT },
              },
            ])
          }
        >
          {t("addSection")}
        </Button>
      )}

      <Card className="flex flex-col gap-4">
        <h2 className="text-[17px] font-extrabold">{t("seo")}</h2>
        <BothFields
          label={t("metaTitle")}
          name="meta_title"
          value={page.content.meta_title}
          max={80}
          errors={fields}
          errorName="content.meta_title"
        />
        <BothFields
          label={t("metaDescription")}
          name="meta_description"
          value={page.content.meta_description}
          max={200}
          rows={2}
          errors={fields}
          errorName="content.meta_description"
        />
        <PictureField
          label={t("shareImage")}
          hint={t("shareHint")}
          name="share_image"
          use="share"
          value={page.content.share_image}
          url={page.share_image_url}
        />
      </Card>

      <div className="sticky bottom-0 z-10 flex flex-col gap-3 border-t border-line bg-canvas py-3.5">
        {problem && <Notice tone="error">{problem}</Notice>}
        <div className="flex flex-wrap items-center gap-2.5">
          <Button type="submit" variant="outline" loading={pending} disabled={!ready}>
            {t("saveDraft")}
          </Button>
          <Button loading={pending} disabled={!ready} onClick={() => send(true)}>
            {t("publish")}
          </Button>
          <span role="status" className="text-sm font-bold text-success-ink">
            {saved && t("done")}
          </span>
        </div>
      </div>
    </form>
          {page.kind === "custom" && (
            <div className="border-t border-line pt-4">
              <ActionDialog
                variant="danger"
                danger
                label={t("delete")}
                send={async () => {
                  await apiSend("DELETE", base);
                  await refreshContent();
                  router.push("/admin/pages");
                }}
              >
                <p className="text-sm text-muted">{t("deleteText")}</p>
              </ActionDialog>
            </div>
          )}
    </div>
  );
}
