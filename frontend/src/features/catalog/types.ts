export type Area = {
  id: number;
  parent_id: number | null;
  kind: "city" | "area" | "sub_area";
  name_en: string;
  name_bn: string;
  is_live: boolean;
  coordinator: { id: number; name: string } | null;
  tutors: number;
  female_percent: number | null;
  passes: boolean;
};

export type AreaList = {
  data: Area[];
  gate: { min_tutors: number; min_female_percent: number };
  coordinators: { id: number; name: string }[];
};

export type Category = {
  id: number;
  parent_id: number | null;
  kind: "category" | "subcategory" | "skill";
  name_en: string;
  name_bn: string;
  credentials_en: string | null;
  credentials_bn: string | null;
  mode: "home" | "online" | "both";
  status: "live" | "review" | "off";
  tutors: number;
};

type Node = { id: number; parent_id: number | null };

/** Puts every item right after its parent, with its depth. */
export function flatten<T extends Node>(items: T[], open?: Set<number>) {
  const rows: { item: T; depth: number; children: T[] }[] = [];
  const add = (parent: number | null, depth: number) => {
    for (const item of items.filter(({ parent_id }) => parent_id === parent)) {
      const children = items.filter(({ parent_id }) => parent_id === item.id);
      rows.push({ item, depth, children });
      if (!open || open.has(item.id)) add(item.id, depth + 1);
    }
  };
  add(null, 0);
  return rows;
}
