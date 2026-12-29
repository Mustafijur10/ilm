"use client";

import {
  useEffect,
  useRef,
  useSyncExternalStore,
  type ReactNode,
} from "react";
import { useLocale, useTranslations } from "next-intl";
import { Logo } from "@/components/logo";
import { Icon, type IconName } from "@/components/ui/icon";
import { LogoutButton } from "@/features/auth/logout-button";
import { Link, usePathname } from "@/i18n/navigation";
import { cn } from "@/lib/cn";
import { formatNumber } from "@/lib/format";
import { AdminSearch } from "./admin-search";

export type NavItem = {
  href: string;
  label: string;
  icon: IconName;
  badge?: number;
};
export type NavGroup = { label?: string; items: NavItem[] };

type AppShellProps = {
  variant: "account" | "admin";
  subtitle: string;
  title: string;
  section: string;
  groups: NavGroup[];
  user: { name: string; role: string; initials: string };
  hotline: string;
  /** Notifications that were not opened yet. */
  unread?: number;
  children: ReactNode;
};

const THEME_KEY = "ilm-admin-theme";
const THEME_EVENT = "ilm-theme-change";

function subscribeToTheme(callback: () => void) {
  window.addEventListener("storage", callback);
  window.addEventListener(THEME_EVENT, callback);
  return () => {
    window.removeEventListener("storage", callback);
    window.removeEventListener(THEME_EVENT, callback);
  };
}

/** Admins can work in a dark theme; the choice stays on their device. */
function useAdminTheme() {
  const theme = useSyncExternalStore(
    subscribeToTheme,
    () => (localStorage.getItem(THEME_KEY) === "dark" ? "dark" : "light"),
    () => "light",
  );
  const toggle = () => {
    localStorage.setItem(THEME_KEY, theme === "dark" ? "light" : "dark");
    window.dispatchEvent(new Event(THEME_EVENT));
  };
  return { theme, toggle };
}

export function AppShell(props: AppShellProps) {
  const { variant, title, section, user, unread = 0, children } = props;
  const locale = useLocale();
  const t = useTranslations("shell");
  const nav = useTranslations("nav");
  const admin = variant === "admin";
  const { theme, toggle } = useAdminTheme();
  const drawer = useRef<HTMLDialogElement>(null);

  // A drawer left open would block the page once the sidebar is back.
  useEffect(() => {
    const wide = window.matchMedia("(min-width: 860px)");
    const close = () => wide.matches && drawer.current?.close();
    wide.addEventListener("change", close);
    return () => wide.removeEventListener("change", close);
  }, []);

  const iconButton =
    "flex size-11 flex-none items-center justify-center rounded-xl border border-line-strong bg-surface-2";

  return (
    <div
      data-theme={admin ? theme : undefined}
      className="flex min-h-screen bg-canvas text-ink"
    >
      <aside className="sticky top-0 hidden h-screen w-[260px] flex-none overflow-y-auto md:block print:hidden">
        <Sidebar {...props} />
      </aside>
      <dialog
        ref={drawer}
        aria-label={t("menu")}
        onClick={(event) => {
          if (event.target === event.currentTarget) drawer.current?.close();
        }}
        className="m-0 h-dvh max-h-none w-[280px] overflow-y-auto backdrop:bg-black/45"
      >
        <Sidebar {...props} onNavigate={() => drawer.current?.close()} />
      </dialog>

      <div className="flex min-w-0 flex-1 flex-col">
        <header className="flex flex-wrap items-center gap-x-4 gap-y-3 border-b border-line bg-surface px-4 py-3.5 md:px-7 print:hidden">
          <button
            type="button"
            aria-label={nav("openMenu")}
            onClick={() => drawer.current?.showModal()}
            className={cn(iconButton, "md:hidden")}
          >
            <Icon name="menu" size={20} />
          </button>
          <div className="min-w-0 flex-1">
            <p className="text-xs font-semibold text-muted">{section}</p>
            <h1 className="truncate text-xl font-extrabold tracking-[-0.01em]">
              {title}
            </h1>
          </div>
          {admin && (
            <>
              <AdminSearch />
              <button
                type="button"
                onClick={toggle}
                aria-label={theme === "dark" ? t("toLight") : t("toDark")}
                className="flex min-h-11 items-center gap-2 rounded-xl border border-line-strong bg-surface-2 px-3.5 text-[13px] font-bold"
              >
                <Icon name={theme === "dark" ? "sun" : "moon"} />
                <span className="hidden md:inline">
                  {theme === "dark" ? t("light") : t("dark")}
                </span>
              </button>
            </>
          )}
          <Link
            href="/notifications"
            aria-label={unread ? t("unread", { count: unread }) : t("notifications")}
            className={cn(iconButton, "relative")}
          >
            <Icon name="bell" />
            {unread > 0 && (
              <span className="absolute -top-1.5 -right-1.5 min-w-5 rounded-full bg-brand-amber px-1 text-center text-[11px] leading-5 font-extrabold text-brand-dark">
                {unread > 99 ? `${formatNumber(99, locale)}+` : formatNumber(unread, locale)}
              </span>
            )}
          </Link>
          <div className="hidden items-center gap-2.5 xs:flex">
            <span
              aria-hidden="true"
              className="flex size-10 items-center justify-center rounded-full bg-brand-amber text-sm font-extrabold text-brand-dark"
            >
              {user.initials}
            </span>
            <span className="hidden flex-col leading-tight md:flex">
              <span className="text-sm font-bold">{user.name}</span>
              <span className="text-xs text-muted">{user.role}</span>
            </span>
          </div>
          <LogoutButton
            to={admin ? "/admin/login" : "/login"}
            aria-label={t("logout")}
            title={t("logout")}
            className={iconButton}
          >
            <Icon name="logout" />
          </LogoutButton>
        </header>
        <main id="content" className="flex flex-col gap-5 p-4 md:p-7">
          {children}
        </main>
      </div>
    </div>
  );
}

function Sidebar({
  variant,
  subtitle,
  groups,
  hotline,
  onNavigate,
}: AppShellProps & { onNavigate?: () => void }) {
  const t = useTranslations("shell");
  const brand = useTranslations("brand");
  // These pages are opened from another page of the menu, which stays marked.
  const pathname = usePathname()
    .replace(/^\/admin\/content(?=\/|$)/, "/admin/pages")
    .replace(/^\/student\/(assignments|tests)(?=\/)/, "/student/classes")
    .replace(/^\/teacher\/(assignments|tests)(?=\/)/, "/teacher/classrooms");
  const admin = variant === "admin";

  // The most specific match wins, so "/admin" is not active on "/admin/tutors".
  const active = groups
    .flatMap((group) => group.items)
    .filter(({ href }) => pathname === href || pathname.startsWith(`${href}/`))
    .sort((a, b) => b.href.length - a.href.length)[0]?.href;

  return (
    <div
      className={cn(
        "flex min-h-full flex-col gap-[18px] px-3.5 py-5",
        admin
          ? "bg-side text-side-text"
          : "border-r border-line bg-surface text-ink",
      )}
    >
      <Link href="/" aria-label={brand("home")} className="px-2 py-1">
        <Logo subtitle={subtitle} onDark={admin} size={36} />
      </Link>
      <nav aria-label={t("menu")} className="flex flex-col gap-3.5">
        {groups.map((group, index) => (
          <div key={group.label ?? index} className="flex flex-col gap-0.5">
            {group.label && (
              <p className="px-2.5 pb-1.5 text-[11px] font-extrabold tracking-[0.08em] text-[#8aa39e] uppercase">
                {group.label}
              </p>
            )}
            {group.items.map((item) => (
              <Link
                key={item.href}
                href={item.href}
                onClick={onNavigate}
                aria-current={item.href === active ? "page" : undefined}
                className={cn(
                  "flex min-h-10 items-center gap-2.5 rounded-[10px] px-2.5 text-sm font-semibold",
                  item.href === active &&
                    (admin
                      ? "bg-side-active text-white"
                      : "bg-primary-soft text-primary-ink"),
                )}
              >
                <Icon name={item.icon} />
                <span className="flex-1">{item.label}</span>
                {!!item.badge && (
                  <span className="rounded-full bg-brand-amber px-[7px] py-0.5 text-[11px] font-extrabold text-brand-dark">
                    {item.badge}
                  </span>
                )}
              </Link>
            ))}
          </div>
        ))}
      </nav>
      {admin ? (
        <Link
          href="/"
          className="mt-auto flex items-center justify-between rounded-xl bg-side-active p-3 text-[13px] font-bold text-white"
        >
          {t("viewSite")}
          <Icon name="external" size={16} />
        </Link>
      ) : (
        <div className="mt-auto rounded-[14px] bg-surface-2 p-3.5 text-[13px] leading-normal">
          <b>{t("help")}</b>
          <p className="text-muted">
            {t("helpText", { hotline })}
          </p>
        </div>
      )}
    </div>
  );
}
