"use client";

import { useCallback, useEffect, useRef, useState, type FormEvent } from "react";
import { useFormatter, useLocale, useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { Dialog } from "@/components/ui/dialog";
import { useSubmit } from "@/features/use-submit";
import { Link, useRouter } from "@/i18n/navigation";
import { apiPost } from "@/lib/api-client";
import { cn } from "@/lib/cn";
import { formatNumber, initials } from "@/lib/format";
import { RoomButton } from "./controls";
import { Picture, Sound } from "./media";
import type { ClassRoomInfo, Entry, Message, RoomState } from "./types";
import { useVideo } from "./use-video";
import { Whiteboard } from "./whiteboard";

const AVATARS = ["#fde7c2", "#d9f0ea", "#e5e7fb", "#fce4ec", "#fef3c7"];
/** Without video, asking often is the only way to stay up to date. */
const [OFTEN, SOMETIMES, SELDOM] = [4000, 10_000, 25_000];

type News = { kind: "message"; message: Message } | { kind: "hand"; id: number; up: boolean } | { kind: "look" };

function Avatar({ name, id, size }: { name: string; id: number; size: string }) {
  return (
    <span
      aria-hidden="true"
      className={cn("flex flex-none items-center justify-center rounded-full font-extrabold text-[#0b2826]", size)}
      style={{ background: AVATARS[id % AVATARS.length] }}
    >
      {initials(name)}
    </span>
  );
}

/** Minutes and seconds since the lesson started. */
function Clock({ since }: { since: string }) {
  const [now, setNow] = useState<number>();
  useEffect(() => {
    const timer = setInterval(() => setNow(Date.now()), 1000);
    return () => clearInterval(timer);
  }, []);
  if (!now) return null;
  const seconds = Math.max(0, Math.floor((now - Date.parse(since)) / 1000));
  const text = [seconds / 3600, (seconds / 60) % 60, seconds % 60].map((part) => String(Math.floor(part)).padStart(2, "0"));
  return <span className="text-sm font-extrabold tabular-nums">{text.join(":")}</span>;
}

export function LiveRoom({ info, back }: { info: ClassRoomInfo; back: string }) {
  const t = useTranslations("room");
  const locale = useLocale();
  const format = useFormatter();
  const router = useRouter();
  const { submit, ready, pending, error } = useSubmit();
  const isTeacher = info.me === null;
  const api = useCallback(
    <T,>(path: string, body: object = {}) =>
      apiPost<T>(`/class-sessions/${info.id}/${path}`, { ...body, ...(info.me !== null && { enrolment: info.me }) }),
    [info.id, info.me],
  );
  const [room, setRoom] = useState<RoomState>(info);
  const [entry, setEntry] = useState<Entry | null>(null);
  const [asked, setAsked] = useState(false);
  const [tab, setTab] = useState<"chat" | "people">("chat");
  const [board, setBoard] = useState(false);
  const [ending, setEnding] = useState(false);
  const newest = useRef(info.messages.at(-1)?.id ?? 0);
  const chat = useRef<HTMLDivElement>(null);
  const number = (value: number) => formatNumber(value, locale);
  const inside = entry?.started === true;

  const add = useCallback((messages: Message[]) => {
    setRoom((old) => {
      const fresh = messages.filter(({ id }) => !old.messages.some((message) => message.id === id));
      return fresh.length
        ? { ...old, messages: [...old.messages, ...fresh].sort((a, b) => a.id - b.id).slice(-300) }
        : old;
    });
  }, []);

  const look = useCallback(async () => {
    try {
      const { data } = await api<{ data: RoomState }>("look", { after: newest.current });
      newest.current = Math.max(newest.current, ...data.messages.map(({ id }) => id));
      add(data.messages);
      setRoom((old) => ({ ...data, messages: old.messages }));
    } catch {
      // The next look will tell.
    }
  }, [api, add]);

  // The server names the sender, so nobody can write as somebody else.
  const people = room.people;
  const onData = useCallback(
    (from: string, data: unknown) => {
      const news = data as News;
      const person = from === "teacher" ? null : Number(from.replace("student-", ""));
      if (news.kind === "message") {
        const name = people.find(({ id }) => id === person)?.name ?? null;
        if (person === null || name) add([{ ...news.message, person, name }]);
      } else if (news.kind === "hand" && (person === null || person === news.id)) {
        setRoom((old) => ({
          ...old,
          people: old.people.map((item) => (item.id === news.id ? { ...item, hand: news.up } : item)),
        }));
      } else if (news.kind === "look" && person === null) {
        // Not everybody at the same moment.
        setTimeout(look, Math.random() * 2000);
      }
    },
    [people, add, look],
  );
  const video = useVideo(onData);
  const { connect, tell } = video;

  const enter = useCallback(
    () =>
      submit(
        async () => {
          const { data } = await api<{ data: Entry }>("enter");
          setEntry(data);
          if (data.ticket) void connect(data.ticket);
          await look();
        },
        { stayBusy: false },
      ),
    [submit, api, connect, look],
  );

  // Messages of somebody without a working video connection come only from the
  // server, so the teacher looks often while one of the students has none.
  const connected = isTeacher
    ? people.every(({ id, here }) => !here || video.find(`student-${id}`))
    : video.find("teacher") !== undefined;
  const every = !inside || video.state !== "on" || !connected ? OFTEN : isTeacher ? SOMETIMES : SELDOM;
  useEffect(() => {
    if (room.state === "over") return;
    const timer = setInterval(look, every);
    return () => clearInterval(timer);
  }, [look, every, room.state]);

  // Students who came early go in as soon as the teacher opens the lesson.
  const goIn = asked && !inside && !pending && room.state === "live";
  useEffect(() => {
    if (!goIn) return;
    const timer = setTimeout(enter, 0);
    return () => clearTimeout(timer);
  }, [goIn, enter]);

  useEffect(() => {
    chat.current?.scrollTo({ top: chat.current.scrollHeight });
  }, [room.messages.length, tab]);

  const over = room.state === "over";
  const me = people.find(({ id }) => id === info.me);
  const here = people.filter((person) => person.here);
  const stage = video.picture("teacher", "screen_share");
  const teacherCamera = video.picture("teacher", "camera");
  const hands = people.filter((person) => person.hand && person.here).length;

  if (over || !inside) {
    return (
      <main className="flex min-h-screen flex-col items-center justify-center gap-5 bg-[#071614] p-6 text-center text-[#e7f0ee]">
        <p className="text-sm font-bold text-[#94a9a5]">
          {info.title} · {info.teacher}
        </p>
        <h1 className="max-w-xl text-3xl font-extrabold">
          {over
            ? t("over")
            : room.state === "early"
              ? t("early", { time: format.dateTime(new Date(info.starts_at), { dateStyle: "medium", timeStyle: "short" }) })
              : asked && !isTeacher
                ? t("waiting")
                : (info.topic ?? info.title)}
        </h1>
        {!over && room.state !== "early" && (
          <>
            <p className="max-w-md text-[#94a9a5]">{t(isTeacher ? "teacherNote" : asked ? "waitingNote" : "studentNote")}</p>
            {!info.video && <p className="max-w-md rounded-xl bg-[#3a2c0b] px-4 py-3 text-sm text-[#fcd34d]">{t("noVideo")}</p>}
            {(!asked || isTeacher) && (
              <Button
                size="lg"
                variant="accent"
                loading={pending}
                disabled={!ready}
                onClick={() => {
                  setAsked(true);
                  void enter();
                }}
              >
                {t(isTeacher ? (room.state === "live" ? "goBackIn" : "start") : "join")}
              </Button>
            )}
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
        const { data } = await api<{ data: Message }>("messages", { body });
        add([data]);
        tell({ kind: "message", message: data });
        form.reset();
      },
      { stayBusy: false },
    );
  }

  function hand(id: number, up: boolean) {
    void submit(
      async () => {
        await api("hand", { up, student: id });
        setRoom((old) => ({ ...old, people: old.people.map((item) => (item.id === id ? { ...item, hand: up } : item)) }));
        tell({ kind: "hand", id, up });
      },
      { stayBusy: false },
    );
  }

  const tabs = [
    ["chat", t("chat")],
    ["people", `${t("attendance")} ${number(here.length)}/${number(people.length)}`],
  ] as const;

  return (
    <main className="flex min-h-screen flex-col bg-[#071614] text-[#e7f0ee]">
      {video.sounds.map((track) => (
        <Sound key={track.trackSid} track={track} />
      ))}
      <header className="flex flex-wrap items-center gap-3.5 border-b border-[#16302d] px-5 py-3.5">
        <div className="min-w-0 flex-1">
          <h1 className="truncate font-extrabold">{[info.title, info.topic].filter(Boolean).join(" — ")}</h1>
          <p className="text-xs text-[#94a9a5]">
            {info.teacher} · {t("present", { here: here.length, all: people.length })}
          </p>
        </div>
        {room.recording && (
          <span className="flex items-center gap-2 rounded-full bg-[#3b1614] px-3 py-1.5 text-[13px] font-extrabold text-[#fda29b]">
            <span className="size-2 rounded-full bg-[#f04438]" />
            {t("recording")}
          </span>
        )}
        {room.started_at && <Clock since={room.started_at} />}
      </header>
      {(video.state === "reconnecting" || video.state === "lost" || video.problem) && (
        <div role="alert" className="flex flex-wrap items-center justify-center gap-3 bg-[#3a2c0b] px-5 py-2.5 text-sm font-bold text-[#fcd34d]">
          {video.problem ? t(`problem.${video.problem}`) : t(video.state === "lost" ? "lost" : "reconnecting")}
          {video.state === "lost" && (
            <Button size="sm" variant="accent" loading={pending} onClick={() => void enter()}>
              {t("again")}
            </Button>
          )}
        </div>
      )}
      <div className="flex flex-1 flex-col gap-4 p-4 lg:flex-row">
        <div className="flex min-w-0 flex-1 flex-col gap-3">
          <div className="relative flex min-h-60 flex-1 items-center justify-center overflow-hidden rounded-[20px] bg-[#0d201e] sm:min-h-[420px]">
            {board ? (
              <Whiteboard share={video.share} unshare={video.unshare} />
            ) : stage ? (
              <Picture track={stage} label={t("sharedScreen")} contain />
            ) : teacherCamera ? (
              <Picture track={teacherCamera} label={info.teacher} contain />
            ) : (
              <div className="flex flex-col items-center gap-3 p-6 text-center">
                <Avatar name={info.teacher} id={0} size="size-[120px] text-[40px]" />
                <b>{info.teacher}</b>
                {!info.video && <p className="max-w-sm text-sm text-[#94a9a5]">{t("noVideo")}</p>}
              </div>
            )}
            {(board || stage) && teacherCamera && (
              <div className="absolute right-3.5 bottom-3.5 h-[74px] w-[120px] overflow-hidden rounded-[14px] border-2 border-brand-amber sm:h-[110px] sm:w-[180px]">
                <Picture track={teacherCamera} label={info.teacher} />
              </div>
            )}
          </div>
          <ul className="flex gap-2.5 overflow-x-auto pb-1" aria-label={t("here")}>
            {here.map((person) => {
              const camera = video.picture(`student-${person.id}`, "camera");
              const talking = video.find(`student-${person.id}`)?.isSpeaking;
              return (
                <li
                  key={person.id}
                  className={cn(
                    "relative flex h-[78px] w-[118px] flex-none items-center justify-center overflow-hidden rounded-xl border-2 bg-[#12302c]",
                    person.hand ? "border-brand-amber" : talking ? "border-brand-mint" : "border-transparent",
                  )}
                >
                  {camera ? (
                    <Picture track={camera} label={person.name} />
                  ) : (
                    <Avatar name={person.name} id={person.id} size="size-[38px] text-[13px]" />
                  )}
                  <span className="absolute bottom-1 left-1.5 max-w-[104px] truncate rounded bg-black/50 px-1 text-[11px] font-bold">
                    {person.name}
                  </span>
                  {person.hand && (
                    <span role="img" aria-label={t("handUp", { name: person.name })} className="absolute top-1 right-1.5 rounded-md bg-brand-amber px-1 text-[11px]">
                      ✋
                    </span>
                  )}
                </li>
              );
            })}
          </ul>
          <div className="flex flex-wrap justify-center gap-2.5 py-1.5" role="group" aria-label={t("controls")}>
            <RoomButton icon="mic" label={t("mic")} on={video.on.mic} disabled={video.state !== "on"} onClick={video.toggleMic} />
            <RoomButton icon="camera" label={t("camera")} on={video.on.camera} disabled={video.state !== "on"} onClick={video.toggleCamera} />
            {isTeacher ? (
              <>
                <RoomButton
                  icon="screen"
                  label={t("screen")}
                  on={video.on.screen && !board}
                  disabled={video.state !== "on" || board}
                  onClick={video.toggleScreen}
                />
                <RoomButton
                  icon="board"
                  label={t("whiteboard")}
                  on={board}
                  disabled={video.on.screen && !board}
                  onClick={() => setBoard(!board)}
                />
                {entry.can_record && (
                  <RoomButton
                    icon="record"
                    label={t("record")}
                    on={room.recording}
                    danger
                    disabled={pending}
                    onClick={() =>
                      submit(
                        async () => {
                          await api("record", { on: !room.recording });
                          tell({ kind: "look" });
                          await look();
                        },
                        { stayBusy: false },
                      )
                    }
                  />
                )}
              </>
            ) : (
              me && <RoomButton icon="hand" label={t("hand")} on={me.hand} onClick={() => hand(me.id, !me.hand)} />
            )}
            {info.video && <RoomButton icon="data" label={t("saveData")} on={video.saving} onClick={() => video.save(!video.saving)} />}
            {isTeacher ? (
              <Button variant="danger" className="h-[52px] rounded-2xl" onClick={() => setEnding(true)}>
                {t("end")}
              </Button>
            ) : (
              <Button variant="danger" className="h-[52px] rounded-2xl" onClick={() => router.push(back)}>
                {t("leave")}
              </Button>
            )}
          </div>
          {error && (
            <p role="alert" className="text-center text-sm font-bold text-[#fda29b]">
              {error}
            </p>
          )}
        </div>
        <aside className="flex min-w-0 flex-col overflow-hidden rounded-[20px] border border-[#16302d] bg-[#0d201e] lg:w-[340px]">
          <div role="tablist" aria-label={t("side")} className="flex border-b border-[#16302d]">
            {tabs.map(([id, label]) => (
              <button
                key={id}
                type="button"
                role="tab"
                aria-selected={tab === id}
                onClick={() => setTab(id)}
                className={cn(
                  "min-h-12 flex-1 border-b-2 px-2 text-sm font-extrabold",
                  tab === id ? "border-brand-mint" : "border-transparent text-[#94a9a5]",
                )}
              >
                {label}
                {id === "people" && isTeacher && hands > 0 && ` ✋${number(hands)}`}
              </button>
            ))}
          </div>
          {tab === "chat" ? (
            <div role="tabpanel" aria-label={t("chat")} className="flex h-[360px] flex-col gap-3 p-4 lg:h-auto lg:min-h-0 lg:flex-1">
              <div ref={chat} role="log" className="flex min-h-0 flex-1 flex-col gap-3 overflow-y-auto lg:max-h-[calc(100vh-230px)]">
                {room.messages.length === 0 && <p className="text-sm text-[#94a9a5]">{t("noMessages")}</p>}
                {room.messages.map((message) => (
                  <div key={message.id}>
                    <p className={cn("text-xs font-extrabold", message.person === null ? "text-brand-amber" : "text-[#7fd4c6]")}>
                      {message.name ?? info.teacher}{" "}
                      <span className="font-semibold text-[#94a9a5]">
                        {format.dateTime(new Date(message.created_at), { hour: "numeric", minute: "2-digit" })}
                      </span>
                    </p>
                    <p className="text-sm leading-normal break-words">{message.body}</p>
                  </div>
                ))}
              </div>
              <form method="post" onSubmit={say} className="flex gap-2">
                <input
                  name="body"
                  maxLength={500}
                  autoComplete="off"
                  aria-label={t("message")}
                  placeholder={t("messageHint")}
                  className="min-h-11 min-w-0 flex-1 rounded-[10px] border border-[#33504b] bg-[#071614] px-3 text-[15px] placeholder:text-[#94a9a5]"
                />
                <button type="submit" disabled={pending} className="min-h-11 rounded-[10px] bg-brand-mint px-4 text-sm font-extrabold text-[#05201d]">
                  {t("send")}
                </button>
              </form>
            </div>
          ) : (
            <div role="tabpanel" aria-label={t("attendance")} className="flex flex-col gap-0.5 p-3">
              <p className="px-1.5 pt-1 pb-2 text-xs font-extrabold text-[#94a9a5]">{t("automatic")}</p>
              <ul className="overflow-y-auto lg:max-h-[calc(100vh-200px)]">
                {people.map((person) => {
                  const status = person.here ? (person.late ? "late" : "in") : person.came ? "left" : "absent";
                  const sound = video.find(`student-${person.id}`)?.getTrackPublication("microphone" as never);
                  return (
                    <li key={person.id} className="flex flex-wrap items-center gap-2.5 px-1.5 py-2 text-sm">
                      <Avatar name={person.name} id={person.id} size="size-[30px] text-[11px]" />
                      <span className="min-w-0 flex-1 truncate">{person.name}</span>
                      {isTeacher && person.hand && (
                        <button
                          type="button"
                          aria-label={t("lower", { name: person.name })}
                          onClick={() => hand(person.id, false)}
                          className="min-h-9 rounded-lg bg-brand-amber px-2"
                        >
                          ✋
                        </button>
                      )}
                      {isTeacher && sound && !sound.isMuted && (
                        <button
                          type="button"
                          aria-label={t("muteOf", { name: person.name })}
                          onClick={() => submit(() => api("mute", { student: person.id, track: sound.trackSid }), { stayBusy: false })}
                          className="min-h-9 rounded-lg bg-[#16302d] px-2.5 text-xs font-extrabold"
                        >
                          {t("mute")}
                        </button>
                      )}
                      <span
                        className={cn(
                          "rounded-full px-2 py-0.5 text-[11px] font-extrabold",
                          { in: "bg-[#0f2e1d] text-[#75e0a7]", late: "bg-[#3a2c0b] text-[#fcd34d]", left: "bg-[#16302d]", absent: "bg-[#3b1614] text-[#fda29b]" }[status],
                        )}
                      >
                        {t(`status.${status}`)}
                      </span>
                    </li>
                  );
                })}
              </ul>
            </div>
          )}
        </aside>
      </div>
      <Dialog open={ending} title={t("end")} onClose={() => setEnding(false)}>
        <div className="flex flex-col gap-4 text-ink">
          <p className="text-sm leading-relaxed">{t("endText")}</p>
          <Button
            variant="danger"
            loading={pending}
            onClick={() =>
              submit(async () => {
                await api("end");
                tell({ kind: "look" });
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
