import { existsSync, readdirSync, readFileSync, statSync } from "node:fs";
import path from "node:path";
import { expect, test } from "@playwright/test";
import { CLIENT_TEXTS, EVERYWHERE, type TextGroup } from "../src/i18n/client-texts";

const APP = "src/app/[locale]";

const filesIn = (folder: string): string[] =>
  readdirSync(folder, { withFileTypes: true }).flatMap((entry) =>
    entry.isDirectory() ? filesIn(`${folder}/${entry.name}`) : /\.tsx?$/.test(entry.name) ? [`${folder}/${entry.name}`] : [],
  );

function fileOf(from: string, name: string) {
  const base = name.startsWith("@/") ? `src/${name.slice(2)}` : name.startsWith(".") ? path.posix.join(path.posix.dirname(from), name) : null;
  return base && ["", ".ts", ".tsx"].map((end) => base + end).find((file) => existsSync(file) && statSync(file).isFile());
}

/** Follows the imports of pages, and lists the texts used from the first "use client" on. */
function textsOf(pages: string[]) {
  const seen = new Set<string>();
  const texts = new Set<string>();
  function follow(file: string, before: boolean) {
    const code = readFileSync(file, "utf8");
    const browser = before || /^\s*"use client"/.test(code);
    if (seen.has(`${file}${browser}`)) return;
    seen.add(`${file}${browser}`);
    if (browser) {
      for (const [, name] of code.matchAll(/useTranslations\(([^)]*)\)/g)) texts.add(/^"(.+)"$/.exec(name.trim())?.[1] ?? `${file}: ${name}`);
    }
    for (const [, name] of code.matchAll(/(?:from|import)\s*\(?\s*"([^"]+)"/g)) {
      const next = fileOf(file, name);
      if (next) follow(next, browser);
    }
  }
  pages.forEach((page) => follow(page, false));
  return [...texts];
}

test("every part of the website sends the texts its forms need", () => {
  const groups = Object.keys(CLIENT_TEXTS) as TextGroup[];
  /** The deepest folder with its own list, as with layouts. */
  const groupOf = (file: string) =>
    groups.filter((group) => file.startsWith(`${APP}/${group}/`)).sort((a, b) => b.length - a.length)[0];
  const missing: string[] = [];
  for (const group of groups) {
    const has: readonly string[] = [...EVERYWHERE, ...CLIENT_TEXTS[group]];
    for (const text of textsOf(filesIn(`${APP}/${group}`).filter((file) => groupOf(file) === group))) {
      if (!has.some((item) => text === item || text.startsWith(`${item}.`))) missing.push(`${group}: ${text}`);
    }
    expect(readFileSync(`${APP}/${group}/layout.tsx`, "utf8")).toContain(`<Texts group="${group}">`);
  }
  expect(missing).toEqual([]);
  expect(filesIn(APP).filter((file) => !groupOf(file))).toEqual([`${APP}/error.tsx`, `${APP}/layout.tsx`]);
});
