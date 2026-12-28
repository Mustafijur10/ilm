import { useTranslations } from "next-intl";
import { Logo } from "@/components/logo";
import { Link } from "@/i18n/navigation";
import { company } from "@/lib/company";

const COPYRIGHT_YEAR = "2026";

export function SiteFooter() {
  const t = useTranslations("footer");
  const nav = useTranslations("nav");

  const columns = [
    {
      title: t("guardians"),
      links: [
        ["/tutors", nav("tutors")],
        ["/post-requirement", nav("post")],
        ["/pricing", t("matching")],
        ["/academy", nav("academy")],
        ["/classes", nav("classes")],
        ["/consultancy", nav("consultancy")],
      ],
    },
    {
      title: t("tutors"),
      links: [
        ["/become-a-tutor", nav("becomeTutor")],
        ["/pricing#tutors", t("fees")],
        ["/become-a-tutor#levels", t("levels")],
        ["/teach/open-classroom", t("openClassroom")],
        ["/terms", t("agreement")],
      ],
    },
    {
      title: t("company"),
      links: [
        ["/about", nav("about")],
        ["/contact", t("contact")],
        ["/pricing#faq", t("faq")],
        ["/contact#safety", t("safety")],
      ],
    },
    {
      title: t("legal"),
      links: [
        ["/privacy", t("privacy")],
        ["/terms", t("terms")],
        ["/refund-policy", t("refund")],
        ["/code-of-conduct", t("conduct")],
      ],
    },
  ];

  return (
    <footer className="bg-brand-dark text-white">
      <div className="page-width flex flex-col gap-10 pt-12 pb-7 sm:pt-16">
        <div className="flex flex-wrap gap-10">
          <div className="flex flex-[2_1_280px] flex-col gap-3.5">
            <Logo onDark />
            <p className="max-w-80 text-sm leading-[1.7] text-[#a7bdb8]">
              {t("about")}
            </p>
            <address className="text-sm leading-[1.9] text-[#d4e2df] not-italic">
              {company.address}, {t("city")}
              <br />
              {company.hotline} · {company.supportEmail}
            </address>
          </div>
          {columns.map((column) => (
            <nav
              key={column.title}
              aria-label={column.title}
              className="flex flex-[1_1_150px] flex-col text-sm"
            >
              <h2 className="mb-1 text-[13px] font-extrabold tracking-[0.06em] text-brand-mint uppercase">
                {column.title}
              </h2>
              {column.links.map(([href, label]) => (
                <Link
                  key={label}
                  href={href}
                  className="py-1.5 text-[#d4e2df] hover:text-white"
                >
                  {label}
                </Link>
              ))}
            </nav>
          ))}
        </div>
        <div className="flex flex-wrap items-center justify-between gap-4 border-t border-[#1f4541] pt-6">
          <div className="flex flex-wrap items-center gap-2 text-xs font-bold">
            <span className="mr-1 text-[#a7bdb8]">{t("accept")}</span>
            {["bKash", "Nagad", "Visa / Mastercard"].map((method) => (
              <span
                key={method}
                className="rounded-md bg-[#123a37] px-2.5 py-1.5"
              >
                {method}
              </span>
            ))}
          </div>
          <p className="text-[13px] text-[#a7bdb8]">
            {t("copyright", {
              year: COPYRIGHT_YEAR,
              license: company.tradeLicense,
            })}
          </p>
        </div>
      </div>
    </footer>
  );
}
