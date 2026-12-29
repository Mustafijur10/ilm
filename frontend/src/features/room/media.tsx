"use client";

import { useEffect, useRef } from "react";
import type { TrackPublication } from "livekit-client";
import { cn } from "@/lib/cn";

export function Picture({
  track,
  label,
  className,
  contain = false,
}: {
  track: TrackPublication;
  label: string;
  className?: string;
  contain?: boolean;
}) {
  const box = useRef<HTMLVideoElement>(null);
  const media = track.track;
  useEffect(() => {
    const element = box.current;
    if (!element || !media) return;
    media.attach(element);
    return () => {
      media.detach(element);
    };
  }, [media]);
  return (
    <video
      ref={box}
      autoPlay
      playsInline
      muted
      aria-label={label}
      className={cn("size-full", contain ? "object-contain" : "object-cover", className)}
    />
  );
}

export function Sound({ track }: { track: TrackPublication }) {
  const box = useRef<HTMLAudioElement>(null);
  const media = track.track;
  useEffect(() => {
    const element = box.current;
    if (!element || !media) return;
    media.attach(element);
    return () => {
      media.detach(element);
    };
  }, [media]);
  return <audio ref={box} autoPlay />;
}
