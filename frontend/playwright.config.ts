import { defineConfig } from "@playwright/test";

// Uses the installed Edge browser, so no separate browser download is needed.
export default defineConfig({
  testDir: "./tests",
  use: { baseURL: "http://localhost:3000", channel: "msedge" },
  webServer: [
    {
      command: "php artisan serve --port=8000",
      cwd: "../backend",
      url: "http://127.0.0.1:8000/api/v1/health",
      reuseExistingServer: true,
    },
    {
      command: "npm run start",
      url: "http://localhost:3000",
      reuseExistingServer: true,
    },
  ],
});
