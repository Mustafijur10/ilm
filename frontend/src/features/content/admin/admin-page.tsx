import { notFound } from "next/navigation";
import { apiAsVisitor } from "@/lib/auth";
import { PageEditor, type EditedPage } from "./page-editor";

export async function AdminPage({ params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;
  const answer = /^\d+$/.test(id)
    ? await apiAsVisitor<{ data: EditedPage }>(`/admin/pages/${id}`)
    : null;
  if (!answer) notFound();
  return <PageEditor page={answer.data} />;
}
