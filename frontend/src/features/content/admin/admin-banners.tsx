import { apiAsVisitor } from "@/lib/auth";
import type { Carousel } from "@/lib/content";
import { BannersEditor, type EditedBanner } from "./banners-editor";

export async function AdminBanners() {
  const answer = await apiAsVisitor<{ data: EditedBanner[]; carousel: Carousel }>(
    "/admin/banners",
  );
  return answer && <BannersEditor banners={answer.data} carousel={answer.carousel} />;
}
