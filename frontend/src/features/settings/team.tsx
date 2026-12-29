"use client";

import { useState, type FormEvent } from "react";
import { useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { Dialog } from "@/components/ui/dialog";
import { Badge, DataTable } from "@/components/ui/display";
import { SelectField, Switch, TextField } from "@/components/ui/field";
import { Notice } from "@/features/auth/parts";
import { SaveBar } from "@/features/save-bar";
import { useSave } from "@/features/use-save";
import { formValues } from "@/features/use-submit";
import { apiPost, apiSend } from "@/lib/api-client";
import type { Permission, Role } from "@/lib/session";

const PERMISSIONS: Permission[] = [
  "approve_users",
  "verify_tutors",
  "manage_placements",
  "manage_classes",
  "change_fees",
  "approve_payouts",
  "handle_reports",
  "edit_pages",
  "manage_catalog",
  "manage_settings",
];

type Member = {
  id: number;
  name: string;
  phone: string;
  role: Role;
  active: boolean;
  areas: string[];
};

export type TeamData = {
  data: Member[];
  roles: { id: Role; permissions: Permission[] }[];
};

type Issued = { data: { temporary_password: string } };

export function Team({ data, roles, ownId }: TeamData & { ownId: number }) {
  const t = useTranslations("settings");
  const roleName = useTranslations("roles");
  const [editing, setEditing] = useState<Member | "new">();
  const [password, setPassword] = useState<{ name: string; value: string }>();
  const member = editing === "new" ? undefined : editing;

  return (
    <div className="flex flex-col gap-5">
      <DataTable
        caption={t("matrixTitle")}
        rows={PERMISSIONS}
        rowKey={(permission) => permission}
        columns={[
          {
            key: "permission",
            header: t("permission"),
            cell: (permission) => <b>{t(`permissions.${permission}`)}</b>,
          },
          ...roles.map((role) => ({
            key: role.id,
            header: roleName(role.id),
            cell: (permission: Permission) => {
              const allowed = role.permissions.includes(permission);
              return (
                <span className={allowed ? "font-bold text-success-ink" : "text-muted"}>
                  <span aria-hidden="true">{allowed ? "✓" : "—"}</span>
                  <span className="sr-only">{t(allowed ? "allowed" : "notAllowed")}</span>
                </span>
              );
            },
          })),
        ]}
      />
      <div className="flex flex-wrap items-center justify-between gap-3">
        <p className="text-sm text-muted">{t("teamNote", { n: data.length })}</p>
        <Button size="sm" onClick={() => setEditing("new")}>
          {t("addMember")}
        </Button>
      </div>
      <DataTable
        caption={t("teamTitle")}
        rows={data}
        rowKey={(row) => String(row.id)}
        columns={[
          {
            key: "name",
            header: t("member"),
            cell: (row) => (
              <>
                <span className="block font-bold">{row.name}</span>
                <span dir="ltr" className="text-xs text-muted">
                  {row.phone}
                </span>
              </>
            ),
          },
          { key: "role", header: t("role"), cell: (row) => roleName(row.role) },
          { key: "areas", header: t("areas"), cell: (row) => row.areas.join(", ") || "—" },
          {
            key: "status",
            header: t("status"),
            cell: (row) => (
              <Badge tone={row.active ? "success" : "danger"}>
                {t(row.active ? "active" : "stopped")}
              </Badge>
            ),
          },
          {
            key: "edit",
            header: t("change"),
            cell: (row) =>
              row.id === ownId ? (
                <span className="text-muted">{t("you")}</span>
              ) : (
                <Button
                  size="sm"
                  variant="outline"
                  aria-label={t("changeMember", { name: row.name })}
                  onClick={() => setEditing(row)}
                >
                  {t("change")}
                </Button>
              ),
          },
        ]}
      />

      <Dialog
        open={editing !== undefined}
        title={member?.name ?? t("addMember").replace("+ ", "")}
        onClose={() => {
          setEditing(undefined);
          setPassword(undefined);
        }}
      >
        {password ? (
          <div className="flex flex-col gap-4">
            <p className="text-sm leading-normal">{t("passwordText", { name: password.name })}</p>
            <p className="rounded-xl bg-surface-2 p-4 text-center font-mono text-2xl font-bold select-all">
              {password.value}
            </p>
            <Notice tone="info">{t("passwordNote")}</Notice>
          </div>
        ) : (
          editing && (
            <MemberForm
              member={member}
              roles={roles.map(({ id }) => id)}
              onDone={() => setEditing(undefined)}
              onPassword={setPassword}
            />
          )
        )}
      </Dialog>
    </div>
  );
}

function MemberForm({
  member,
  roles,
  onDone,
  onPassword,
}: {
  member?: Member;
  roles: Role[];
  onDone: () => void;
  onPassword: (password: { name: string; value: string }) => void;
}) {
  const t = useTranslations("settings");
  const roleName = useTranslations("roles");
  const form = useSave();

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const { active, ...values } = formValues(event.currentTarget);
    if (member) {
      const done = await form.save(() =>
        apiSend("PATCH", `/admin/team/${member.id}`, { ...values, active: active === "on" }),
      );
      if (done) onDone();
      return;
    }
    await form.save(async () => {
      const { data } = await apiPost<Issued>("/admin/team", values);
      onPassword({ name: values.name, value: data.temporary_password });
    });
  }

  return (
    <form onSubmit={onSubmit} noValidate className="flex flex-col gap-4">
      {!member && (
        <>
          <TextField label={t("name")} name="name" error={form.fields.name} />
          <TextField
            label={t("phone")}
            name="phone"
            type="tel"
            placeholder="01XXXXXXXXX"
            error={form.fields.phone}
          />
        </>
      )}
      <SelectField
        label={t("role")}
        name="role"
        defaultValue={member?.role ?? "operations"}
        error={form.fields.role}
      >
        {roles.map((role) => (
          <option key={role} value={role}>
            {roleName(role)}
          </option>
        ))}
      </SelectField>
      {member && (
        <Switch
          label={t("canLogIn")}
          note={t("canLogInNote")}
          name="active"
          defaultChecked={member.active}
        />
      )}
      <SaveBar state={form} />
      {member && (
        <Button
          variant="outline"
          disabled={form.pending}
          onClick={() =>
            form.save(async () => {
              const { data } = await apiPost<Issued>(`/admin/team/${member.id}/password`);
              onPassword({ name: member.name, value: data.temporary_password });
            })
          }
        >
          {t("newPassword")}
        </Button>
      )}
    </form>
  );
}
