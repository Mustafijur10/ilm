import { Fragment, type ReactNode } from "react";
import { TextLink } from "@/features/auth/parts";
import { cn } from "@/lib/cn";

const INLINE = /(\*\*[^*]+\*\*|\[[^\]]+\]\([^)\s]+\))/;
const LINK = /^\[([^\]]+)\]\((\/(?![/\\])[^\s\\]*|https:\/\/\S+|mailto:\S+|tel:\+?\d+)\)$/;

/** Bold words and links. Anything else, HTML too, is shown as it was typed. */
function inline(text: string): ReactNode {
  return text.split(INLINE).map((part, index) => {
    if (/^\*\*[^*]+\*\*$/.test(part)) return <b key={index}>{part.slice(2, -2)}</b>;
    const link = part.match(LINK);
    if (link) {
      return (
        <TextLink key={index} href={link[2]}>
          {link[1]}
        </TextLink>
      );
    }
    return <Fragment key={index}>{part}</Fragment>;
  });
}

/** Shows what staff wrote: paragraphs, "## " headings and "- " lists. */
export function RichText({ text, className }: { text: string | null; className?: string }) {
  if (!text) return null;
  return (
    <div className={cn("flex flex-col gap-3 leading-[1.75]", className)}>
      {text
        .replace(/\r/g, "")
        .split(/\n{2,}/)
        .filter((block) => block.trim())
        .map((block, index) => {
          const lines = block.split("\n").filter((line) => line.trim());
          if (block.startsWith("## ")) {
            return (
              <h3 key={index} className="text-lg font-extrabold">
                {inline(block.slice(3))}
              </h3>
            );
          }
          if (lines.every((line) => line.startsWith("- "))) {
            return (
              <ul key={index} className="flex list-disc flex-col gap-1.5 pl-5">
                {lines.map((line, item) => (
                  <li key={item}>{inline(line.slice(2))}</li>
                ))}
              </ul>
            );
          }
          return (
            <p key={index} className="whitespace-pre-line">
              {inline(block)}
            </p>
          );
        })}
    </div>
  );
}
