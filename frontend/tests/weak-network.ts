import { createSocket, type Socket } from "node:dgram";
import { networkInterfaces } from "node:os";
import type { Page } from "@playwright/test";

type Limit = { kilobits: number; delay: number; loss: number };

/**
 * A weak connection for picture and sound. The network settings of the browser
 * do not touch this traffic, so it goes through a relay that slows it down,
 * holds it back and loses packets. Call it before the page opens the room.
 * The video server must run on this computer.
 */
export async function weakNetwork(page: Page) {
  let limit: Limit | null = null;
  let received = 0;
  let closed = false;
  // With the camera allowed, the browser sends only from its network addresses.
  const address =
    Object.values(networkInterfaces())
      .flat()
      .find((item) => item && item.family === "IPv4" && !item.internal)?.address ?? "127.0.0.1";
  const free = { up: 0, down: 0 };
  const sockets: Socket[] = [];
  const relays = new Map<number, Promise<number>>();

  function pass(way: "up" | "down", size: number, sendNow: () => void) {
    const send = () => {
      if (closed) return;
      if (way === "down") received += size;
      sendNow();
    };
    if (!limit) return send();
    const now = performance.now();
    const start = Math.max(now, free[way]);
    // A full queue loses packets, like a real phone network.
    if (Math.random() < limit.loss || start - now > 600) return;
    free[way] = start + (size * 8) / limit.kilobits;
    setTimeout(send, free[way] - now + limit.delay);
  }

  /** Opens a relay in front of one port of the video server. */
  function relayTo(serverPort: number) {
    const relay = createSocket("udp4");
    const lines = new Map<number, Socket>();
    sockets.push(relay);
    relay.on("message", (packet, from) => {
      let line = lines.get(from.port);
      if (!line) {
        line = createSocket("udp4");
        line.on("message", (answer) => pass("down", answer.length, () => relay.send(answer, from.port, from.address)));
        lines.set(from.port, line);
        sockets.push(line);
      }
      const to = line;
      pass("up", packet.length, () => to.send(packet, serverPort, "127.0.0.1"));
    });
    return new Promise<number>((ready) => relay.bind(0, address, () => ready(relay.address().port)));
  }

  await page.exposeFunction("relayPort", (port: number) => {
    if (!relays.has(port)) relays.set(port, relayTo(port));
    return relays.get(port)!.then((relay) => `${address} ${relay}`);
  });

  // The browser learns only the address of the relay. The server gets an address
  // that leads nowhere for the browser: with none at all it does not answer.
  await page.addInitScript(() => {
    const { relayPort } = window as unknown as { relayPort: (port: number) => Promise<string> };
    const pc = RTCPeerConnection.prototype;
    const add = pc.addIceCandidate as (candidate: RTCIceCandidateInit) => Promise<void>;
    const set = pc.setRemoteDescription as (description: RTCSessionDescriptionInit) => Promise<void>;
    const listen = pc.addEventListener as (...all: unknown[]) => void;
    /** "… udp 213 127.0.0.1 50001 typ host" gets the address of the relay; other ways are left out. */
    const viaRelay = async (line: string) => {
      const [, start, port, end] = /^(.* udp \d+ )127\.0\.0\.1 (\d+)( typ host.*)$/i.exec(line) ?? [];
      return port ? `${start}${await relayPort(Number(port))}${end}` : null;
    };
    pc.addIceCandidate = async function (this: RTCPeerConnection, init?: RTCIceCandidateInit | null) {
      const candidate = init?.candidate && (await viaRelay(init.candidate));
      if (!candidate) return;
      return add.call(this, { candidate, sdpMid: init.sdpMid, sdpMLineIndex: init.sdpMLineIndex });
    };
    pc.setRemoteDescription = async function (this: RTCPeerConnection, { type, sdp }: RTCSessionDescriptionInit) {
      const lines = (sdp ?? "").split("\r\n").map((line) => (line.startsWith("a=candidate:") ? viaRelay(line) : line));
      return set.call(this, { type, sdp: (await Promise.all(lines)).filter((line) => line !== null).join("\r\n") });
    };
    const hide = (text: string) => text.replace(/(udp \d+) \S+ \d+ typ \w+( raddr \S+ rport \d+)?/gi, "$1 192.0.2.1 9 typ host");
    const withoutAddresses = <T extends RTCSessionDescriptionInit | null>(description: T): T =>
      description && ({ type: description.type, sdp: hide(description.sdp ?? "") } as T);
    for (const name of ["createOffer", "createAnswer"] as const) {
      const make = pc[name] as (...all: unknown[]) => Promise<RTCSessionDescriptionInit>;
      Object.assign(pc, {
        async [name](this: RTCPeerConnection, ...all: unknown[]) {
          return withoutAddresses(await make.apply(this, all));
        },
      });
    }
    for (const name of ["localDescription", "currentLocalDescription", "pendingLocalDescription"] as const) {
      const read = Object.getOwnPropertyDescriptor(pc, name)!.get!;
      Object.defineProperty(pc, name, {
        configurable: true,
        get(this: RTCPeerConnection) {
          return withoutAddresses(read.call(this) as RTCSessionDescriptionInit | null);
        },
      });
    }
    type Listener = (event: RTCPeerConnectionIceEvent) => void;
    pc.addEventListener = function (this: RTCPeerConnection, ...all: unknown[]) {
      const [name, tell, options] = all as [string, Listener, unknown];
      if (name !== "icecandidate") return listen.apply(this, all);
      const hidden: Listener = ({ candidate }) => {
        const init = candidate?.toJSON();
        const next = init && new RTCIceCandidate({ ...init, candidate: hide(init.candidate ?? "") });
        tell.call(this, new RTCPeerConnectionIceEvent(name, { candidate: next ?? null }));
      };
      listen.call(this, name, hidden, options);
    };
    Object.defineProperty(pc, "onicecandidate", {
      configurable: true,
      get: () => null,
      set(this: RTCPeerConnection, tell: Listener | null) {
        if (tell) this.addEventListener("icecandidate", tell);
      },
    });
  });

  return {
    limit(next: Limit | null) {
      limit = next;
      free.up = free.down = 0;
    },
    /** Kilobits per second that reached the browser. */
    async measure(seconds: number) {
      const before = received;
      await new Promise((done) => setTimeout(done, seconds * 1000));
      return ((received - before) * 8) / 1000 / seconds;
    },
    close() {
      closed = true;
      sockets.forEach((socket) => socket.close());
    },
  };
}
