import { getTranslations } from "next-intl/server";
import { Badge, Card, EmptyState } from "@/components/ui/display";
import { apiAsVisitor } from "@/lib/auth";
import { NoteDialog, RemoveNote, type Note } from "./note-actions";
import { When } from "./parts";

type Answer = { data: { own: Note[]; shared: Note[]; classrooms: { id: number; title: string }[] } };

function NoteCard({ note, author }: { note: Note; author?: boolean }) {
  return (
    <>
      <h3 className="font-extrabold">{note.title}</h3>
      <p className="text-xs text-muted">
        {[author && note.author, note.classroom].filter(Boolean).join(" · ")}{" "}
        <When value={note.updated_at} style="day" />
      </p>
      {note.body && <p className="text-sm leading-relaxed break-words whitespace-pre-line">{note.body}</p>}
    </>
  );
}

export async function Notes({ teacher = false }: { teacher?: boolean }) {
  const [t, answer] = await Promise.all([getTranslations("classes.notes"), apiAsVisitor<Answer>("/notes")]);
  if (!answer) return null;
  const { own, shared, classrooms } = answer.data;
  return (
    <>
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h2 className="text-lg font-extrabold">{t("own")}</h2>
        <NoteDialog classrooms={classrooms} teacher={teacher} />
      </div>
      {own.length ? (
        <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
          {own.map((note) => (
            <li key={note.id}>
              <Card className="flex h-full flex-col gap-2">
                <NoteCard note={note} />
                <div className="mt-auto flex flex-wrap items-center gap-2 pt-2">
                  <NoteDialog note={note} classrooms={classrooms} teacher={teacher} />
                  <RemoveNote note={note} />
                  {note.shared && <Badge tone="info">{t("isShared")}</Badge>}
                </div>
              </Card>
            </li>
          ))}
        </ul>
      ) : (
        <EmptyState title={t("empty")} text={t("emptyText")} />
      )}
      {shared.length > 0 && (
        <>
          <h2 className="text-lg font-extrabold">{t("shared")}</h2>
          <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            {shared.map((note) => (
              <li key={note.id}>
                <Card className="flex h-full flex-col gap-2">
                  <NoteCard note={note} author />
                </Card>
              </li>
            ))}
          </ul>
        </>
      )}
    </>
  );
}
