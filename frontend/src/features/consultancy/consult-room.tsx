"use client";

import { useCallback, useEffect, useRef, useState, type FormEvent } from "react";
import { useFormatter, useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { Dialog } from "@/components/ui/dialog";
import { RoomButton } from "@/features/room/controls";
import { Picture, Sound } from "@/features/room/media";
import type { Ticket } from "@/features/room/types";
import { useVideo } from "@/features/room/use-video";
import { useSubmit } from "@/features/use-submit";
import { Link, useRouter } from "@/i18n/navigation";
import { apiPost } from "@/lib/api-client";
import { cn } from "@/lib/cn";
import { initials } from "@/lib/format";
import type { ChatMessage, ConsultRoomInfo, ConsultRoomState } from "./types";

/** Without video, asking often is the only way to stay up to date. */
const [OFTEN, SELDOM] = [4000, 20_000];

function Face({ name }: { name: string }) {
  return (
    <div className="flex flex-col items-center gap-3 text-center">
      <span
        aria-hidden="true"
        className="flex size-[104px] items-center justify-center rounded-full bg-[#fde7c2] text-4xl font-extrabold text-[#0b2826]"
      >
        {initials(name)}
      </span>
      <b>{name}</b>
    </div>
  );
}

/** A private room for two: the expert and the client. */
export function ConsultRoom({ info }: { info: ConsultRoomInfo }) {
  const t = useTranslations("consult.room");
  const room = useTranslations("room");
  const format = useFormatter();
  const router = useRouter();
  const { submit, ready, pending, error } = useSubmit();
  const [state, setState] = useState<ConsultRoomState>(info);
  const [inside, setInside] = useState(false);
  const [ending, setEnding] = useState(false);
  const newest = useRef(info.messages.at(-1)?.id ?? 0);
  const log = useRef<HTMLDivElement>(null);
  const [me, other] = info.is_expert ? (["expert", "client"] as const) : (["client", "expert"] as const);
  const back = info.is_expert ? `/consultant/bookings/${info.id}` : "/consultations";
  const written = info.mode === "chat";
  const path = `/consult-bookings/${info.id}`;

  const add = useCallback((messages: ChatMessage[]) => {
    setState((old) => {
      const fresh = messages.filter(({ id }) => !old.messages.some((message) => message.id === id));
      return fresh.length ? { ...old, messages: [...old.messages, ...fresh].sort((a, b) => a.id - b.id) } : old;
    });
  }, []);

  const look = useCallback(async () => {
    try {
      const { data } = await apiPost<{ data: ConsultRoomState }>(`${path}/look`, { after: newest.current });
      newest.current = Math.max(newest.current, ...data.messages.map(({ id }) => id));
      add(data.messages);
      setState((old) => ({ ...data, messages: old.messages }));
    } catch {
      // The next look will tell.
    }
  }, [path, add]);

  // The server names the sender, so nobody can write as the other.
  const onData = useCallback(
    (from: string, data: unknown) => {
      const news = data as { kind: "message"; message: ChatMessage } | { kind: "look" };
      if (news.kind === "message") add([{ ...news.message, from_expert: from === "expert" }]);
      else void look();
    },
    [add, look],
  );
  const video = useVideo(onData);

  const enter = () =>
    submit(
      async () => {
        const { data } = await apiPost<{ data: { ticket: Ticket | null } }>(`${path}/enter`);
        setInside(true);
        if (data.ticket) void video.connect(data.ticket);
        await look();
      },
      { stayBusy: false },
    );

  const over = state.state === "over";
  const every = inside && video.state === "on" ? SELDOM : OFTEN;
  useEffect(() => {
    if (over) return;
    const timer = setInterval(look, every);
    return () => clearInterval(timer);
  }, [look, every, over]);

  useEffect(() => {
    log.current?.scrollTo({ top: log.current.scrollHeight });
  }, [state.messages.length, inside]);

  const moment = format.dateTime(new Date(info.starts_at), { dateStyle: "medium", timeStyle: "short" });

  if (over || !inside) {
    return (
      <main className="flex min-h-screen flex-col items-center justify-center gap-5 bg-[#071614] p-6 text-center text-[#e7f0ee]">
        <p className="text-sm font-bold text-[#94a9a5]">
          {info.category} · {moment}
        </p>
        <h1 className="max-w-xl text-3xl font-extrabold">
          {over ? t("over") : state.state === "early" ? t("early", { time: moment }) : t("with", { name: info.other_name })}
        </h1>
        {over && <p className="max-w-md text-[#94a9a5]">{t(info.is_expert ? "overExpert" : "overClient")}</p>}
        {state.state === "open" && (
          <>
            <p className="max-w-md text-[#94a9a5]">{t(state.other_here ? "waitingForYou" : "note")}</p>
            {!written && !info.video && (
              <p className="max-w-md rounded-xl bg-[#3a2c0b] px-4 py-3 text-sm text-[#fcd34d]">{t("noVideo")}</p>
            )}
            <Button size="lg" variant="accent" loading={pending} disabled={!ready} onClick={enter}>
              {t("enter")}
            </Button>
          </>
        )}
        {error && (
          <p role="alert" className="font-bold text-[#fda29b]">
            {error}
          </p>
        )}
        <Link href={back} className="font-bold text-brand-mint hover:underline">
          {t("back")}
        </Link>
      </main>
    );
  }

  function say(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    const body = String(new FormData(form).get("body")).trim();
    if (!body) return;
    void submit(
      async () => {
        const { data } = await apiPost<{ data: ChatMessage }>(`${path}/messages`, { body });
        add([data]);
        video.tell({ kind: "message", message: data });
        form.reset();
      },
      { stayBusy: false },
    );
  }

  const theirs = video.picture(other, "screen_share") ?? video.picture(other, "camera");
  const mine = video.picture(me, "camera");

  return (
    <main className="flex min-h-screen flex-col bg-[#071614] text-[#e7f0ee]">
      {video.sounds.map((track) => (
        <Sound key={track.trackSid} track={track} />
      ))}
      <header className="flex flex-wrap items-center gap-3.5 border-b border-[#16302d] px-5 py-3.5">
        <div className="min-w-0 flex-1">
          <h1 className="truncate font-extrabold">{info.other_name}</h1>
          <p role="status" className="text-xs text-[#94a9a5]">
            {t(state.other_here ? "here" : "notHere")}
          </p>
        </div>
        <p className="text-xs font-bold text-[#94a9a5]">🔒 {t("private")}</p>
      </header>
      {(video.state === "reconnecting" || video.state === "lost" || video.problem) && (
        <div role="alert" className="flex flex-wrap items-center justify-center gap-3 bg-[#3a2c0b] px-5 py-2.5 text-sm font-bold text-[#fcd34d]">
          {video.problem ? room(`problem.${video.problem}`) : room(video.state === "lost" ? "lost" : "reconnecting")}
          {video.state === "lost" && (
            <Button size="sm" variant="accent" loading={pending} onClick={enter}>
              {room("again")}
            </Button>
          )}
        </div>
      )}
      <div className={cn("flex flex-1 flex-col gap-4 p-4", written ? "mx-auto w-full max-w-3xl" : "lg:flex-row")}>
        <div className={cn("flex min-w-0 flex-col gap-3", !written && "flex-1")}>
          {!written && (
            <div className="relative flex min-h-60 flex-1 items-center justify-center overflow-hidden rounded-[20px] bg-[#0d201e] sm:min-h-[420px]">
              {theirs ? <Picture track={theirs} label={info.other_name} contain /> : <Face name={info.other_name} />}
              {mine && (
                <div className="absolute right-3.5 bottom-3.5 h-[74px] w-[120px] overflow-hidden rounded-[14px] border-2 border-brand-amber sm:h-[110px] sm:w-[180px]">
                  <Picture track={mine} label={info.my_name} />
                </div>
              )}
            </div>
          )}
          <div className="flex flex-wrap justify-center gap-2.5 py-1.5" role="group" aria-label={room("controls")}>
            {!written && (
              <RoomButton icon="mic" label={room("mic")} on={video.on.mic} disabled={video.state !== "on"} onClick={video.toggleMic} />
            )}
            {info.mode === "video" && (
              <>
                <RoomButton
                  icon="camera"
                  label={room("camera")}
                  on={video.on.camera}
                  disabled={video.state !== "on"}
                  onClick={video.toggleCamera}
                />
                <RoomButton icon="data" label={room("saveData")} on={video.saving} onClick={() => video.save(!video.saving)} />
              </>
            )}
            {info.is_expert && (
              <Button variant="danger" className="h-[52px] rounded-2xl" onClick={() => setEnding(true)}>
                {t("end")}
              </Button>
            )}
            <Button variant="glass" className="h-[52px] rounded-2xl" onClick={() => router.push(back)}>
              {room("leave")}
            </Button>
          </div>
          {error && !ending && (
            <p role="alert" className="text-center text-sm font-bold text-[#fda29b]">
              {error}
            </p>
          )}
        </div>
        <section
          aria-label={room("chat")}
          className={cn(
            "flex min-w-0 flex-col gap-3 rounded-[20px] border border-[#16302d] bg-[#0d201e] p-4",
            written ? "flex-1" : "h-[360px] lg:h-auto lg:w-[340px]",
          )}
        >
          <div
            ref={log}
            role="log"
            className="flex min-h-0 flex-1 flex-col gap-2.5 overflow-y-auto lg:max-h-[calc(100vh-230px)]"
          >
            {state.messages.length === 0 && <p className="text-sm text-[#94a9a5]">{room("noMessages")}</p>}
            {state.messages.map((message) => {
              const own = message.from_expert === info.is_expert;
              return (
                <div
                  key={message.id}
                  className={cn("max-w-[88%] rounded-2xl px-3.5 py-2.5", own ? "self-end bg-[#164a45]" : "self-start bg-[#16302d]")}
                >
                  <p className="text-xs font-bold text-[#a9c4bf]">
                    {own ? t("you") : info.other_name}{" "}
                    {format.dateTime(new Date(message.created_at), { hour: "numeric", minute: "2-digit" })}
                  </p>
                  <p className="text-sm leading-normal break-words whitespace-pre-line">{message.body}</p>
                </div>
              );
            })}
          </div>
          <form method="post" onSubmit={say} className="flex gap-2">
            <input
              name="body"
              maxLength={2000}
              autoComplete="off"
              aria-label={room("message")}
              placeholder={t("messageHint")}
              className="min-h-11 min-w-0 flex-1 rounded-[10px] border border-[#33504b] bg-[#071614] px-3 text-[15px] placeholder:text-[#94a9a5]"
            />
            <button
              type="submit"
              disabled={pending}
              className="min-h-11 rounded-[10px] bg-brand-mint px-4 text-sm font-extrabold text-[#05201d]"
            >
              {room("send")}
            </button>
          </form>
        </section>
      </div>
      <Dialog open={ending} title={t("end")} onClose={() => setEnding(false)}>
        <div className="flex flex-col gap-4 text-ink">
          <p className="text-sm leading-relaxed">{t("endText")}</p>
          {error && (
            <p role="alert" className="text-sm font-bold text-danger">
              {error}
            </p>
          )}
          <Button
            variant="danger"
            loading={pending}
            onClick={() =>
              submit(async () => {
                await apiPost(`${path}/end`);
                video.tell({ kind: "look" });
                router.push(back);
                router.refresh();
              })
            }
          >
            {t("end")}
          </Button>
        </div>
      </Dialog>
    </main>
  );
}
