import type { AccountStatus } from "@/lib/session";

export type Mode = "home" | "online" | "both";
export type Slot = "morning" | "afternoon" | "evening";
export type Option = { id: number; name: string };

export type Reference = {
  id: number;
  name: string;
  phone: string;
  relation: string;
  called: boolean;
};

export type StepId = "basic" | "subjects" | "schedule" | "identity" | "education";

export type Profile = {
  name: string;
  headline: string | null;
  about: string | null;
  institution: string | null;
  qualification: string | null;
  experience_years: number | null;
  teach_mode: Mode | null;
  is_school_teacher: boolean;
  declaration_signed: boolean;
  level: number;
  photo_url: string | null;
  subjects: {
    category_id: number;
    name: string;
    salary_minor: number | null;
    class_levels: Option[];
    curricula: Option[];
  }[];
  areas: Option[];
  availability: { weekday: number; slot: Slot }[];
  references: Reference[];
  steps: Record<StepId, boolean>;
  completion_percent: number;
};

export type DocumentKind =
  | "nid_front"
  | "nid_back"
  | "selfie"
  | "student_id"
  | "certificate"
  | "teaching_video";

export type Level = 2 | 3 | 4;
export type VerificationStatus = "draft" | "submitted" | "approved" | "reupload" | "rejected";

export const REASONS = [
  "unclear",
  "wrong_document",
  "name_mismatch",
  "expired",
  "not_genuine",
  "not_enough",
] as const;

export type Verification = {
  level: Level;
  status: VerificationStatus;
  reason: (typeof REASONS)[number] | null;
  submitted_at: string | null;
  documents: { id: number; kind: DocumentKind; original_name: string; mime: string }[];
};

/** The same rules as VerificationLevel in the API. */
export const LEVELS: Record<
  Level,
  {
    kinds: DocumentKind[];
    checks: ("name_matches" | "selfie_matches" | "video_call" | "documents_genuine" | "sample_reviewed")[];
  }
> = {
  2: {
    kinds: ["nid_front", "nid_back", "selfie"],
    checks: ["name_matches", "selfie_matches", "video_call"],
  },
  3: { kinds: ["student_id", "certificate"], checks: ["documents_genuine"] },
  4: { kinds: ["teaching_video"], checks: ["sample_reviewed"] },
};

export const REFERENCES_NEEDED = 2;

export type TutorDetails = {
  id: number;
  phone: string;
  gender: "female" | "male" | null;
  status: AccountStatus;
  home_area: string | null;
  profile: Profile;
  verifications: Verification[];
  views: { viewer: string | null; kind: DocumentKind; at: string }[];
  can_suspend: boolean;
};

export type SubjectOptions = {
  categories: { id: number; name: string; skills: Option[] }[];
  class_levels: Option[];
  curricula: Option[];
};
