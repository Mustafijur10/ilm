"use client";

import { useRef, type ClipboardEvent, type KeyboardEvent } from "react";
import { useTranslations } from "next-intl";

/** One box per digit. Accepts Bangla digits, pasting and SMS autofill. */
export function CodeInput({
  label,
  length = 6,
  value,
  onChange,
}: {
  label: string;
  length?: number;
  value: string;
  onChange: (code: string) => void;
}) {
  const t = useTranslations("ui");
  const boxes = useRef<(HTMLInputElement | null)[]>([]);

  const focus = (index: number) =>
    boxes.current[Math.max(0, Math.min(index, length - 1))]?.focus();

  function insert(text: string, index: number) {
    const digits = toLatinDigits(text);
    if (!digits) return;
    const start = Math.min(index, value.length);
    const next = (
      value.slice(0, start) +
      digits +
      value.slice(start + digits.length)
    ).slice(0, length);
    onChange(next);
    focus(start + digits.length);
  }

  function onKeyDown(event: KeyboardEvent, index: number) {
    if (event.key === "Backspace") {
      event.preventDefault();
      const target = value[index] ? index : index - 1;
      if (target < 0) return;
      onChange(value.slice(0, target) + value.slice(target + 1));
      focus(target);
    } else if (event.key === "ArrowLeft") {
      focus(index - 1);
    } else if (event.key === "ArrowRight") {
      focus(index + 1);
    }
  }

  return (
    <fieldset className="min-w-0">
      <legend className="mb-1.5 text-sm font-bold">{label}</legend>
      <div className="flex gap-2">
        {Array.from({ length }, (_, index) => (
          <input
            key={index}
            ref={(node) => {
              boxes.current[index] = node;
            }}
            inputMode="numeric"
            autoComplete={index === 0 ? "one-time-code" : "off"}
            aria-label={t("digit", { n: index + 1, total: length })}
            value={value[index] ?? ""}
            onFocus={(event) => event.target.select()}
            onChange={(event) => {
              const old = value[index] ?? "";
              const typed = event.target.value;
              insert(
                typed.length === 2 && old ? typed.replace(old, "") : typed,
                index,
              );
            }}
            onPaste={(event: ClipboardEvent) => {
              event.preventDefault();
              insert(event.clipboardData.getData("text"), index);
            }}
            onKeyDown={(event) => onKeyDown(event, index)}
            className="h-14 w-full max-w-14 min-w-0 rounded-xl border border-line-strong bg-surface text-center text-xl font-extrabold"
          />
        ))}
      </div>
    </fieldset>
  );
}

function toLatinDigits(text: string) {
  return text
    .replace(/[০-৯]/g, (digit) => String(digit.charCodeAt(0) - 0x09e6))
    .replace(/\D/g, "");
}
