import "server-only";
import type { Country } from "./parts";
import type { Zones } from "./types";

/** Names are made on the server, because browsers do not all know the Bangla ones. */
export function countriesOf(zones: Zones, locale: string): Country[] {
  const names = new Intl.DisplayNames(locale, { type: "region" });
  return Object.keys(zones).map((code) => ({ code, name: names.of(code) ?? code }));
}

export const countryName = (code: string, locale: string) =>
  new Intl.DisplayNames(locale, { type: "region" }).of(code) ?? code;
