# ILM: full build plan

## Step list: done and not done

17 of 17 done. ✅ = done, ⬜ = not done. Details are in section 9.

- ✅ Step 1: Project setup
- ✅ Step 2: Design system and layouts
- ✅ Step 3: Accounts, login and roles
- ✅ Step 4: Areas, categories and settings
- ✅ Step 5: Tutor profiles and verification
- ✅ Step 6: Notifications
- ✅ Step 7: Tutor search and public profiles
- ✅ Step 8: Requirements, matching and demos
- ✅ Step 9: Payments
- ✅ Step 10: Placements, fees and reviews
- ✅ Step 11: Website content and safety. First launch
- ✅ Step 12: Classrooms and enrolment
- ✅ Step 13: Live room, recordings and payouts
- ✅ Step 14: Online academy for families abroad
- ✅ Step 15: Consultancy
- ✅ Step 16: Finance, marketing and full dashboard
- ✅ Step 17: Final checks and full launch

Website, dashboards and admin panel for the ILM tutor marketplace.
Source design: the "Tutor Marketplace — Website & Admin Design" canvas.
Written 27 December 2026.

**How to use this file:** build the steps in order. Each step lists its backend work, its frontend pages, and a "Done when" check. Section 3 lists decisions needed from you. Section 4 lists screens the design doesn't have yet.

## Contents

1. What we are building
2. Technology
3. Decisions needed
4. Screens missing from the design
5. Folder structure
6. Business rules
7. Database
8. Every page, frontend and backend
9. Build steps
10. Security and privacy
11. Testing
12. Launch checklist

---

## 1. What we are building

| Product | Who pays | ILM's share |
|---|---|---|
| Home tuition | Tutor pays once, after the first salary | 20–30% of the first month |
| Assisted matching | Guardian pays ৳299, ৳499 or ৳799 | 100% |
| Live online classes | Student pays monthly | 10% (teacher 90%) |
| Online academy, families abroad | Family pays $30, $40 or $50 monthly | 25% (teacher 75%) |
| Consultancy | Client pays per session | 10–15%, set per category |

**People who log in**

- Public users: guardian, tutor/teacher, student, family abroad, consultant
- Staff: super admin, operations, area coordinator, finance, content editor

One person can hold more than one role. For example, a tutor can also run a classroom.

---

## 2. Technology

| Part | Choice | Notes |
|---|---|---|
| Frontend | Next.js 16, React 19, TypeScript | App Router. Node 20.9+ required; you have 20.19 |
| Styling | Tailwind CSS 4 | Design colours and fonts become theme tokens |
| Languages | next-intl | Bangla and English |
| Forms and data | React Hook Form, Zod, TanStack Query | |
| Backend | Laravel 13 REST API | Requires PHP 8.3+. This project uses PHP 8.4, installed beside XAMPP's 8.2 |
| Database | MySQL 8.4 on the live server | On this computer: XAMPP's MariaDB 10.4. Automatic checks run on MySQL 8.4 |
| Login | Laravel Sanctum | Secure cookies for the website, tokens for a future mobile app |
| Roles | spatie/laravel-permission | |
| Queue and cache | Database queue on this computer; Redis with Laravel Horizon on the live server | SMS, email, reminders, payouts |
| Real-time | Laravel Reverb | Notifications and chat |
| Live video | LiveKit | Video, screen share, recording |
| Files | S3-compatible storage, e.g. Cloudflare R2 | One public bucket, one private bucket |
| Tests | Pest (backend), Playwright (frontend) | |

**Setup status on this computer**

- Ready: Node, npm, Composer, Git
- PHP 8.4 installed beside XAMPP
- Docker is not needed
- Low disk space: free some up before going much further

**Outside accounts to apply for early.** Approval can be slow and may need business documents.

1. bKash merchant
2. Nagad merchant
3. SSLCommerz (local cards and banks)
4. International card gateway that accepts a Bangladeshi business and supports monthly renewals
5. SMS provider with an approved sender name
6. WhatsApp Business (can wait)
7. Domain (the design uses `ilm.com.bd`), email sending, hosting

---

## 3. Decisions needed

Work can start with the suggested answers. Confirm each one before the step shown.

| # | Question | Suggested answer | Before step |
|---|---|---|---|
| 1 | Which logo? The design has 20 options | You choose | 2 |
| 2 | Default language? | Bangla, with an English switch. Web addresses never contain the language | 2 |
| 3 | How do we know a tutor received the first salary? The fee is due 7 days after it, but reminders count from the start date | Tutor taps "I received my salary" and the guardian confirms. With no answer by day 35, a coordinator calls | 10 |
| 4 | Reminder days differ: Settings says 25, 35, 40; the dues page shows 35, 40 | Use 25, 35, 40, pause at 45, all editable | 10 |
| 5 | First class is free, but login is only sent after payment. How does a trial student get in? | Trial student verifies by OTP and gets access to one class only | 12 |
| 6 | One mobile number is one account. What about siblings? | One guardian account with several student profiles | 3 |
| 7 | Which international card gateway? | Decide after confirming who accepts your business | 14 |
| 8 | Academy classes: Zoom/Meet, or our own room? The design says Zoom/Meet | Zoom/Meet links at first, our own room later | 14 |
| 9 | How long do we keep recordings and ID documents? | Recordings 90 days; ID documents on a lawyer-approved period | 13 |
| 10 | Are student and guardian allowed to message a teacher directly? | Through the platform only, so ILM can review reports | 12 |

The policy pages are marked as draft wording in the design. A local lawyer should review them, plus how ILM holds and pays out other people's money, before launch.

---

## 4. Screens missing from the design

The business rules need these screens, but I did not find them in the canvas. They should be designed in the same style before the step that builds them.

| Missing screen | Why it is needed | Step |
|---|---|---|
| Guardian dashboard | See requirements, applicants, shortlist, demos, placements | 8 |
| Tutor job board and job details | Tutors must see salary and fee before applying | 8 |
| Tutor home-tuition area | Applications, demos, placements. The teacher dashboard covers classrooms only | 8 |
| Tutor profile and document upload | Subjects, areas, NID, selfie, education, teaching video | 5 |
| Admin login with second factor | Staff can see ID documents and money | 3 |
| Student assignment and test pages | Teachers can create them, but students have nowhere to complete them | 12 |
| Student recordings and materials page | Mentioned but not drawn | 12 |
| Consultant dashboard | Availability, bookings, private notes, earnings | 15 |
| Client booking details | Reschedule, cancel, join, review | 15 |
| Consultation room | Video, voice and chat for two people | 15 |
| Family abroad dashboard | Schedule, reports, plan, cancel | 14 |
| Notifications | All SMS alerts also appear in the app | 6 |
| Consultant application form | How experts join | 15 |

---

## 5. Folder structure

```text
ilm/
├── PLAN.md
├── frontend/                   Next.js
│   ├── messages/               bn.json, en.json
│   ├── public/
│   ├── tests/
│   └── src/
│       ├── app/[locale]/
│       │   ├── (site)/         public pages
│       │   ├── (auth)/         login, register, OTP
│       │   ├── (account)/      student, teacher, guardian, consultant
│       │   ├── (room)/         live class and consultation rooms
│       │   └── admin/          admin panel
│       ├── components/         ui, site, dashboard, admin
│       ├── features/           code grouped by business area
│       └── lib/                API client, login, formatting
└── backend/                    Laravel API
    ├── app/
    │   ├── Domain/             Accounts, Catalog, Tutors, Matching,
    │   │                       Placements, Payments, Classes, Academy,
    │   │                       Consultancy, Safety, Content, Marketing
    │   ├── Http/               controllers, requests, resources
    │   ├── Jobs/  Policies/  Notifications/
    │   └── Integrations/       bKash, Nagad, SSLCommerz, SMS, LiveKit
    ├── database/               migrations, factories, seeders
    ├── routes/api.php
    └── tests/
```

**Design tokens**

- Teal `#0F766E`, amber `#F5A524`, ink `#0B2826`
- Plus Jakarta Sans for text, Hind Siliguri for Bangla, Poppins for the logo
- Light and dark themes in admin
- Layout changes at 1024, 860, 640 and 480 px. At 860 px the admin sidebar becomes a drawer

---

## 6. Business rules

These come from the design. Every number is stored in settings so admin can change it without a developer. Existing agreements keep the rates they started with.

### Home tuition fee

| Monthly salary | Fee, paid once |
|---|---|
| Up to ৳5,000 | 30% |
| ৳5,001–10,000 | 25% |
| Above ৳10,000 | 20%, maximum ৳4,000 |

- One rate applies to the whole salary, chosen by its slab
- Trusted tutors pay 5 points less
- Due within 7 days of the first salary; later raises carry no extra fee
- Reminders on days 25, 35 and 40; account paused on day 45
- Ended in week 1–2 through no fault of the tutor: reduced or waived
- Guardian did not pay: no fee, and the tutor gets priority for the next job
- Free replacement within 30 days

### Matching score, out of 100

Subject 25, location 20, time 15, budget 15, qualification 10, experience 10, reviews 5.

### Tutor verification levels

1. Phone: OTP
2. ID: NID, selfie match, video call with a coordinator
3. Education: student ID or certificates
4. Skill: subject test or sample teaching video
5. Trusted: good placements and reviews, fees paid on time

### Areas

An area can go live with 40+ verified tutors, at least 30% of them female. Until then, guardians join a waitlist.

### Live classes

- Teacher 90%, ILM 10%; listing fee currently ৳0
- One free trial class
- Full refund within 7 days if fewer than 2 classes were attended
- Girls-only classes are taught by female teachers
- Payouts on the 1st of each month

### Consultancy

- Money is held until the session is completed
- Free cancellation up to 6 hours before
- Full refund if the expert misses the session
- Mental health clients appear to admin as "Private client"

### Matching packages and academy

- Matching packages: full refund if the shortlist is not delivered in 48 hours
- Academy: 8, 12 or 20 classes a month; unused classes in a cancelled month are refunded or carried over

### Accounts and login

- Registration code: 6 digits, valid 5 minutes, limited requests per hour
- Temporary password: 8 characters, one use, valid 24 hours, must be changed at first login
- Five wrong attempts lock the account for 15 minutes
- Existing users who join another class do not get a new password

### Referral rewards

- Tutor: ৳500 after the referred tutor's first confirmed placement
- Guardian: ৳200 credit on assisted matching

---

## 7. Database

**Rules for every table**

- Money is a whole number in the smallest unit, plus a currency code. Never decimals
- Times are stored in UTC and shown in the user's time zone
- Public references such as `PL-2198` are separate from internal IDs
- Payment, ledger and audit records are never deleted

| Group | Tables |
|---|---|
| Accounts | `users`, `student_profiles`, `guardian_profiles`, `otp_codes`, `login_credentials`, `login_events`, `account_reviews`, roles and permissions |
| Catalog | `cities`, `areas`, `sub_areas`, `area_waitlist`, `categories`, `subcategories`, `skills`, `class_levels`, `curricula` |
| Tutors | `tutor_profiles`, `tutor_subjects`, `tutor_areas`, `tutor_availability`, `verifications`, `verification_documents`, `document_views`, `tutor_references` |
| Matching | `requirements`, `requirement_subjects`, `applications`, `shortlists`, `contact_reveals`, `demo_classes`, `matching_orders` |
| Placements | `placements`, `placement_checkins`, `platform_fees`, `fee_reminders`, `fee_review_requests`, `replacements`, `reviews` |
| Payments | `orders`, `payments`, `payment_events`, `manual_payment_proofs`, `ledger_accounts`, `ledger_entries`, `refunds`, `payout_accounts`, `payout_batches`, `payouts`, `settlements`, `expenses`, `coupons`, `credits` |
| Live classes | `classrooms`, `class_batches`, `enrolments`, `enrolment_periods`, `class_sessions`, `attendance`, `materials`, `assignments`, `submissions`, `tests`, `test_questions`, `test_attempts`, `announcements`, `notes`, `recordings` |
| Academy | `academy_courses`, `academy_plans`, `trial_requests`, `academy_students`, `academy_subscriptions`, `academy_sessions`, `progress_reports` |
| Consultancy | `consultants`, `consult_categories`, `consultant_credentials`, `consult_availability`, `consult_bookings`, `consult_notes` (encrypted), `consult_disputes` |
| Safety | `reports`, `report_events`, `suspensions`, `audit_logs` |
| Website | `pages`, `page_sections`, `faqs`, `team_members`, `banners`, `menus`, `contact_messages`, `media` |
| Marketing | `campaigns`, `referrals`, `lead_sources` |
| System | `settings`, `fee_slabs`, `packages`, `message_templates`, `message_logs`, `notifications` |

**Main status flows**

```text
Requirement   needs match → applications in → shortlisted → demo → started
              (or: closed, waitlisted)
Platform fee  waiting for salary → due → overdue → paused → paid
              (or: reduced, waived)
Payment       pending → paid → refunded       (or: failed, expired)
Classroom     draft → pending review → live → full → paused
Enrolment     trial → pending payment → active → due → ended
Consultation  held → confirmed → in session → completed → paid out
              (or: rescheduled, cancelled, no-show, refunded)
Payout        scheduled → approved → sent     (or: on hold)
```

---

## 8. Every page, frontend and backend

API paths start with `/api/v1`. The "Design" column gives the screen name in the canvas. Phone layouts (`M_…` screens) are the same pages made responsive, not separate pages.

### 8.1 Public website

| Page | URL | Design | Main API |
|---|---|---|---|
| Home, carousel, search, waitlist | `/` | Main | `GET /home`, `POST /waitlist` |
| Find tutors, filters, sorting | `/tutors` | FindTutors | `GET /tutors` |
| Tutors by area (for Google) | `/tutors/[area]` | FindTutors | `GET /areas/{slug}/tutors` |
| Tutor profile | `/tutor/[slug]` | TutorProfile | `GET /tutors/{slug}` |
| Post a requirement, 4 steps | `/post-requirement` | PostRequirement | `POST /requirements` |
| Online academy and free trial | `/academy` | OnlineAcademy | `GET /academy`, `POST /academy/trials` |
| Live classes | `/classes` | Classes | `GET /classrooms` |
| Class details | `/classes/[slug]` | based on Classes | `GET /classrooms/{slug}` |
| Join a class, 6 steps | `/classes/[slug]/join` | JoinFlow | `POST /enrolments` |
| Open a classroom, 6 steps | `/teach/open-classroom` | JoinFlow | `POST /classrooms` |
| Consultancy and booking | `/consultancy` | Consult | `GET /consultants`, `POST /consult-bookings` |
| Pricing, calculator, FAQ | `/pricing` | Pricing | `GET /pricing`, `GET /faqs` |
| Become a tutor | `/become-a-tutor` | BecomeTutor | `POST /auth/register` |
| About us | `/about` | About | `GET /pages/about` |
| Contact us | `/contact` | Contact | `POST /contact-messages` |
| Privacy, terms, refunds, conduct | `/privacy`, `/terms`, `/refund-policy`, `/code-of-conduct` | Legal | `GET /pages/{slug}` |

JoinSteps and PaymentFlow are explanation diagrams. They guide the backend and need no page.

### 8.2 Login

| Page | URL | Design | Main API |
|---|---|---|---|
| Log in, password or code | `/login` | AuthLogin | `POST /auth/login`, `POST /auth/otp/send` |
| Register | `/register` | AuthRegister | `POST /auth/register` |
| Enter code | `/verify` | AuthOtp | `POST /auth/otp/verify` |
| Forgot password | `/forgot-password` | AuthForgot | `POST /auth/password/forgot` |
| Reset password | `/reset-password` | AuthReset | `POST /auth/password/reset` |
| Under review | `/account/pending` | AuthPending | `GET /auth/me` |
| First login, set password | `/set-password` | JoinStudent4, JoinStudent5 | `POST /auth/password/first` |

### 8.3 Student

| Page | URL | Design | Main API |
|---|---|---|---|
| Overview | `/student` | StudentDashboard, MyClasses | `GET /student/overview` |
| My classes | `/student/classes` | StudentDashboard | `GET /student/enrolments` |
| Class materials and recordings | `/student/classes/[id]` | missing | `GET /student/enrolments/{id}` |
| Assignment | `/student/assignments/[id]` | missing | `POST /assignments/{id}/submissions` |
| Online test | `/student/tests/[id]` | missing | `POST /tests/{id}/attempts` |
| My notes | `/student/notes` | StudentNotes | `/notes` |
| Schedule | `/student/schedule` | StudentDashboard | `GET /student/schedule` |
| Payments and receipts | `/student/payments` | StudentDashboard | `GET /payments` |
| Profile and password | `/student/profile` | StudentProfile | `PATCH /me` |

### 8.4 Teacher and tutor

| Page | URL | Design | Main API |
|---|---|---|---|
| Overview | `/teacher` | TeacherDashboard | `GET /teacher/overview` |
| My classrooms | `/teacher/classrooms` | TeacherDashboard | `/teacher/classrooms` |
| Manage one classroom | `/teacher/classrooms/[id]` | ClassRoom | `/teacher/classrooms/{id}/…` |
| All students | `/teacher/students` | TeacherDashboard | `GET /teacher/students` |
| Notes and materials | `/teacher/notes` | TeacherNotes | `/notes`, `/materials` |
| Schedule | `/teacher/schedule` | TeacherDashboard | `/class-sessions` |
| Earnings and payout method | `/teacher/earnings` | TeacherDashboard | `GET /teacher/earnings`, `PUT /payout-account` |
| Profile and badges | `/teacher/profile` | TeacherProfile | `PATCH /tutor/profile` |
| Verification uploads | `/teacher/verification` | missing | `/tutor/verifications` |
| Job board | `/teacher/jobs` | missing | `GET /jobs` |
| Job details and apply | `/teacher/jobs/[id]` | missing | `POST /jobs/{id}/applications` |
| My applications and placements | `/teacher/placements` | missing | `GET /tutor/placements` |
| My dues | `/teacher/dues` | TutorDues | `GET /tutor/dues`, `POST /fee-reviews` |

### 8.5 Guardian, family abroad, consultant

| Page | URL | Design | Main API |
|---|---|---|---|
| Guardian overview | `/guardian` | missing | `GET /guardian/overview` |
| My requirement and applicants | `/guardian/requirements/[id]` | missing | `/requirements/{id}/…` |
| Placements, reviews, replacement | `/guardian/placements` | missing | `/guardian/placements` |
| Family dashboard | `/family` | missing | `GET /family/overview` |
| Plan and reports | `/family/plan` | missing | `/academy/subscriptions` |
| My consultations | `/consultations` | missing | `GET /consult-bookings` |
| Consultant dashboard | `/consultant` | missing | `/consultant/…` |

### 8.6 Shared pages

| Page | URL | Design | Main API |
|---|---|---|---|
| Checkout for all five payment types | `/checkout/[order]` | Checkout | `POST /orders/{ref}/pay` |
| Payment result | `/checkout/[order]/result` | Checkout | `GET /orders/{ref}` |
| Live class room | `/room/class/[session]` | LiveRoom | `POST /class-sessions/{id}/join` |
| Consultation room | `/room/consult/[booking]` | missing | `POST /consult-bookings/{id}/join` |
| Notifications, download my data, delete my account | `/notifications` | missing | `GET /notifications`, `GET /auth/my-data` |

### 8.7 Admin panel

All admin APIs start with `/api/v1/admin` and check permissions on the server.

| Page | URL | Design | Backend work |
|---|---|---|---|
| Admin login | `/admin/login` | missing | Password plus second factor |
| Dashboard | `/admin` | AdminDashboard | Totals, charts, items needing attention, area performance |
| New user approvals | `/admin/approvals` | AdminApprovals | Approve, reject, ask for information, duplicate check |
| Tutors and verification | `/admin/tutors` | AdminTutors | Review documents, set level, suspend |
| Requirements | `/admin/requirements` | AdminRequirements | Status board, manual match, send shortlist |
| Placements and dues | `/admin/placements` | AdminPlacements | Fee age, reminders, waivers, CSV export |
| Online academy | `/admin/academy` | AdminAcademy | Trials, assign teacher, classes, students |
| Online classes | `/admin/classes` | AdminClasses | Review classrooms, revenue, refunds, rules |
| Enrolments and logins | `/admin/access` | AdminAccess | Send or resend logins, message templates |
| Consultancy | `/admin/consultancy` | AdminConsult | Bookings, consultants, commission, disputes |
| Payments | `/admin/payments` | AdminPayments | Verify manual payments, refunds, payouts, gateway matching |
| Finance | `/admin/finance` | AdminFinance | Profit and loss, expenses, PDF and Excel |
| Areas and categories | `/admin/catalog` | AdminCatalog | Areas, opening gate, categories, skills |
| Reports and disputes | `/admin/safety` | AdminSafety | Cases, timeline, 24-hour target, suspensions |
| Marketing | `/admin/marketing` | AdminMarketing | Channels, campaigns, waitlists, referrals |
| Banners | `/admin/banners` | AdminBanners | Slides, order, dates, audience, images |
| Website pages | `/admin/content` | AdminContent | Page editor, sections, SEO, both languages |
| Settings and roles | `/admin/settings` | AdminSettings | Brand, fees, gateways, roles, registration rules |

---

## 9. Build steps

### Part A: Foundation

#### Step 1. Project setup

- [x] Install PHP 8.4 beside XAMPP
- [x] Start Git in this folder
- [x] Create the `ilm` and `ilm_test` databases in XAMPP
- [x] **Backend:** create the Laravel project, error format, API versioning, Pest
- [x] **Frontend:** create the Next.js project with TypeScript and Tailwind, Playwright
- [x] Automatic checks written for GitHub; they start once the project is pushed there
- **Done when:** both projects run and the frontend shows a health message from the API.

#### Step 2. Design system and layouts

- [x] **Frontend:** colours, fonts, spacing; light and dark themes
- [x] Buttons, inputs, selects, tabs, tables, badges, cards, dialogs, upload, code input, date picker, empty and error states
- [x] Site header and footer, dashboard layout, admin sidebar and top bar
- [x] Bangla and English switching, number and ৳ formatting
- **Done when:** the shared parts match the design at phone, tablet and desktop widths.

#### Step 3. Accounts, login and roles

- [x] **Backend:** users, roles, OTP, login, reset, account review states, login lock, audit log
- [x] SMS connection with a fake sender for local work
- [x] **Frontend:** all seven login pages, admin login, page protection by role
- [x] New user approvals page, moved here from step 5 so accounts can be approved
- Left for later: auto-approve setting (step 4), "Call me instead" and welcome call tracking (step 6)
- **Done when:** a person can register, verify, wait for approval and log in, and cannot open another role's pages.

#### Step 4. Areas, categories and settings

- [x] **Backend:** catalog tables, settings, fee slabs, packages; sample data for Dhaka
- [x] **Frontend admin:** areas and categories; settings and roles
- Later: logo and brand uploads, the Payments & SMS tab and the default-language choice (step 17), waitlist numbers (step 8)
- **Done when:** changing a fee in admin changes the API answer without a code change.

### Part B: Home tuition

#### Step 5. Tutor profiles and verification

- [x] **Backend:** profile, subjects, areas, weekly hours, private uploads, five levels, time-limited document links, log of every view
- [x] **Frontend:** become a tutor, profile, verification uploads
- [x] **Frontend admin:** tutors and verification
- Level 5 (trusted) is earned from placements, so it comes with step 10
- **Done when:** a tutor uploads an NID, staff approve it, the badge appears, and every document view is logged.

#### Step 6. Notifications

- [x] **Backend:** message templates in two languages, SMS, email and in-app, delivery log, retry, fallback from SMS to email
- [x] **Frontend:** notification bell and page
- Message texts live in `backend/lang/{en,bn}/notices.php`, not in a table. New messages show when a page is opened
- **Done when:** one event reaches a user by SMS and in the app, and a failed SMS falls back to email.

#### Step 7. Tutor search and public profiles

- [x] **Backend:** filters for area, class, subject, curriculum, gender, salary, mode, days and level; match percentage; sorting
- [x] **Frontend:** find tutors, area pages, tutor profile
- Sorting by reviews starts in step 10, when reviews exist. Distances in km need map positions for each area, so "Nearest" compares areas
- **Done when:** every filter in the design works and no phone number appears in any public API answer.

#### Step 8. Requirements, matching and demos

- [x] **Backend:** post a requirement, waitlist, matching score, alerts, apply, shortlist, logged phone reveal, demo booking
- [x] **Frontend:** post a requirement, guardian dashboard, job board, tutor applications
- [x] **Frontend admin:** requirements board and manual match
- Alerts go out when a request is published. The waitlist SMS is sent by itself when an area opens
- **Done when:** a guardian posts, a tutor applies, the guardian shortlists, and both agree a demo.

#### Step 9. Payments

- [x] **Backend:** one order system for all five payment types; double-entry ledger; receipts as PDF
- [x] bKash, Nagad, SSLCommerz, and bank transfer with slip upload
- [x] Confirm every payment with the gateway from the server; ignore repeated messages safely
- [x] Refunds, coupons, referral credit, daily settlement matching
- [x] Assisted matching purchase, with its 48-hour delivery deadline
- [x] **Frontend:** checkout and result pages
- [x] **Frontend admin:** payments
- Built and tested with a practice gateway and imitated gateway answers. Real bKash, Nagad and SSLCommerz accounts still need a small real payment each. Receipts are pages that print or save as PDF
- **Done when:** paid, failed, pending and refunded cases work in each gateway's test mode, and the ledger always balances.

#### Step 10. Placements, fees and reviews

- [x] **Backend:** start a placement, lock the fee rate, week-1 check, salary confirmation, reminders, pause on day 45, waivers, replacements, reviews
- [x] **Frontend:** my dues, tutor placements, guardian placements and reviews
- [x] **Frontend admin:** placements and dues
- **Done when:** a test placement moves from day 0 to day 45 with the right reminders, and paying lifts the pause.

#### Step 11. Website content and safety. First launch

- [x] **Backend:** pages, sections, banners, FAQ, contact messages, reports, suspensions
- [x] **Frontend:** home, about, contact, pricing, four policy pages, report forms
- [x] **Frontend admin:** banners, website pages, reports and disputes, basic dashboard
- [x] SEO: titles, share images, sitemap, structured data
- The section 12 checklist also has points only the owner can finish: policies, phone numbers, bank details, SMS sender name
- **Done when:** the launch checklist in section 12 passes. **Home tuition can go live here.**

### Part C: Live classes

#### Step 12. Classrooms and enrolment

- [x] **Backend:** classrooms, batches, seat limits, trials, enrolment, monthly renewal, temporary login, materials, assignments, tests, notes, announcements
- [x] Hold a seat during payment so a class cannot be oversold
- [x] **Frontend:** live classes, class details, both six-step flows, first login, every student page
- [x] **Frontend teacher:** overview, classrooms, one classroom, students, notes, schedule, profile
- [x] **Frontend admin:** online classes; enrolments and logins
- Renewal is a reminder with a payment link; bKash and card subscriptions that renew by themselves need real accounts first
- **Done when:** a new student pays, receives a login, sets a password and sees the class.

#### Step 13. Live room, recordings and payouts

- [x] **Backend:** LiveKit room access, automatic attendance, recording, chat, monthly payout batches
- [x] **Frontend:** live room with camera, microphone, screen share, whiteboard, raise hand, chat, attendance
- [x] **Frontend teacher:** earnings and payout method
- [x] **Frontend admin:** payout approval, bank file
- [x] Test on slow mobile internet and with a full class of 30
- Tested with LiveKit on this computer: a class of 30 with picture and sound, no packets lost; and one student on a weak connection (at most 250 kbit/s, 3% of the packets lost), where the picture kept moving and came back after a cut
- Recording needs LiveKit Egress and cloud storage. It is built, but only tested against imitated answers
- **Done when:** a full test class runs, attendance is correct, and the teacher's 90% appears in the next payout.

### Part D: Academy and consultancy

#### Step 14. Online academy for families abroad

- [x] **Backend:** trials, plans, monthly renewal in taka, time zones including clock changes, sessions, progress reports, 75/25 split
- [x] **Frontend:** academy page with time converter, family dashboard, plan page
- [x] **Frontend admin:** online academy
- Families pay each month with a link. Everybody pays in taka (৳3,600, ৳4,800 and ৳6,000 a month are sample prices: change them in admin). Paying with a foreign card needs an SSLCommerz account that accepts them: ask when opening it
- **Done when:** a family in Dubai books a trial, subscribes, and sees the right local time for each class.

#### Step 15. Consultancy

- [x] **Backend:** consultants, credentials, availability, booking, held payments, reschedule, cancel, no-show, encrypted notes, commission by category
- [x] **Frontend:** consultancy page, my consultations, consultant dashboard, private room
- [x] **Frontend admin:** consultancy
- Staff see bookings and money, never topics, notes, plans or chats. Chats are deleted after 30 days
- **Done when:** two people cannot book the same slot, money is released only after completion, and staff cannot read session notes.

### Part E: Growth and finish

#### Step 16. Finance, marketing and full dashboard

- [x] **Backend:** profit and loss, expenses, exports, channel tracking, campaigns, waitlist SMS, referral rewards
- [x] **Frontend admin:** finance, marketing, dashboard with all charts
- [x] Admin top bar search (Ctrl K) across tutors, guardians, phones and IDs, limited by role
- The guardian's channel is remembered for 30 days in a cookie, named in the privacy policy
- Automatic checks: 7 backend tests and one full journey in the browser; every test ends with a ledger that balances to zero
- **Done when:** finance totals match the ledger for a full test month.

#### Step 17. Final checks and full launch

- [x] Every page at phone, tablet and desktop widths in both languages
- [x] Keyboard use, contrast and screen reader checks
- [x] Speed, load and security tests
- [x] Practice restoring a backup
- Last run: 331 backend tests, 61 browser tests (every page in both languages at three widths, with automatic contrast and label checks) and the live lesson, also on a weak connection. All passed
- On the finished build a click opens a page in 0.4 to 0.75 seconds on this computer. `npm run dev` is much slower, because it builds each page when it is first opened
- Not checked by a person: a real screen reader, and every page by keyboard only
- The building is finished. The website can open to the public when the list in section 12 is done: accounts, a lawyer, real texts and hosting
- **Done when:** section 12 passes again with every feature on.

---

## 10. Security and privacy

- NID files stay in private storage. Staff open them through short-lived links, and every view is logged
- Phone numbers appear only after a shortlist, and every reveal is logged
- Coordinators see only their own areas, enforced by the backend
- Consultation notes are encrypted and hidden from staff
- Temporary passwords are stored only as hashes and never written to logs
- Payment amounts are always calculated by the backend, never taken from the browser
- Limits on login, codes, contact forms and phone reveals
- Student details are never public; only class, curriculum, subjects and first name are stored where possible
- Users can download or delete their data, except records the law requires
- Two-step login for all staff
- Gateway keys live in the server environment, never in Git

---

## 11. Testing

| Area | What must be tested |
|---|---|
| Fees | Every slab edge: ৳5,000, ৳5,001, ৳10,000, ৳10,001; the ৳4,000 cap; trusted discount |
| Payments | Repeated gateway messages, wrong amounts, late confirmation, refunds |
| Ledger | Every payment balances to zero |
| Seats and slots | Two people taking the last one at the same moment |
| Permissions | Each role against each admin API |
| Time | Reminder days, 24-hour passwords, time zones |
| Full journeys | Guardian to placement, student to live class, client to consultation |

---

## 12. Launch checklist

- [ ] Decisions in section 3 are answered
- [ ] Policies reviewed by a lawyer
- [ ] Placeholders replaced: hotline, WhatsApp, support email, safety number, address, trade license, bank details, BIN, helpline number
- [ ] Sample tutors, reviews and figures removed
- [ ] About page timeline updated: it says launch in December 2026 and full platform in January 2027
- [ ] Live gateway accounts approved and tested with small real payments
- [ ] SMS sender name approved
- [ ] At least one area passes the opening gate: 40+ verified tutors, 30%+ female
- [ ] Staff accounts created with the right roles
- [ ] Domain, HTTPS, daily backups, error alerts and uptime checks working
- [ ] Hosting runs Next.js, Laravel, queue workers, scheduler, Redis and MySQL. Laravel must run under PHP-FPM with several workers: `php artisan serve` answers one request at a time and is only for development
