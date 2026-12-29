export const MODES = ["video", "voice", "chat"] as const;
export const LANGUAGES = ["bn", "en"] as const;
export const PROOFS = ["none", "licence", "degree", "reference"] as const;
export const PAPERS = ["licence", "degree", "reference", "cv"] as const;
export const LENGTHS = [30, 40, 45, 50, 60] as const;

export type Mode = (typeof MODES)[number];
export type Language = (typeof LANGUAGES)[number];
export type Proof = (typeof PROOFS)[number];
export type Paper = (typeof PAPERS)[number];
export type Kind = "full" | "short" | "follow_up";
export type BookingStatus = "held" | "confirmed" | "completed" | "no_show" | "expert_missed" | "cancelled";
export type ConsultantStatus = "draft" | "review" | "returned" | "verified" | "paused";
export type Reason = "expert_missed" | "expert_late" | "client_missed" | "technical" | "not_professional" | "other";

export type Category = {
  id: number;
  slug: string;
  name: string;
  body: string | null;
  is_featured: boolean;
  is_private: boolean;
  experts: number;
  from_minor: number | null;
};

export type ExpertCard = {
  id: number;
  slug: string;
  name: string;
  title: string;
  focus: string;
  languages: Language[];
  fee_minor: number;
  minutes: number;
  rating: number | null;
  review_count: number;
  sessions: number;
  gender: "female" | "male" | null;
  category: string;
  category_slug: string;
  proof: Proof;
  next_free: string | null;
};

export type Expert = ExpertCard & {
  about: string;
  modes: Mode[];
  is_private: boolean;
  kinds: { kind: Kind; minutes: number; price_minor: number; slots: string[] }[];
};

export type Booking = {
  id: number;
  reference: string;
  kind: Kind;
  mode: Mode;
  starts_at: string;
  minutes: number;
  price_minor: number;
  status: BookingStatus;
  moved_from: string | null;
  moves: number;
  cancelled_by: string | null;
  rating: number | null;
  category: string;
  /** The room is open now. */
  open: boolean;
};

export type MyBooking = Booking & {
  topic: string | null;
  plan: string | null;
  expert: { name: string; title: string; slug: string };
  order: string;
  may_change: boolean;
  dispute: { reason: Reason; status: "open" | "refunded" | "declined"; answer: string | null } | null;
};

export type ExpertBooking = Booking & { client: string; has_note: boolean; disputed: boolean };

export type Credential = { id: number; kind: Paper; title: string; number: string | null; mime: string };

export type ChatMessage = { id: number; from_expert: boolean; body: string; created_at: string };

export type ConsultRoomState = { state: "early" | "open" | "over"; other_here: boolean; messages: ChatMessage[] };

export type ConsultRoomInfo = Booking &
  ConsultRoomState & { is_expert: boolean; my_name: string; other_name: string; topic: string | null; video: boolean };
