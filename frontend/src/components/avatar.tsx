import { cn } from "@/lib/cn";
import { initials } from "@/lib/format";

/** Decoration only: the name is always written next to it. */
export function Avatar({
  name,
  photo,
  className,
}: {
  name: string;
  photo: string | null;
  className?: string;
}) {
  const shape = cn("size-16 flex-none rounded-full", className);
  return photo ? (
    // eslint-disable-next-line @next/next/no-img-element -- already small and square
    <img src={photo} alt="" loading="lazy" className={cn(shape, "object-cover")} />
  ) : (
    <span
      aria-hidden="true"
      className={cn(
        shape,
        "flex items-center justify-center bg-accent-soft text-xl font-extrabold text-accent-ink",
      )}
    >
      {initials(name)}
    </span>
  );
}
