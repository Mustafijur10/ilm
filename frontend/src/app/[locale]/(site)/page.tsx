import { Suspense } from "react";
import { useTranslations } from "next-intl";
import { getTranslations } from "next-intl/server";
import { Badge, Card, type Tone } from "@/components/ui/display";
import { getHealth } from "@/lib/api";

// Temporary: the real home page is built in step 11.

type Row = { id: string; label: string; status: string; tone: Tone };

function StatusList({ rows }: { rows: Row[] }) {
  return (
    <Card flush>
      <ul className="divide-y divide-line">
        {rows.map((row) => (
          <li key={row.id} className="flex items-center justify-between p-4">
            <span className="font-semibold">{row.label}</span>
            <Badge tone={row.tone}>{row.status}</Badge>
          </li>
        ))}
      </ul>
    </Card>
  );
}

async function LiveStatus() {
  const [t, health] = await Promise.all([getTranslations("health"), getHealth()]);
  const checks = [
    ["website", true],
    ["api", health !== null],
    ["database", health?.checks.database ?? false],
  ] as const;

  return (
    <StatusList
      rows={checks.map(([id, ok]) => ({
        id,
        label: t(id),
        status: ok ? t("working") : t("failing"),
        tone: ok ? "success" : "danger",
      }))}
    />
  );
}

export default function Home() {
  const t = useTranslations("health");
  return (
    <div className="mx-auto flex w-full max-w-md flex-col gap-6 px-5 py-20">
      <h1 className="text-3xl font-extrabold">{t("title")}</h1>
      <Suspense
        fallback={
          <StatusList
            rows={(["website", "api", "database"] as const).map((id) => ({
              id,
              label: t(id),
              status: t("checking"),
              tone: "neutral",
            }))}
          />
        }
      >
        <LiveStatus />
      </Suspense>
    </div>
  );
}
