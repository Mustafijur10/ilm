"use client";

import { useEffect, useRef, useState, type PointerEvent } from "react";
import { useTranslations } from "next-intl";
import { cn } from "@/lib/cn";

const COLORS = ["#0b2826", "#d92d20", "#1d4ed8", "#0f766e"] as const;
const NAMES = ["black", "red", "blue", "green"] as const;
const [WIDTH, HEIGHT] = [1280, 720];

/** The teacher draws here. Everybody sees it as a shared screen, so it is recorded too. */
export function Whiteboard({
  share,
  unshare,
}: {
  share: (track: MediaStreamTrack) => Promise<unknown>;
  unshare: (track: MediaStreamTrack) => Promise<void>;
}) {
  const t = useTranslations("room.board");
  const canvas = useRef<HTMLCanvasElement>(null);
  const last = useRef<[number, number] | null>(null);
  const [color, setColor] = useState(0);
  const [eraser, setEraser] = useState(false);

  function clear() {
    const pen = canvas.current?.getContext("2d");
    if (!pen) return;
    pen.fillStyle = "#fff";
    pen.fillRect(0, 0, WIDTH, HEIGHT);
  }

  useEffect(() => {
    clear();
    const track = canvas.current?.captureStream(8).getVideoTracks()[0];
    if (!track) return;
    // A still picture sends nothing, and people who come later would see an empty stage.
    let even = false;
    const timer = setInterval(() => {
      const pen = canvas.current?.getContext("2d");
      if (!pen) return;
      even = !even;
      pen.fillStyle = even ? "#fff" : "#fefefe";
      pen.fillRect(WIDTH - 1, HEIGHT - 1, 1, 1);
    }, 1000);
    void share(track);
    return () => {
      clearInterval(timer);
      void unshare(track).then(() => track.stop());
    };
  }, [share, unshare]);

  const place = (event: PointerEvent<HTMLCanvasElement>): [number, number] => {
    const box = event.currentTarget.getBoundingClientRect();
    return [((event.clientX - box.left) / box.width) * WIDTH, ((event.clientY - box.top) / box.height) * HEIGHT];
  };

  function draw(event: PointerEvent<HTMLCanvasElement>) {
    const pen = event.currentTarget.getContext("2d");
    if (!last.current || !pen) return;
    const [x, y] = place(event);
    pen.strokeStyle = eraser ? "#fff" : COLORS[color];
    pen.lineWidth = eraser ? 48 : 4;
    pen.lineCap = "round";
    pen.beginPath();
    pen.moveTo(...last.current);
    pen.lineTo(x, y);
    pen.stroke();
    last.current = [x, y];
  }

  const button = "min-h-10 rounded-xl px-3.5 text-[13px] font-extrabold";
  return (
    <div className="flex size-full flex-col gap-2.5 p-3">
      <div className="flex flex-wrap items-center gap-2" role="group" aria-label={t("tools")}>
        {COLORS.map((item, index) => (
          <button
            key={item}
            type="button"
            aria-label={t(NAMES[index])}
            aria-pressed={!eraser && color === index}
            onClick={() => {
              setColor(index);
              setEraser(false);
            }}
            className={cn(
              "size-10 rounded-full border-4",
              !eraser && color === index ? "border-brand-mint" : "border-white/70",
            )}
            style={{ background: item }}
          />
        ))}
        <button
          type="button"
          aria-pressed={eraser}
          onClick={() => setEraser(!eraser)}
          className={cn(button, eraser ? "bg-brand-mint text-[#05201d]" : "bg-[#16302d]")}
        >
          {t("eraser")}
        </button>
        <button type="button" onClick={clear} className={cn(button, "bg-[#16302d]")}>
          {t("clear")}
        </button>
      </div>
      <canvas
        ref={canvas}
        width={WIDTH}
        height={HEIGHT}
        aria-label={t("label")}
        className="m-auto max-h-full w-full cursor-crosshair touch-none rounded-xl bg-white object-contain"
        style={{ aspectRatio: `${WIDTH}/${HEIGHT}` }}
        onPointerDown={(event) => {
          event.currentTarget.setPointerCapture(event.pointerId);
          last.current = place(event);
          draw(event);
        }}
        onPointerMove={draw}
        onPointerUp={() => (last.current = null)}
        onPointerCancel={() => (last.current = null)}
      />
    </div>
  );
}
