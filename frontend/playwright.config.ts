import path from "node:path";
import { defineConfig } from "@playwright/test";

// The tests use their own build, ports, database and SMS file, so they never
// touch a site that is already running or its data.
const SITE = "http://localhost:3001";
const API = "http://127.0.0.1:8001";

// Another folder makes it possible to keep working on the backend while the tests run.
const BACKEND = path.resolve(process.env.E2E_BACKEND ?? "../backend");

const backend = {
  APP_ENV: "local",
  DB_DATABASE: "ilm_e2e",
  SITE_URL: SITE,
  SMS_LOG_FILE: "sms-e2e.log",
  SANCTUM_STATEFUL_DOMAINS: "localhost:3001",
  BCRYPT_ROUNDS: "4",
  // Allows the upload sizes that verification documents need.
  PHP_INI_SCAN_DIR: path.join(BACKEND, "php"),
};

// Uses the installed Edge browser, so no separate browser download is needed.
export default defineConfig({
  testDir: "./tests",
  timeout: 60_000,
  expect: { timeout: 10_000 },
  // PHP's development server answers one request at a time.
  workers: 2,
  use: { baseURL: SITE, channel: "msedge" },
  webServer: [
    {
      command:
        "php artisan migrate:fresh --seed --force && php artisan serve --port=8001 --no-reload",
      cwd: BACKEND,
      url: `${API}/api/v1/health`,
      timeout: 120_000,
      reuseExistingServer: false,
      env: backend,
    },
    {
      // Sends the SMS and emails. Needs no ready check: messages wait in the queue.
      command: "php artisan queue:work --sleep=1",
      cwd: BACKEND,
      env: backend,
    },
    {
      command: "npm run start -- --port 3001",
      url: SITE,
      reuseExistingServer: false,
      env: {
        NEXT_DIST_DIR: ".next-e2e",
        API_URL: API,
        SITE_URL: SITE,
        DESIGN_PREVIEW: "1",
      },
    },
  ],
});
