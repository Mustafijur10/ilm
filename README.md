# ILM

Tutor marketplace: a Next.js website (`frontend/`) and a Laravel API (`backend/`).
The full build plan is in [PLAN.md](PLAN.md).

## What you need

- Node 20.9 or newer
- PHP 8.4 and Composer. XAMPP's own PHP 8.2 is too old for this project.
  Check with `php -v`; `php84.cmd` opens a terminal that uses 8.4
- XAMPP with **MySQL** started, and three databases: `ilm`, `ilm_test` and `ilm_e2e`

## First-time setup

```powershell
cd backend
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan ilm:create-admin 01XXXXXXXXX "Your Name"

cd ../frontend
npm install
copy .env.example .env.local
```

## Run it

Start MySQL in the XAMPP Control Panel, then double-click `start.cmd`.
It opens the API and the website in two windows, and two minimised windows: one sends SMS
and email notices, the other runs the timed tasks (reminders, payouts, refunds that are due,
campaigns). Close them to stop.

Open http://localhost:3000. All three checks should say "Working".

**"Composer detected issues in your platform"** means the terminal is using XAMPP's
PHP 8.2. Close it and open a new terminal in VS Code, or double-click `php84.cmd`.

## Logging in on your computer

No real SMS is sent during development. Every message, including login codes,
is written to `backend/storage/logs/sms.log`; the newest is at the bottom.
Emails are written to `backend/storage/logs/laravel.log`. Notices (not login codes)
are only sent while the "ILM messages" window is open; the rest wait in the queue.

- `ilm:create-admin` prints a temporary password that works once, for 24 hours.
  Use it at http://localhost:3000/admin/login, then enter the code from `sms.log`.
- Run the same command again with the same number if a staff member forgets
  their password.
- New guardians, tutors and families register at `/register` and wait until staff
  approve them at `/admin/approvals`.

## Settings and verification

- Fees, company details, areas, subjects and staff roles are changed in the admin
  console (`/admin/settings`, `/admin/catalog`), not in code. The starting data comes
  from `backend/database/seeders/CatalogSeeder.php`; seeding again keeps your changes.
- Every area starts switched off. It can go live once it has enough verified tutors.
- NID and other documents are stored in `backend/storage/app/private`. Only staff can
  open them, and every view is logged.
- Start the site with `start.cmd`. It loads `backend/php/ilm.ini`, which makes the API
  faster and allows large uploads. A plain `php artisan serve` stops at 2 MB per file.

## Finding tutors

Visitors see a tutor at `/tutors` once the account is approved, the NID check is done, and
the tutor has a teaching mode and at least one subject. The rules are in
`backend/app/Domain/Tutors/TutorSearch.php`, and the match percentage in `MatchScore.php`.

## Payments, live video and other services

Everything works on your computer without any account:

- **Payments** use a practice page where you choose "Pay successfully" or "Fail". For real
  payments set `PAYMENTS_DRIVER=live` and the bKash, Nagad and SSLCommerz keys in `backend/.env`.
- **Live lessons and consultations** open without picture and sound. For video set
  `VIDEO_DRIVER=livekit` and the LiveKit keys. Recording also needs the `RECORDINGS_` keys of
  an S3-compatible storage.
- **SMS** need a provider: add a sender next to `backend/app/Integrations/Sms/LogSmsSender.php`.

Production refuses to start with the practice versions of payments and SMS.

## Money

Every payment, refund, payout and expense is booked in a ledger that always adds up to zero.
`/admin/finance` reads it directly. Corrections are new bookings; old ones are never changed.

## Backup and restore

The database and `backend/storage/app/private` (documents, slips, class files) belong together.
Keep `APP_KEY` from `backend/.env` in a safe place too: without it, encrypted data such as
consultation notes and payout accounts cannot be read.

```powershell
mysqldump -u root --single-transaction --routines --default-character-set=utf8mb4 --result-file=ilm.sql ilm
mysql -u root -e "create database ilm_restored character set utf8mb4 collate utf8mb4_unicode_ci"
cmd /c "mysql -u root --default-character-set=utf8mb4 ilm_restored < ilm.sql"
```

Restore into a new database first, point `DB_DATABASE` at it and look around before you replace anything.

## Tests

```powershell
cd backend
vendor/bin/pest

cd ../frontend
npm run lint
npm run test:e2e
```

To preview the shared design parts, set `DESIGN_PREVIEW=1` in `frontend/.env.local`
and open `/design-system/admin` or `/design-system/account`.

The backend tests use `ilm_test` only. The browser tests use
Microsoft Edge, the `ilm_e2e` database and ports 3001 and 8001, so they can run
while the site is open.
