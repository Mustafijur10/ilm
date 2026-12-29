import { getTranslations } from "next-intl/server";
import { ButtonLink } from "@/components/ui/button";
import { Card } from "@/components/ui/display";
import { TextLink } from "@/features/auth/parts";
import { getCurrentUser } from "@/lib/auth";
import type { PageContent } from "@/lib/content";
import { getSite } from "@/lib/site";
import { ContactForm } from "./contact-form";
import { RichText } from "./rich-text";

/** Numbers that admin has not filled in yet are shown, but cannot be called. */
function Reach({ value, href }: { value: string; href: string }) {
  const real = !value.startsWith("[");
  return real ? (
    <a href={href} className="text-lg font-extrabold break-words hover:underline">
      {value}
    </a>
  ) : (
    <span className="text-lg font-extrabold break-words">{value}</span>
  );
}

const digits = (value: string) => value.replace(/[^\d+]/g, "");

export async function ContactView({ page }: { page: PageContent }) {
  const [t, { company }, user] = await Promise.all([
    getTranslations("contactPage"),
    getSite(),
    getCurrentUser(),
  ]);
  const ways = [
    ["hotline", company.hotline, `tel:${digits(company.hotline)}`],
    ["whatsapp", company.whatsapp, `https://wa.me/${company.whatsapp.replace(/\D/g, "")}`],
    ["email", company.support_email, `mailto:${company.support_email}`],
  ] as const;

  return (
    <div className="page-width flex flex-col gap-8 pt-12 pb-20 sm:pt-16">
      <header className="max-w-[720px]">
        <h1 className="text-4xl font-extrabold tracking-[-0.03em] sm:text-[46px]">{page.title}</h1>
        <RichText text={page.intro} className="mt-3 text-lg text-muted" />
      </header>
      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        {ways.map(([key, value, href]) => (
          <Card key={key} className="flex flex-col gap-1.5">
            <h2 className="text-[13px] font-extrabold text-primary-ink">{t(`ways.${key}`)}</h2>
            <Reach value={value} href={href} />
            <p className="text-[13px] text-muted">{t(`waysNote.${key}`)}</p>
          </Card>
        ))}
        <section
          id="safety"
          className="flex scroll-mt-5 flex-col gap-1.5 rounded-[18px] border border-danger/30 bg-danger-soft p-5"
        >
          <h2 className="text-[13px] font-extrabold text-danger-ink">{t("ways.safety")}</h2>
          <Reach value={company.safety_line} href={`tel:${digits(company.safety_line)}`} />
          <p className="text-[13px] text-danger-ink">{t("waysNote.safety")}</p>
          <ButtonLink href="/report" size="sm" variant="outline" className="mt-1 self-start">
            {t("report")}
          </ButtonLink>
        </section>
      </div>
      <div className="grid items-start gap-6 lg:grid-cols-[3fr_2fr]">
        <Card className="p-6 sm:p-7">
          <ContactForm name={user?.name} role={user?.role} />
        </Card>
        <div className="flex flex-col gap-4">
          <Card className="flex flex-col gap-1.5 p-6">
            <h2 className="font-extrabold">{t("office")}</h2>
            <p className="text-sm leading-relaxed text-muted">
              {company.address}
              <br />
              {t("visits")}
            </p>
          </Card>
          <section className="flex flex-col gap-2.5 rounded-3xl bg-brand-dark p-6 text-white">
            <h2 className="font-extrabold">{t("quick")}</h2>
            {(
              [
                ["fees", "/pricing#faq"],
                ["replacement", "/refund-policy"],
                ["verified", "/become-a-tutor#levels"],
              ] as const
            ).map(([key, href]) => (
              <TextLink key={key} href={href} className="text-brand-mint!">
                {t(`answers.${key}`)} →
              </TextLink>
            ))}
          </section>
        </div>
      </div>
    </div>
  );
}
