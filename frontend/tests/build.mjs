// Builds into .next-e2e so a running site keeps its own files.
import { spawnSync } from "node:child_process";

const { status } = spawnSync("npm run build", {
  shell: true,
  stdio: "inherit",
  env: { ...process.env, NEXT_DIST_DIR: ".next-e2e" },
});
process.exit(status ?? 1);
