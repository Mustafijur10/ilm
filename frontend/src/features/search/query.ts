export type RawParams = Record<string, string | string[] | undefined>;

/** Each filter in the address, what it may contain, and its name in the API. */
const FILTERS: Record<string, { pattern: RegExp; api: string; many?: boolean }> = {
  q: { pattern: /^.{1,60}$/, api: "q" },
  part: { pattern: /^[a-z0-9-]{1,80}$/, api: "parts[]", many: true },
  class: { pattern: /^\d{1,6}$/, api: "class_id" },
  curriculum: { pattern: /^\d{1,6}$/, api: "curriculum_ids[]", many: true },
  gender: { pattern: /^(female|male)$/, api: "gender" },
  min: { pattern: /^\d{1,6}$/, api: "salary_min_minor" },
  max: { pattern: /^\d{1,6}$/, api: "salary_max_minor" },
  mode: { pattern: /^(home|online)$/, api: "mode" },
  level: { pattern: /^[3-5]$/, api: "level" },
  day: { pattern: /^[0-6]$/, api: "days[]", many: true },
  sort: { pattern: /^(nearest|salary|rating)$/, api: "sort" },
  page: { pattern: /^([2-9]|[1-9]\d{1,2})$/, api: "page" },
};

/** Keeps the filters we know and drops empty or impossible values. */
export function cleanQuery(raw: RawParams): URLSearchParams {
  const clean = new URLSearchParams();
  for (const [name, { pattern, many }] of Object.entries(FILTERS)) {
    const values = [raw[name] ?? []].flat().map((value) => value.trim());
    const valid = [...new Set(values)].filter((value) => pattern.test(value));
    for (const value of many ? valid : valid.slice(0, 1)) clean.append(name, value);
  }
  return clean;
}

/** The same filters for the API, which counts money in poisha. */
export function apiQuery(query: URLSearchParams): URLSearchParams {
  const forApi = new URLSearchParams();
  for (const [name, value] of query) {
    const money = name === "min" || name === "max";
    forApi.append(FILTERS[name].api, money ? String(Number(value) * 100) : value);
  }
  return forApi;
}

export function searchHref(area: string | undefined, query: URLSearchParams): string {
  const path = area ? `/tutors/${area}` : "/tutors";
  return query.size ? `${path}?${query}` : path;
}
