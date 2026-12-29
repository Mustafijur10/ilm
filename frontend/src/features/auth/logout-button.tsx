"use client";

import type { ComponentProps } from "react";
import { apiPost } from "@/lib/api-client";

export function LogoutButton({
  to,
  ...props
}: { to: string } & Omit<ComponentProps<"button">, "onClick" | "type">) {
  return (
    <button
      type="button"
      onClick={async () => {
        // A session that already ended is fine too; the next page shows the truth.
        await apiPost("/auth/logout").catch(() => {});
        window.location.assign(to);
      }}
      {...props}
    />
  );
}
