import type { Role } from "@/lib/session";

export type Currency = "BDT" | "USD" | "GBP" | "AED";
export type Method = "bkash" | "nagad" | "card" | "bank" | "cash";
export type PaymentStatus = "started" | "checking" | "paid" | "failed" | "expired";
export type OrderKind = "matching" | "placement_fee" | "class_month" | "class_listing" | "academy_month" | "consultation";
export type RefundStatus = "open" | "approved" | "sent" | "declined";
export type RefundReason =
  | "by_mistake"
  | "not_delivered"
  | "not_happy"
  | "other"
  | "paid_twice"
  | "by_staff"
  | "class_closed"
  | "academy_stopped"
  | "expert_cancelled"
  | "client_cancelled"
  | "expert_missed"
  | "dispute";

export type Order = {
  reference: string;
  kind: OrderKind;
  status: "pending" | "paid" | "refunded" | "expired";
  title: string;
  details: string | null;
  payer: string;
  currency: Currency;
  price_minor: number;
  discount_minor: number;
  credit_minor: number;
  total_minor: number;
  refunded_minor: number;
  paid_at: string | null;
  expires_at: string | null;
  /** The payment sent a first login: the payer sets a password next. */
  login_sent: boolean;
  coupon: string | null;
  allows_coupon: boolean;
  methods: Exclude<Method, "cash">[];
  bank: Record<"bank_name" | "bank_account_name" | "bank_account_number" | "bank_routing", string>;
  payment: {
    method: Method;
    status: PaymentStatus;
    failure: "declined" | "cancelled" | "unavailable" | "not_received" | "wrong_amount" | null;
    gateway_transaction: string | null;
    bank_reference: string | null;
    paid_at: string | null;
  } | null;
  refund: { status: RefundStatus; amount_minor: number; reference: string; answer: string | null } | null;
  next: string;
};

/** One payment in the admin lists. */
export type PaymentRow = {
  key: string;
  method: Method;
  amount_minor: number;
  currency: Currency;
  status: PaymentStatus;
  gateway_transaction: string | null;
  bank_reference: string | null;
  created_at: string;
  paid_at: string | null;
  has_slip: boolean;
} & AboutOrder;

export type AboutOrder = {
  order: string;
  order_status: Order["status"];
  title: string;
  details: string | null;
  payer: string;
  payer_role: Role;
};
