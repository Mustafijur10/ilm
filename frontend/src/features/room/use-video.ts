"use client";

import { useCallback, useEffect, useMemo, useReducer, useRef, useState } from "react";
import type { Participant, Room, TrackPublication } from "livekit-client";
import type { Ticket } from "./types";

export type VideoState = "off" | "connecting" | "on" | "reconnecting" | "lost";
type Problem = "blocked" | "missing" | null;

/**
 * Picture and sound of a room. The library is loaded only when somebody goes in.
 * `onData` gets messages of the others, with the name the server gave them.
 */
export function useVideo(onData: (from: string, data: unknown) => void) {
  const [room, setRoom] = useState<Room | null>(null);
  const [state, setState] = useState<VideoState>("off");
  const [problem, setProblem] = useState<Problem>(null);
  const [saving, setSaving] = useState(false);
  const savingNow = useRef(false);
  const [, changed] = useReducer((count: number) => count + 1, 0);

  const connect = useCallback(async (ticket: Ticket) => {
    setState("connecting");
    const { Room, RoomEvent, VideoPresets } = await import("livekit-client");
    const next = new Room({
      // Sends and loads only what is on the screen, at the size it has there.
      adaptiveStream: true,
      dynacast: true,
      videoCaptureDefaults: { resolution: VideoPresets.h360.resolution },
      publishDefaults: { simulcast: true, videoSimulcastLayers: [VideoPresets.h180] },
    });
    for (const event of [
      RoomEvent.ParticipantConnected,
      RoomEvent.ParticipantDisconnected,
      RoomEvent.TrackSubscribed,
      RoomEvent.TrackUnsubscribed,
      RoomEvent.TrackMuted,
      RoomEvent.TrackUnmuted,
      RoomEvent.LocalTrackPublished,
      RoomEvent.LocalTrackUnpublished,
      RoomEvent.ActiveSpeakersChanged,
    ] as const) {
      next.on(event, () => changed());
    }
    // Cameras switched on later stay out too while somebody saves data.
    next.on(RoomEvent.TrackPublished, (track) => {
      if (savingNow.current && track.source === "camera") track.setSubscribed(false);
    });
    next.on(RoomEvent.Reconnecting, () => setState("reconnecting"));
    next.on(RoomEvent.Reconnected, () => setState("on"));
    next.on(RoomEvent.Disconnected, () => setState("lost"));
    setRoom(next);
    try {
      await next.connect(ticket.url, ticket.token);
      await next.startAudio().catch(() => undefined);
      setState("on");
    } catch {
      setState("lost");
    }
  }, []);

  useEffect(() => {
    if (!room) return;
    const receive = (payload: Uint8Array, from?: { identity: string }) => {
      if (!from) return;
      try {
        onData(from.identity, JSON.parse(new TextDecoder().decode(payload)));
      } catch {
        // Not one of our messages.
      }
    };
    room.on("dataReceived", receive);
    return () => {
      room.off("dataReceived", receive);
    };
  }, [room, onData]);

  // Leaving the page switches camera and microphone off.
  useEffect(() => () => void room?.disconnect(), [room]);

  const tell = useCallback(
    (data: unknown) => {
      if (room?.state !== "connected") return;
      void room.localParticipant
        .publishData(new TextEncoder().encode(JSON.stringify(data)), { reliable: true })
        .catch(() => undefined);
    },
    [room],
  );

  const people = room && state !== "lost" ? [room.localParticipant, ...room.remoteParticipants.values()] : [];
  const find = (identity: string): Participant | undefined => people.find((person) => person.identity === identity);
  const picture = (identity: string, source: "camera" | "screen_share"): TrackPublication | undefined => {
    const track = [...(find(identity)?.trackPublications.values() ?? [])].find((item) => item.source === source);
    return track?.track && !track.isMuted ? track : undefined;
  };

  /** Asks the browser for a device and explains a refusal. */
  async function device(turnOn: () => Promise<unknown> | undefined) {
    setProblem(null);
    try {
      await turnOn();
    } catch (error) {
      const name = error instanceof Error ? error.name : "";
      // Closing the browser's own window for screen sharing is no problem.
      if (name === "NotAllowedError") setProblem("blocked");
      else if (name === "NotFoundError" || name === "NotReadableError") setProblem("missing");
      else throw error;
    }
    changed();
  }

  const me = room?.localParticipant;
  const on = { mic: !!me?.isMicrophoneEnabled, camera: !!me?.isCameraEnabled, screen: !!me?.isScreenShareEnabled };

  return {
    state,
    problem,
    connect,
    tell,
    find,
    picture,
    on,
    toggleMic: () => device(() => me?.setMicrophoneEnabled(!on.mic)),
    toggleCamera: () => device(() => me?.setCameraEnabled(!on.camera)),
    toggleScreen: () => device(() => me?.setScreenShareEnabled(!on.screen, { audio: true })),
    /** Shows a drawing to everybody, in the place of the shared screen. */
    share: useMemo(
      () => async (track: MediaStreamTrack) => {
        const { Track } = await import("livekit-client");
        return me?.publishTrack(track, { source: Track.Source.ScreenShare, name: "board", simulcast: false });
      },
      [me],
    ),
    unshare: useMemo(() => async (track: MediaStreamTrack) => void (await me?.unpublishTrack(track)), [me]),
    saving,
    /** On slow internet: no cameras, only sound and the shared screen. */
    save(less: boolean) {
      setSaving(less);
      savingNow.current = less;
      room?.remoteParticipants.forEach((person) =>
        person.trackPublications.forEach((track) => track.source === "camera" && track.setSubscribed(!less)),
      );
    },
    sounds: people
      .filter((person) => person !== me)
      .flatMap((person) => [...person.trackPublications.values()])
      .filter((track) => track.kind === "audio" && track.track),
  };
}
