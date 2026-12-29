import "server-only";
import { cache } from "react";
import { apiAsVisitor } from "@/lib/auth";
import type { PublicClassroom } from "./class-page";

export const getClassroom = cache(async (slug: string) =>
  /^[a-z0-9-]{1,100}$/.test(slug)
    ? ((await apiAsVisitor<{ data: PublicClassroom }>(`/classrooms/${slug}`))?.data ?? null)
    : null,
);
