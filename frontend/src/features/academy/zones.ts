export const DHAKA = "Asia/Dhaka";

/** "America/New_York" becomes "New York". */
export const cityOf = (zone: string) => zone.split("/").at(-1)!.replaceAll("_", " ");

/** The clock of a zone at one moment, such as "2027-03-10T18:00". */
export function clockIn(zone: string, moment: Date | number | string): string {
  const parts = Object.fromEntries(
    new Intl.DateTimeFormat("en-CA", {
      timeZone: zone,
      hourCycle: "h23",
      year: "numeric",
      month: "2-digit",
      day: "2-digit",
      hour: "2-digit",
      minute: "2-digit",
    })
      .formatToParts(new Date(moment))
      .map(({ type, value }) => [type, value]),
  );
  return `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}`;
}

/** The moment at which the clock of a zone shows "2027-03-10T18:00". Null while the text is not complete. */
export function momentIn(zone: string, clock: string): Date | null {
  const wanted = Date.parse(`${clock}:00Z`);
  if (Number.isNaN(wanted)) return null;
  // The first guess can be on the other side of a clock change; the second is right.
  let moment = wanted;
  for (let round = 0; round < 2; round++) {
    moment += wanted - Date.parse(`${clockIn(zone, moment)}:00Z`);
  }
  return new Date(moment);
}
