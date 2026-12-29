"use client";

import { useState, type FormEvent } from "react";
import { useTranslations } from "next-intl";
import { AreaOptions } from "@/components/area-options";
import { Button } from "@/components/ui/button";
import { Checkbox, SelectField, TextField } from "@/components/ui/field";
import { formValues, useSubmit } from "@/features/use-submit";
import { Link, useRouter } from "@/i18n/navigation";
import { apiPost } from "@/lib/api-client";
import { cn } from "@/lib/cn";
import { Heading, Notice, TextLink } from "./parts";
import { ROLES, type RegisterRole } from "./types";

export type AreaNode = {
  id: number;
  slug: string;
  name: string;
  is_live: boolean;
  children: AreaNode[];
};

const ABROAD = "abroad";

/** With `only`, the form is for that one role. */
export function RegisterForm({
  cities,
  requireEmail,
  only,
  start = "guardian",
}: {
  cities: AreaNode[];
  requireEmail: boolean;
  only?: RegisterRole;
  start?: RegisterRole;
}) {
  const t = useTranslations("auth");
  const router = useRouter();
  const { submit, ready, pending, error, fields } = useSubmit();
  const [role, setRole] = useState<RegisterRole>(only ?? start);
  const firstCity = String(cities[0]?.id ?? ABROAD);
  const [city, setCity] = useState(role === "family" ? ABROAD : firstCity);
  // Experts meet everybody online.
  const online = role === "consultant";
  const areas = !online && cities.find(({ id }) => String(id) === city)?.children;

  function chooseRole(next: RegisterRole) {
    setRole(next);
    setCity(next === "family" ? ABROAD : firstCity);
  }

  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const { terms, city: from, area_id, ...values } = formValues(event.currentTarget);
    submit(async () => {
      await apiPost("/auth/register", {
        ...values,
        role,
        abroad: !online && from === ABROAD,
        area_id: area_id ? Number(area_id) : null,
        terms: terms === "on",
      });
      router.push("/verify");
    });
  }

  const legal = (href: string) =>
    function LegalLink(text: React.ReactNode) {
      return (
        <Link href={href} target="_blank" className="font-bold text-primary underline">
          {text}
        </Link>
      );
    };

  return (
    <form method="post" onSubmit={onSubmit} noValidate className="flex flex-col gap-4">
      {only ? (
        <h2 className="text-[22px] font-extrabold">{t("register.tutorTitle")}</h2>
      ) : (
        <Heading title={t("register.title")} text={t("register.text")} />
      )}
      {error && <Notice tone="error">{error}</Notice>}

      {!only && <fieldset>
        <legend className="sr-only">{t("register.joiningAs")}</legend>
        <div className="grid grid-cols-2 gap-2">
          {ROLES.map((id) => (
            <label
              key={id}
              className={cn(
                "flex cursor-pointer flex-col gap-0.5 rounded-xl border-2 p-3 has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-primary",
                role === id ? "border-primary bg-primary-soft" : "border-line",
              )}
            >
              <input
                type="radio"
                name="role"
                value={id}
                checked={role === id}
                onChange={() => chooseRole(id)}
                className="sr-only"
              />
              <span className="text-sm font-extrabold">{t(`roles.${id}.label`)}</span>
              <span className="text-xs text-muted">{t(`roles.${id}.text`)}</span>
            </label>
          ))}
        </div>
      </fieldset>}

      <TextField
        label={t("fields.name")}
        name="name"
        autoComplete="name"
        error={fields.name}
      />
      <div className="grid items-start gap-x-3 gap-y-4 xs:grid-cols-2">
        <TextField
          label={t("fields.phone")}
          name="phone"
          type="tel"
          autoComplete="tel"
          placeholder={role === "family" ? "+44 7XXX XXXXXX" : "01XXXXXXXXX"}
          error={fields.phone}
        />
        <TextField
          label={t(requireEmail ? "fields.emailRequired" : "fields.email")}
          name="email"
          type="email"
          autoComplete="email"
          error={fields.email}
        />
        {!online && (
          <SelectField
            label={t("fields.city")}
            name="city"
            value={city}
            onChange={(event) => setCity(event.target.value)}
          >
            {cities.map(({ id, name }) => (
              <option key={id} value={id}>
                {name}
              </option>
            ))}
            <option value={ABROAD}>{t("fields.abroad")}</option>
          </SelectField>
        )}
        {areas && (
          <SelectField
            key={city}
            label={t("fields.area")}
            name="area_id"
            defaultValue=""
            error={fields.area_id}
          >
            <option value="" disabled>
              {t("fields.choose")}
            </option>
            <AreaOptions areas={areas} />
          </SelectField>
        )}
        {role === "tutor" && (
          <SelectField
            label={t("fields.gender")}
            name="gender"
            defaultValue=""
            error={fields.gender}
          >
            <option value="" disabled>
              {t("fields.choose")}
            </option>
            <option value="female">{t("fields.female")}</option>
            <option value="male">{t("fields.male")}</option>
          </SelectField>
        )}
      </div>
      <div className="grid items-start gap-x-3 gap-y-4 xs:grid-cols-2">
        <TextField
          label={t("fields.password")}
          name="password"
          type="password"
          autoComplete="new-password"
          hint={t("password.rule")}
          error={fields.password}
        />
        <TextField
          label={t("fields.confirm")}
          name="password_confirmation"
          type="password"
          autoComplete="new-password"
        />
      </div>
      <div>
        <Checkbox
          name="terms"
          aria-invalid={fields.terms ? true : undefined}
          label={t.rich("register.terms", {
            terms: legal("/terms"),
            privacy: legal("/privacy"),
            conduct: legal("/code-of-conduct"),
          })}
        />
        {fields.terms && (
          <p role="alert" className="text-[13px] font-semibold text-danger">
            {fields.terms}
          </p>
        )}
      </div>
      <Button type="submit" size="lg" loading={pending} disabled={!ready}>
        {t("register.submit")}
      </Button>
      <p className="text-center text-sm text-muted">
        {t("register.already")} <TextLink href="/login">{t("login.submit")}</TextLink>
      </p>
    </form>
  );
}
