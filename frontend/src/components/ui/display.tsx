import type { ComponentProps, ReactNode } from "react";
import { cn } from "@/lib/cn";

const TONES = {
  neutral: "bg-surface-2 text-muted",
  primary: "bg-primary-soft text-primary-ink",
  success: "bg-success-soft text-success-ink",
  warning: "bg-accent-soft text-accent-ink",
  danger: "bg-danger-soft text-danger-ink",
  info: "bg-info-soft text-info-ink",
};

export type Tone = keyof typeof TONES;

export function Badge({
  tone = "neutral",
  children,
}: {
  tone?: Tone;
  children: ReactNode;
}) {
  return (
    <span
      className={cn(
        "inline-flex items-center rounded-full px-2.5 py-1 text-xs font-bold whitespace-nowrap",
        TONES[tone],
      )}
    >
      {children}
    </span>
  );
}

/** `flush` removes the padding, for lists and tables that touch the edges. */
export function Card({
  flush = false,
  className,
  ...props
}: ComponentProps<"section"> & { flush?: boolean }) {
  return (
    <section
      className={cn(
        "min-w-0 rounded-[18px] border border-line bg-surface",
        !flush && "p-5",
        className,
      )}
      {...props}
    />
  );
}

export function StatCard({
  label,
  value,
  note,
}: {
  label: string;
  value: string;
  note?: string;
}) {
  return (
    <div className="rounded-[18px] border border-line bg-surface p-[18px]">
      <div className="text-[13px] font-semibold text-muted">{label}</div>
      <div className="mt-1.5 text-[26px] leading-tight font-extrabold">
        {value}
      </div>
      {note && <div className="mt-1 text-xs text-muted">{note}</div>}
    </div>
  );
}

type Column<Row> = {
  key: string;
  header: string;
  cell: (row: Row) => ReactNode;
};

/** Scrolls sideways inside its own box on narrow screens. */
export function DataTable<Row>({
  caption,
  columns,
  rows,
  rowKey,
  selectedKey,
}: {
  caption: string;
  columns: Column<Row>[];
  rows: Row[];
  rowKey: (row: Row) => string;
  selectedKey?: string;
}) {
  return (
    <div
      role="region"
      aria-label={caption}
      tabIndex={0}
      className="relative overflow-x-auto rounded-[18px] border border-line bg-surface"
    >
      <table className="w-full min-w-[640px] border-collapse text-left text-sm">
        <caption className="sr-only">{caption}</caption>
        <thead className="bg-surface-2 text-xs text-muted">
          <tr>
            {columns.map((column) => (
              <th key={column.key} scope="col" className="px-4 py-3 font-bold">
                {column.header}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {rows.map((row) => (
            <tr
              key={rowKey(row)}
              className={cn(
                "border-t border-line",
                rowKey(row) === selectedKey && "bg-primary-soft/50",
              )}
            >
              {columns.map((column) => (
                <td key={column.key} className="px-4 py-3">
                  {column.cell(row)}
                </td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

function StateBox({
  title,
  text,
  action,
  role,
}: {
  title: string;
  text?: string;
  action?: ReactNode;
  role?: "alert";
}) {
  return (
    <div
      role={role}
      className={cn(
        "flex flex-col items-center gap-3 rounded-[18px] border border-dashed px-6 py-12 text-center",
        role ? "border-danger bg-danger-soft" : "border-line-strong bg-surface",
      )}
    >
      <p className="text-lg font-extrabold">{title}</p>
      {text && <p className="max-w-md text-sm text-muted">{text}</p>}
      {action}
    </div>
  );
}

type StateProps = { title: string; text?: string; action?: ReactNode };

export const EmptyState = (props: StateProps) => <StateBox {...props} />;
export const ErrorState = (props: StateProps) => (
  <StateBox {...props} role="alert" />
);

export function Skeleton({ className }: { className?: string }) {
  return (
    <div
      aria-hidden="true"
      className={cn("animate-pulse rounded-xl bg-surface-2", className)}
    />
  );
}
