import { getFormatter, getLocale, getTranslations } from "next-intl/server";
import { TextLink } from "@/features/auth/parts";
import { Link } from "@/i18n/navigation";
import { cn } from "@/lib/cn";
import { getPages, type PageContent } from "@/lib/content";
import { RichText } from "./rich-text";

/** Policies, and the pages that staff add themselves. */
export async function TextView({ page }: { page: PageContent }) {
  const [t, format, pages] = await Promise.all([
    getTranslations("textPage"),
    getFormatter(),
    getPages(await getLocale()),
  ]);
  const policies = page.kind === "policy" ? pages.filter(({ kind }) => kind === "policy") : [];
  return (
    <div
      className={cn(
        "page-width grid items-start gap-8 pt-10 pb-20 sm:pt-14",
        policies.length > 0 && "lg:grid-cols-[270px_minmax(0,1fr)]",
      )}
    >
      {policies.length > 0 && (
        <nav
          aria-label={t("policies")}
          className="flex flex-col gap-1 rounded-[20px] border border-line bg-surface p-4 lg:sticky lg:top-5"
        >
          <h2 className="px-3 py-1.5 text-[13px] font-extrabold text-muted">{t("policies")}</h2>
          {policies.map(({ slug, title }) => (
            <Link
              key={slug}
              href={`/${slug}`}
              aria-current={slug === page.slug ? "page" : undefined}
              className={cn(
                "rounded-xl px-3 py-2.5 text-[15px] font-bold",
                slug === page.slug ? "bg-primary-soft text-primary-ink" : "hover:bg-surface-2",
              )}
            >
              {title}
            </Link>
          ))}
          <p className="mt-2 border-t border-line px-3 pt-3.5 text-sm text-muted">
            {t("question")} <TextLink href="/contact">{t("contact")}</TextLink>
          </p>
        </nav>
      )}
      <article className="mx-auto flex w-full max-w-[860px] flex-col gap-7 rounded-3xl border border-line bg-surface p-6 sm:p-11">
        <header>
          <h1 className="text-3xl leading-tight font-extrabold tracking-[-0.02em] sm:text-[38px]">
            {page.title}
          </h1>
          {page.published_at && (
            <p className="mt-2 text-[13px] text-muted">
              {t("updated", {
                day: format.dateTime(new Date(page.published_at), { dateStyle: "long" }),
              })}
            </p>
          )}
          <RichText text={page.intro} className="mt-4 text-[17px]" />
        </header>
        {page.sections.map((section, index) => (
          <section key={index}>
            {section.title && <h2 className="mb-2 text-xl font-extrabold">{section.title}</h2>}
            <RichText text={section.text} />
          </section>
        ))}
      </article>
    </div>
  );
}
