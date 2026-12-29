import { notFound } from "next/navigation";
import { getTranslations } from "next-intl/server";
import { Badge, Card } from "@/components/ui/display";
import { BackLink, Heading } from "@/features/auth/parts";
import { apiAsVisitor } from "@/lib/auth";
import { When } from "./parts";
import { CheckWork, RemoveWork } from "./teacher-actions";

type Params = { params: Promise<{ id: string }> };

type Assignment = {
  id: number;
  classroom_id: number;
  classroom: string;
  title: string;
  instructions: string | null;
  marks: number | null;
  due_at: string;
  has_file: boolean;
  submissions: {
    id: number;
    student: string;
    text: string | null;
    has_file: boolean;
    late: boolean;
    submitted_at: string;
    mark: number | null;
    feedback: string | null;
    checked_at: string | null;
  }[];
  missing: string[];
};

type Test = {
  id: number;
  classroom_id: number;
  classroom: string;
  title: string;
  opens_at: string;
  closes_at: string;
  minutes: number;
  questions: { text: string; options: string[]; answer: number }[];
  attempts: { id: number; student: string; started_at: string; submitted_at: string | null; score: number | null }[];
  missing: string[];
};

async function load<T>({ params }: Params, kind: "assignments" | "tests") {
  const { id } = await params;
  const answer = /^\d{1,12}$/.test(id) ? await apiAsVisitor<{ data: T }>(`/teacher/${kind}/${id}`) : null;
  if (!answer) notFound();
  return answer.data;
}

const fileLink = "font-extrabold text-primary hover:underline";

export async function TeacherAssignment(props: Params) {
  const item = await load<Assignment>(props, "assignments");
  const [t, student] = await Promise.all([getTranslations("classes.teacher"), getTranslations("classes.student")]);
  return (
    <>
      <BackLink href={`/teacher/classrooms/${item.classroom_id}`}>← {t("backTo", { title: item.classroom })}</BackLink>
      <Card className="flex flex-col gap-3">
        <Heading as="h2" title={item.title} />
        <p className="text-sm text-muted">{student.rich("due", { time: () => <When value={item.due_at} /> })}</p>
        {item.instructions && <p className="leading-relaxed whitespace-pre-line">{item.instructions}</p>}
        {item.has_file && (
          <a className={fileLink} target="_blank" href={`/api/v1/class-files/assignment/${item.id}`}>
            {t("openFile")}
          </a>
        )}
        {!item.submissions.length && (
          <RemoveWork kind="assignments" id={item.id} title={item.title} classroom={item.classroom_id} />
        )}
      </Card>
      <Card>
        {item.submissions.length ? (
          <ul className="-my-4 divide-y divide-line">
            {item.submissions.map((work) => (
              <li key={work.id} className="flex flex-wrap items-start gap-3 py-4 text-sm">
                <div className="flex min-w-0 flex-1 flex-col gap-1.5">
                  <p className="flex flex-wrap items-center gap-2">
                    <b>{work.student}</b>
                    <span className="text-muted">
                      <When value={work.submitted_at} />
                    </span>
                    {work.late && <Badge tone="warning">{t("late")}</Badge>}
                    {work.mark !== null && item.marks !== null && (
                      <Badge tone="success">{student("score", { score: work.mark, total: item.marks })}</Badge>
                    )}
                  </p>
                  {work.text && <p className="whitespace-pre-line">{work.text}</p>}
                  {work.has_file && (
                    <a className={`${fileLink} self-start`} target="_blank" href={`/api/v1/class-files/submission/${work.id}`}>
                      {t("openFile")}
                    </a>
                  )}
                  {work.feedback && <p className="text-muted">{work.feedback}</p>}
                </div>
                <CheckWork
                  id={work.id}
                  student={work.student}
                  marks={item.marks}
                  mark={work.mark}
                  feedback={work.feedback}
                />
              </li>
            ))}
          </ul>
        ) : (
          <p className="text-sm text-muted">{t("nobody")}</p>
        )}
      </Card>
      {item.missing.length > 0 && (
        <p className="text-sm">
          <b>{t("missing")}:</b> {item.missing.join(", ")}
        </p>
      )}
    </>
  );
}

export async function TeacherTest(props: Params) {
  const item = await load<Test>(props, "tests");
  const [t, student] = await Promise.all([getTranslations("classes.teacher"), getTranslations("classes.student")]);
  return (
    <>
      <BackLink href={`/teacher/classrooms/${item.classroom_id}`}>← {t("backTo", { title: item.classroom })}</BackLink>
      <Card className="flex flex-col gap-3">
        <Heading as="h2" title={item.title} />
        <p className="text-sm text-muted">
          <When value={item.opens_at} /> – <When value={item.closes_at} />
        </p>
        {!item.attempts.length && (
          <RemoveWork kind="tests" id={item.id} title={item.title} classroom={item.classroom_id} />
        )}
      </Card>
      <div className="grid items-start gap-5 lg:grid-cols-2">
        <Card>
          <h2 className="mb-1 text-[17px] font-extrabold">{t("results")}</h2>
          {item.attempts.length ? (
            <ul className="divide-y divide-line">
              {item.attempts.map((attempt) => (
                <li key={attempt.id} className="flex justify-between gap-3 py-3 text-sm">
                  <b>{attempt.student}</b>
                  {attempt.score === null
                    ? t("running")
                    : student("score", { score: attempt.score, total: item.questions.length })}
                </li>
              ))}
            </ul>
          ) : (
            <p className="text-sm text-muted">{t("nobody")}</p>
          )}
          {item.missing.length > 0 && (
            <p className="mt-2 text-sm">
              <b>{t("missing")}:</b> {item.missing.join(", ")}
            </p>
          )}
        </Card>
        <Card>
          <ol className="flex list-decimal flex-col gap-4 pl-5 text-sm">
            {item.questions.map((question, index) => (
              <li key={index}>
                <b className="whitespace-pre-line">{question.text}</b>
                <ul className="mt-1">
                  {question.options.map((option, choice) => (
                    <li key={choice} className={choice === question.answer ? "font-bold text-success-ink" : undefined}>
                      {choice === question.answer ? "✓ " : "· "}
                      {option}
                    </li>
                  ))}
                </ul>
              </li>
            ))}
          </ol>
        </Card>
      </div>
    </>
  );
}
