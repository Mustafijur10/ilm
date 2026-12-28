# ILM

Tutor marketplace: a Next.js website (`frontend/`) and a Laravel API (`backend/`).
The full build plan is in [PLAN.md](PLAN.md).

## What you need

- Node 20.9 or newer
- PHP 8.4 and Composer. XAMPP's own PHP 8.2 is too old for this project.
  Check with `php -v`; `php84.cmd` opens a terminal that uses 8.4
- XAMPP with **MySQL** started, and two databases: `ilm` and `ilm_test`

## First-time setup

```powershell
cd backend
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate

cd ../frontend
npm install
copy .env.example .env.local
```

## Run it

Start MySQL in the XAMPP Control Panel, then double-click `start.cmd`.
It opens the API and the website in two windows. Close them to stop.

Open http://localhost:3000. All three checks should say "Working".

## Tests

```powershell
cd backend
vendor/bin/pest

cd ../frontend
npm run lint
npm run build
npm run test:e2e
```

To preview the shared design parts, set `DESIGN_PREVIEW=1` in `frontend/.env.local`
and open `/en/design-system/admin` or `/en/design-system/account`.

The backend tests use `ilm_test` only. The browser test uses Microsoft Edge.
