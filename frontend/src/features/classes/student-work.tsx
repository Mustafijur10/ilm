import { notFound } from "next/navigation";
import { getTranslations } from "next-intl/server";
import { Badge, Card } from "@/components/ui/display";
import { BackLink, Heading } from "@/features/auth/parts";
import { apiAsVisitor } from "@/lib/auth";
import { getSubjects } from "@/lib/catalog";
import { getLocale } from "next-intl/server";
import { When } from "./parts";
import {
  ChangePasswordForm,
  HandInForm,
  StudentProfileForm,
  TestRunner,
  type StudentDetails,
  type TestPaper,
} from "./student-actions";

type Props = {
  params: Promise<{ id: string }>;
  searchParams: Promise<Record<string, string | string[] | undefined>>;
};

type Assignment = {
  id: number;
  title: string;
  instructions: string | null;
  marks: number | null;
  due_at: string;
  has_file: boolean;
  classroom: string;
  enrolment: number;
  student: string;
  submission: {
    id: number;
    text: string | null;
    submitted_at: string;
    mark: number | null;
    feedback: string | null;
    checked_at: string | null;
    has_file: boolean;
  } | null;
};

async function load<T>({ params, searchParams }: Props, kind: "assignments" | "tests") {
  const [{ id }, { enrolment }] = await Promise.all([params, searchParams]);
  const seat = /^\d{1,12}$/.test(String(enrolment)) ? `?enrolment=${enrolment}` : "";
  const answer = /^\d{1,12}$/.test(id) ? await apiAsVisitor<{ data: T }>(`/student/${kind}/${id}${seat}`) : null;
  if (!answer) notFound();
  return answer.data;
}

const fileLink = "self-start font-extrabold text-primary hover:underline";

export async function StudentAssignment(props: Props) {
  const work = await load<Assignment>(props, "assignments");
  const [t, student] = await Promise.all([getTranslations("classes.work"), getTranslations("classes.student")]);
  const sent = work.submission;
  return (
    <>
      <BackLink href={`/student/classes/${work.enrolment}`}>← {t("back")}</BackLink>
      <div className="grid items-start gap-5 lg:grid-cols-2">
        <Card className="flex flex-col gap-3">
          <Heading as="h2" title={work.title} text={`${work.classroom} · ${work.student}`} />
          <p className="flex flex-wrap gap-2">
            <Badge tone="info">{student.rich("due", { time: () => <When value={work.due_at} /> })}</Badge>
            {work.marks !== null && <Badge>{t("marks", { count: work.marks })}</Badge>}
          </p>
          {work.instructions && <p className="leading-relaxed whitespace-pre-line">{work.instructions}</p>}
          {work.has_file && (
            <a className={fileLink} target="_blank" href={`/api/v1/class-files/assignment/${work.id}`}>
              {t("file")}
            </a>
          )}
        </Card>
        <Card className="flex flex-col gap-4">
          <h2 className="text-[17px] font-extrabold">{t("mine")}</h2>
          {sent && (
            <div className="flex flex-col gap-2 rounded-xl bg-surface-2 p-4 text-sm">
              <p className="flex flex-wrap items-center gap-2">
                <Badge tone={sent.checked_at ? "success" : "info"}>{t(sent.checked_at ? "checked" : "waiting")}</Badge>
                {t.rich("sentAt", { time: () => <When value={sent.submitted_at} /> })}
              </p>
              {sent.text && <p className="whitespace-pre-line">{sent.text}</p>}
              {sent.has_file && (
                <a className={fileLink} target="_blank" href={`/api/v1/class-files/submission/${sent.id}`}>
                  {t("myFile")}
                </a>
              )}
              {sent.mark !== null && work.marks !== null && (
                <p className="text-2xl font-extrabold text-primary">
                  {student("score", { score: sent.mark, total: work.marks })}
                </p>
              )}
              {sent.feedback && (
                <p>
                  <b>{t("feedback")}:</b> {sent.feedback}
                </p>
              )}
            </div>
          )}
          {!sent?.checked_at && <HandInForm id={work.id} enrolment={work.enrolment} again={sent !== null} />}
        </Card>
      </div>
    </>
  );
}

export async function StudentTest(props: Props) {
  const paper = await load<TestPaper>(props, "tests");
  const t = await getTranslations("classes.work");
  return (
    <div className="flex max-w-3xl flex-col gap-5">
      <BackLink href={`/student/classes/${paper.enrolment}`}>← {t("back")}</BackLink>
      <Heading as="h2" title={paper.title} text={`${paper.classroom} · ${paper.student}`} />
      <TestRunner key={paper.id} paper={paper} />
    </div>
  );
}

export async function StudentProfile() {
  const [answer, { class_levels }] = await Promise.all([
    apiAsVisitor<{ data: StudentDetails }>("/student/profile"),
    getLocale().then(getSubjects),
  ]);
  if (!answer) return null;
  return (
    <>
      <StudentProfileForm details={answer.data} levels={class_levels} />
      <ChangePasswordForm />
    </>
  );
}
