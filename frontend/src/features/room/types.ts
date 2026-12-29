export type Ticket = { url: string; token: string };

export type Person = {
  id: number;
  name: string;
  here: boolean;
  came: boolean;
  late: boolean;
  hand: boolean;
};

/** Without a person it is from the teacher. */
export type Message = {
  id: number;
  body: string;
  created_at: string;
  person: number | null;
  name: string | null;
};

export type RoomState = {
  state: "early" | "waiting" | "live" | "over";
  started_at: string | null;
  recording: boolean;
  people: Person[];
  messages: Message[];
};

export type ClassRoomInfo = RoomState & {
  id: number;
  starts_at: string;
  minutes: number;
  topic: string | null;
  classroom_id: number;
  title: string;
  teacher: string;
  /** The enrolment, or null for the teacher. */
  me: number | null;
  my_name: string;
  /** False while no video service is connected. */
  video: boolean;
};

export type Entry = { started: boolean; ticket: Ticket | null; can_record: boolean };
