import { notFound } from "next/navigation";
import { apiAsVisitor } from "@/lib/auth";
import { ItemsEditor, type Item } from "./items-editor";
import { KINDS, type Kind } from "./kinds";

export async function AdminItems({ params }: { params: Promise<{ kind: string }> }) {
  const { kind } = await params;
  if (!(kind in KINDS)) notFound();
  const answer = await apiAsVisitor<{ data: Item[] }>(`/admin/content/${kind}`);
  if (!answer) return null;
  return <ItemsEditor key={kind} kind={kind as Kind} items={answer.data} />;
}
