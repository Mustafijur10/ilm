import "server-only";
import { notFound } from "next/navigation";
import { apiAsVisitor, requireArea } from "@/lib/auth";
import type { Order } from "./types";

/** The order in the address, for its payer only. */
export async function loadOrder(params: Promise<{ order: string }>): Promise<Order> {
  await requireArea(undefined, { waiting: true, first: true });
  const { order } = await params;
  const answer = /^ILM-\d{1,12}$/.test(order)
    ? await apiAsVisitor<{ data: Order }>(`/orders/${order}`)
    : null;
  if (!answer) notFound();
  return answer.data;
}
