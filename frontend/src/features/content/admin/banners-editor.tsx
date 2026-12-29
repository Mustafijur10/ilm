"use client";

import { useRef, useState } from "react";
import { useLocale, useTranslations } from "next-intl";
import { Button, ButtonLink } from "@/components/ui/button";
import { Badge, Card, EmptyState, type Tone } from "@/components/ui/display";
import { Chip, SelectField, Switch, TextField } from "@/components/ui/field";
import { ActionDialog } from "@/features/action-dialog";
import { Notice } from "@/features/auth/parts";
import { SaveBar } from "@/features/save-bar";
import { useSave } from "@/features/use-save";
import { refreshContent } from "@/lib/actions";
import { apiPost, apiSend } from "@/lib/api-client";
import { cn } from "@/lib/cn";
import type { Banner, Carousel } from "@/lib/content";
import { BannerView } from "../banner";
import {
  BothFields,
  bothOf,
  MoveButtons,
  moved,
  NO_TEXT,
  PictureField,
  type Both,
} from "./fields";

const PLACES = ["home", "tutors", "academy", "bar"] as const;
const TEXTS = {
  badge: 80,
  title: 80,
  highlight: 80,
  text: 300,
  primary_label: 40,
  secondary_label: 40,
} as const;
type TextName = keyof typeof TEXTS;
const OVERLAYS = ["#0f4d47", "#163a5c", "#6e4a0e", "#4a1d3f", "#1f2937"];
const TONES: Record<EditedBanner["state"], Tone> = {
  live: "success",
  scheduled: "info",
  over: "neutral",
  draft: "warning",
};

export type EditedBanner = Pick<
  Banner,
  "id" | "audience" | "primary_link" | "secondary_link" | "primary_style" | "form" | "overlay" | "image_url" | "image_mobile_url"
> & {
  placement: (typeof PLACES)[number];
  is_live: boolean;
  content: Record<TextName, Both>;
  image: string | null;
  image_mobile: string | null;
  starts_on: string | null;
  ends_on: string | null;
  state: "live" | "scheduled" | "over" | "draft";
};

export function BannersEditor({
  banners,
  carousel,
}: {
  banners: EditedBanner[];
  carousel: Carousel;
}) {
  const t = useTranslations("adminBanners");
  const locale = useLocale() as "bn" | "en";
  const order = useSave();
  const [place, setPlace] = useState<(typeof PLACES)[number]>("home");
  const [chosen, setChosen] = useState<number | "new">();
  const list = banners.filter(({ placement }) => placement === place);
  const current =
    chosen === "new" ? undefined : (list.find(({ id }) => id === chosen) ?? list.at(0));
  const name = (banner: EditedBanner) =>
    banner.content.title[locale] ?? banner.content.title.en ?? "";

  function move(index: number, step: -1 | 1) {
    const ids = moved(list, index, step).map(({ id }) => id);
    order.save(async () => {
      await apiSend("PUT", "/admin/banners/order", { ids });
      await refreshContent();
    });
  }

  return (
    <>
      <div className="flex flex-wrap items-center justify-between gap-3">
        <fieldset className="flex flex-wrap gap-2">
          <legend className="sr-only">{t("place")}</legend>
          {PLACES.map((item) => (
            <Chip
              key={item}
              type="radio"
              name="shown-place"
              label={t(`places.${item}`)}
              checked={item === place}
              onChange={() => {
                setPlace(item);
                setChosen(undefined);
              }}
            />
          ))}
        </fieldset>
        <div className="flex flex-wrap gap-2.5">
          <ButtonLink href="/" variant="outline" target="_blank">
            {t("openHome")}
          </ButtonLink>
          <Button onClick={() => setChosen("new")}>{t("new")}</Button>
        </div>
      </div>
      {order.error && <Notice tone="error">{order.error}</Notice>}
      <div className="grid items-start gap-5 grid-cols-1 xl:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
        <div className="flex flex-col gap-4">
          {list.length === 0 && <EmptyState title={t("empty")} text={t(`placeHint.${place}`)} />}
          <ul className="flex flex-col gap-2.5">
            {list.map((banner, index) => (
              <li
                key={banner.id}
                className={cn(
                  "flex items-center gap-3 rounded-2xl border-2 bg-surface p-3",
                  banner === current ? "border-primary" : "border-line",
                )}
              >
                <MoveButtons
                  name={name(banner)}
                  index={index}
                  last={list.length - 1}
                  disabled={order.pending}
                  onMove={(step) => move(index, step)}
                />
                <button
                  type="button"
                  aria-pressed={banner === current}
                  onClick={() => setChosen(banner.id)}
                  className="min-w-0 flex-1 py-1 text-left"
                >
                  <b className="block truncate">{name(banner)}</b>
                  <span className="text-xs text-muted">{t(`audiences.${banner.audience}`)}</span>
                </button>
                <Badge tone={TONES[banner.state]}>{t(`states.${banner.state}`)}</Badge>
              </li>
            ))}
          </ul>
          {place === "home" && <CarouselForm carousel={carousel} />}
        </div>
        {(current || chosen === "new") && (
          <BannerForm
            key={current?.id ?? "new"}
            banner={current}
            place={place}
            onDone={(id, at) => {
              setPlace(at);
              setChosen(id);
            }}
          />
        )}
      </div>
    </>
  );
}

function BannerForm({
  banner,
  place,
  onDone,
}: {
  banner?: EditedBanner;
  place: (typeof PLACES)[number];
  onDone: (id: number | undefined, place: (typeof PLACES)[number]) => void;
}) {
  const t = useTranslations("adminBanners");
  const pages = useTranslations("adminPages");
  const locale = useLocale() as "bn" | "en";
  const form = useRef<HTMLFormElement>(null);
  const { save, saved, ready, pending, error, fields } = useSave();
  const [pictures, setPictures] = useState({
    image_url: banner?.image_url ?? null,
    image_mobile_url: banner?.image_mobile_url ?? null,
  });
  const text = (name: TextName) => banner?.content[name] ?? NO_TEXT;
  const [look, setLook] = useState({
    badge: text("badge")[locale],
    title: text("title")[locale],
    highlight: text("highlight")[locale],
    text: text("text")[locale],
    primary_label: text("primary_label")[locale],
    secondary_label: text("secondary_label")[locale],
    primary_style: banner?.primary_style ?? ("primary" as Banner["primary_style"]),
    overlay: banner?.overlay ?? OVERLAYS[0],
  });

  /** Shows what is typed in the preview. */
  function follow() {
    const data = new FormData(form.current!);
    const typed = (name: TextName) => bothOf(data, name)[locale];
    setLook({
      badge: typed("badge"),
      title: typed("title"),
      highlight: typed("highlight"),
      text: typed("text"),
      primary_label: typed("primary_label"),
      secondary_label: typed("secondary_label"),
      primary_style: data.get("primary_style") as Banner["primary_style"],
      overlay: String(data.get("overlay")),
    });
  }

  function send(live: boolean) {
    const data = new FormData(form.current!);
    const value = (name: string) => String(data.get(name) ?? "").trim() || null;
    const placement = data.get("placement") as (typeof PLACES)[number];
    const body = {
      content: Object.fromEntries(
        (Object.keys(TEXTS) as TextName[]).map((name) => [name, bothOf(data, name)]),
      ),
      placement,
      audience: value("audience"),
      is_live: live,
      primary_link: value("primary_link"),
      secondary_link: value("secondary_link"),
      primary_style: value("primary_style"),
      form: value("form"),
      overlay: value("overlay"),
      image: value("image"),
      image_mobile: value("image_mobile"),
      starts_on: value("starts_on"),
      ends_on: value("ends_on"),
    };
    let id = banner?.id;
    save(async () => {
      if (banner) await apiSend("PUT", `/admin/banners/${banner.id}`, body);
      else id = (await apiPost<{ data: { id: number } }>("/admin/banners", body)).data.id;
      await refreshContent();
    }).then((done) => done && onDone(id, placement));
  }

  const problem = error ?? Object.values(fields)[0];
  return (
    <Card className="p-5 sm:p-6">
      <form
        ref={form}
        method="post"
        noValidate
        onInput={follow}
        onSubmit={(event) => {
          event.preventDefault();
          send(banner?.is_live ?? false);
        }}
        className="flex flex-col gap-5"
      >
        <h2 className="text-[17px] font-extrabold">{t(banner ? "edit" : "newTitle")}</h2>
        <div role="group" aria-label={t("preview")} inert>
          <BannerView
            banner={{
              ...look,
              ...pictures,
              title: look.title ?? t("fields.title"),
              primary_link: "/",
              secondary_link: "/",
            }}
          />
        </div>
        {(["badge", "title", "highlight"] as const).map((name) => (
          <BothFields
            key={name}
            label={t(`fields.${name}`)}
            name={name}
            value={text(name)}
            max={TEXTS[name]}
            errors={fields}
            errorName={`content.${name}`}
          />
        ))}
        <BothFields
          label={t("fields.text")}
          name="text"
          value={text("text")}
          max={TEXTS.text}
          rows={3}
          errors={fields}
          errorName="content.text"
        />
        {(["primary", "secondary"] as const).map((button) => (
          <fieldset key={button} className="flex flex-col gap-3 rounded-2xl bg-surface-2 p-4">
            <legend className="sr-only">{t(`buttons.${button}`)}</legend>
            <h3 aria-hidden="true" className="text-sm font-extrabold">
              {t(`buttons.${button}`)}
            </h3>
            <BothFields
              label={t("fields.label")}
              name={`${button}_label`}
              value={text(`${button}_label`)}
              max={40}
              errors={fields}
              errorName={`content.${button}_label`}
            />
            <div className="grid items-start gap-3 md:grid-cols-2">
              <TextField
                label={t("fields.link")}
                name={`${button}_link`}
                maxLength={200}
                placeholder="/tutors"
                hint={t("linkHint")}
                defaultValue={banner?.[`${button}_link`] ?? ""}
                error={fields[`${button}_link`]}
              />
              {button === "primary" && (
                <SelectField
                  label={t("fields.style")}
                  name="primary_style"
                  defaultValue={banner?.primary_style ?? "primary"}
                >
                  {(["primary", "accent", "dark"] as const).map((style) => (
                    <option key={style} value={style}>
                      {t(`styles.${style}`)}
                    </option>
                  ))}
                </SelectField>
              )}
            </div>
          </fieldset>
        ))}
        <div className="grid items-start gap-4 md:grid-cols-2">
          <PictureField
            label={t("image")}
            hint={t("imageHint")}
            name="image"
            use="banner"
            value={banner?.image ?? null}
            url={banner?.image_url ?? null}
            onChange={(url) => setPictures((now) => ({ ...now, image_url: url }))}
          />
          <PictureField
            label={t("imageMobile")}
            hint={t("imageMobileHint")}
            name="image_mobile"
            use="banner_mobile"
            value={banner?.image_mobile ?? null}
            url={banner?.image_mobile_url ?? null}
            onChange={(url) => setPictures((now) => ({ ...now, image_mobile_url: url }))}
          />
        </div>
        <fieldset>
          <legend className="mb-2 text-sm font-bold">{t("overlay")}</legend>
          <div className="flex flex-wrap gap-2.5">
            {[...new Set([...OVERLAYS, banner?.overlay ?? OVERLAYS[0]])].map((color, index) => (
              <label
                key={color}
                className="size-11 cursor-pointer rounded-xl border-4 border-surface-2 has-checked:border-accent has-focus-visible:outline-3 has-focus-visible:outline-accent"
                style={{ background: color }}
              >
                <input
                  type="radio"
                  name="overlay"
                  value={color}
                  defaultChecked={color === (banner?.overlay ?? OVERLAYS[0])}
                  aria-label={t("color", { n: index + 1 })}
                  className="sr-only"
                />
              </label>
            ))}
          </div>
        </fieldset>
        <div className="grid items-start gap-4 md:grid-cols-2">
          <SelectField
            label={t("place")}
            name="placement"
            defaultValue={banner?.placement ?? place}
          >
            {PLACES.map((item) => (
              <option key={item} value={item}>
                {t(`places.${item}`)}
              </option>
            ))}
          </SelectField>
          <SelectField label={t("card")} name="form" defaultValue={banner?.form ?? ""}>
            <option value="">{t("cards.none")}</option>
            {(["search", "tutor", "trial"] as const).map((item) => (
              <option key={item} value={item}>
                {t(`cards.${item}`)}
              </option>
            ))}
          </SelectField>
          <SelectField
            label={t("audience")}
            name="audience"
            defaultValue={banner?.audience ?? "everyone"}
          >
            {(["everyone", "guardian", "tutor", "family"] as const).map((item) => (
              <option key={item} value={item}>
                {t(`audiences.${item}`)}
              </option>
            ))}
          </SelectField>
          <p className="self-center text-[13px] text-muted">{t("audienceHint")}</p>
          <TextField
            label={t("starts")}
            name="starts_on"
            type="date"
            defaultValue={banner?.starts_on ?? ""}
            error={fields.starts_on}
          />
          <TextField
            label={t("ends")}
            name="ends_on"
            type="date"
            defaultValue={banner?.ends_on ?? ""}
            error={fields.ends_on}
          />
        </div>
        {problem && <Notice tone="error">{problem}</Notice>}
        <div className="flex flex-wrap items-center gap-2.5">
          <Button loading={pending} disabled={!ready} onClick={() => send(true)}>
            {pages("publish")}
          </Button>
          <Button variant="outline" loading={pending} disabled={!ready} onClick={() => send(false)}>
            {t(banner?.is_live ? "takeDown" : "saveDraft")}
          </Button>
          <span role="status" className="text-sm font-bold text-success-ink">
            {saved && pages("done")}
          </span>
        </div>
      </form>
          {banner && (
            <div className="mt-4 border-t border-line pt-4">
              <ActionDialog
                variant="danger"
                danger
                label={t("delete")}
                send={async () => {
                  await apiSend("DELETE", `/admin/banners/${banner.id}`);
                  await refreshContent();
                }}
              >
                <p className="text-sm text-muted">{t("deleteText")}</p>
              </ActionDialog>
            </div>
          )}
    </Card>
  );
}

function CarouselForm({ carousel }: { carousel: Carousel }) {
  const t = useTranslations("adminBanners");
  const state = useSave();
  return (
    <Card>
      <form
        method="post"
        className="flex flex-col gap-2"
        onSubmit={(event) => {
          event.preventDefault();
          const data = new FormData(event.currentTarget);
          state.save(async () => {
            await apiSend("PUT", "/admin/settings/carousel", {
              autoplay: data.has("autoplay"),
              arrows: data.has("arrows"),
              dots: data.has("dots"),
              pause_on_hover: data.has("pause_on_hover"),
              seconds: Number(data.get("seconds")),
            });
            await refreshContent();
          });
        }}
      >
        <h2 className="font-extrabold">{t("carousel")}</h2>
        {(["autoplay", "arrows", "dots", "pause_on_hover"] as const).map((name) => (
          <Switch
            key={name}
            label={t(`carouselFields.${name}`)}
            name={name}
            defaultChecked={carousel[name]}
          />
        ))}
        <TextField
          label={t("carouselFields.seconds")}
          name="seconds"
          type="number"
          min={3}
          max={30}
          defaultValue={carousel.seconds}
          error={state.fields.seconds}
        />
        <div className="mt-2">
          <SaveBar state={state} label={t("saveCarousel")} />
        </div>
      </form>
    </Card>
  );
}
