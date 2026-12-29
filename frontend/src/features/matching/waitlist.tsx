"use client";

import { useRef, useState } from "react";
import { useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { SelectField, TextField } from "@/components/ui/field";
import { Notice } from "@/features/auth/parts";
import { useSubmit } from "@/features/use-submit";
import { apiPost } from "@/lib/api-client";

/** Not a <form>, because it also sits inside the search form. */
export function Waitlist({ areas }: { areas: { id: number; name: string }[] }) {
  const t = useTranslations("waitlist");
  const box = useRef<HTMLDivElement>(null);
  const { submit, ready, pending, error, fields } = useSubmit();
  const [joined, setJoined] = useState(false);
  const [only] = areas;

  function join() {
    const phone = box.current?.querySelector("input")?.value;
    const area = box.current?.querySelector("select")?.value ?? only.id;
    submit(
      async () => {
        await apiPost("/waitlist", { area_id: Number(area), phone });
        setJoined(true);
      },
      { stayBusy: false },
    );
  }

  if (joined) return <Notice tone="success">{t("joined")}</Notice>;
  return (
    <div ref={box} className="flex flex-col gap-3 rounded-[18px] border border-line bg-surface p-5">
      <div>
        <h2 className="font-extrabold">{t(areas.length > 1 ? "choose" : "title")}</h2>
        <p className="text-sm text-muted">
          {areas.length > 1 ? t("chooseText") : t("text", { area: only.name })}
        </p>
      </div>
      {error && <Notice tone="error">{error}</Notice>}
      {areas.length > 1 && (
        <SelectField label={t("area")}>
          {areas.map(({ id, name }) => (
            <option key={id} value={id}>
              {name}
            </option>
          ))}
        </SelectField>
      )}
      <div className="flex flex-wrap items-start gap-3">
        <div className="min-w-0 flex-[1_1_220px]">
          <TextField
            label={t("phone")}
            type="tel"
            autoComplete="tel"
            placeholder="01XXXXXXXXX"
            error={fields.phone}
            onKeyDown={(event) => {
              if (event.key !== "Enter") return;
              event.preventDefault();
              join();
            }}
          />
        </div>
        <Button className="mt-[27px] min-h-12" loading={pending} disabled={!ready} onClick={join}>
          {t("join")}
        </Button>
      </div>
    </div>
  );
}
