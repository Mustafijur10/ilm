"use client";

import { cn } from "@/lib/cn";

export const ROOM_ICONS = {
  mic: "M12 2a3 3 0 0 0-3 3v7a3 3 0 0 0 6 0V5a3 3 0 0 0-3-3zM19 10v2a7 7 0 0 1-14 0v-2M12 19v3",
  camera: "M23 7l-7 5 7 5V7zM1 5h15v14H1z",
  screen: "M2 4h20v13H2zM8 21h8M12 17v4M9 10l3-3 3 3M12 7v7",
  board: "M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z",
  record: "M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20z",
  hand: "M18 11V6a2 2 0 0 0-4 0v5M14 10V4a2 2 0 0 0-4 0v6M10 10.5V6a2 2 0 0 0-4 0v8a8 8 0 0 0 16 0v-3a2 2 0 0 0-4 0",
  data: "M22 12h-4l-3 9L9 3l-3 9H2",
} as const;

/** A round button of the room that is on or off. */
export function RoomButton({
  icon,
  label,
  on,
  danger = false,
  ...button
}: {
  icon: keyof typeof ROOM_ICONS;
  label: string;
  on: boolean;
  danger?: boolean;
  disabled?: boolean;
  onClick: () => void;
}) {
  return (
    <button
      type="button"
      aria-label={label}
      title={label}
      aria-pressed={on}
      className={cn(
        "flex size-[52px] items-center justify-center rounded-2xl disabled:opacity-40",
        on ? (danger ? "bg-[#d92d20] text-white" : "bg-brand-mint text-[#05201d]") : "bg-[#16302d] text-[#e7f0ee]",
      )}
      {...button}
    >
      <svg
        width="22"
        height="22"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        strokeWidth="2"
        strokeLinecap="round"
        strokeLinejoin="round"
        aria-hidden="true"
      >
        <path d={ROOM_ICONS[icon]} />
      </svg>
    </button>
  );
}
