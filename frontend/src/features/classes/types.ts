export type Audience = "mixed" | "girls" | "boys";
export type ClassroomStatus = "draft" | "review" | "live" | "paused" | "closed";
export type EnrolmentState = "active" | "due" | "trial" | "pending" | "ended";
export type LessonState = "planned" | "live" | "done" | "cancelled";
export type Time = { weekday: number; starts_at: string; minutes: number };

export type Classroom = {
  id: number;
  slug: string;
  title: string;
  about: string | null;
  audience: Audience;
  is_recorded: boolean;
  seats: number;
  taken: number;
  fee_minor: number;
  starts_on: string;
  status: ClassroomStatus;
  chapters: number | null;
  chapters_done: number;
  subject: string;
  category: { slug: string; name: string };
  class_level: string | null;
  times: Time[];
  teacher: {
    name: string;
    slug: string;
    photo_url: string | null;
    institution: string | null;
    level: number;
    rating: number | null;
    review_count: number;
    gender: "female" | "male" | null;
  };
};

export type ClassRules = {
  teacher_percent: number;
  trial_lessons: number;
  hold_minutes: number;
  refund_days: number;
  refund_lessons: number;
  listing_fee_minor: number;
};

export type Lesson = {
  id: number;
  starts_at: string;
  minutes: number;
  topic: string | null;
  state: LessonState;
  /** The live room can be entered. */
  open: boolean;
  recordings?: { id: number; seconds: number | null }[];
};

/** A lesson in a list of several classes. */
export type PlannedLesson = Lesson & {
  title: string;
  audience: Audience;
  teacher?: string;
  student?: string;
  enrolment?: number;
  classroom_id?: number;
};

export type Seat = {
  id: number;
  student_name: string;
  title: string;
  fee_minor: number;
  state: EnrolmentState;
  paid_until: string | null;
  trial_ends_at: string | null;
  end_reason: "left" | "not_paid" | "refunded" | "class_closed" | "trial_over" | null;
  may_renew: boolean;
  order: string | null;
};

export type Work = {
  kind: "assignment" | "test";
  id: number;
  enrolment: number;
  classroom: string;
  student: string;
  title: string;
  due_at: string;
  opens_at?: string;
  done: boolean;
  late: boolean;
  closed: boolean;
  score: number | null;
  total: number | null;
};

export type Post = {
  id: number;
  body: string;
  created_at: string;
  personal: boolean;
  author: string;
  classroom: string;
};

export type Material = {
  id: number;
  title: string;
  kind: "pdf" | "image" | "video" | "link";
  link: string | null;
  size: number | null;
  created_at: string;
  viewers_count?: number;
};

export type StudentRow = {
  id: number;
  student_name: string;
  classroom_id: number;
  classroom: string;
  class_level: string | null;
  state: EnrolmentState;
  paid_until: string | null;
  end_reason: string | null;
  attendance_percent: number | null;
  homework: { sent: number; given: number };
};
