# TrustBridge – Project Brief for Claude Code

TrustBridge is a Final Year Project (UniKL, BIT Software Engineering): an escrow system for peer-to-peer
trading of high-value goods in Malaysia (cameras, laptops, watches). Buyer pays, Stripe holds the money,
and it is released to the seller only after the buyer confirms receipt or an admin resolves a dispute.

The full design (diagrams, tables, flows) is in `docs/DESIGN.md`. This file is the short version and
the working rules.

## Students working on this
Two students. They must understand every part of the code for their viva, so:
- Build in small steps. After each step, explain in plain words (Malay–English mix is fine) what was
  built, which files changed, and how to test it.
- Prefer simple, readable Laravel conventions over clever abstractions.
- Never commit secrets. `.env` stays out of Git.

## Repository layout
```
trustbridge/
  backend/      Laravel 11/12 (REST API + Filament admin panel)
  android/      Kotlin + Jetpack Compose app (built and run in Android Studio)
  docs/         DESIGN.md and other report material
```

## Stack
| Part | Tech |
| --- | --- |
| Android app (buyer + seller) | Kotlin, Jetpack Compose, Retrofit, Coil, CameraX, ML Kit Face Detection |
| Backend API | Laravel + Sanctum (bearer tokens) |
| Admin web | Filament (inside the same Laravel project, at `/admin`) |
| Database | MySQL |
| Files | Laravel private storage (`storage/app/private`), served only to owner and admins |
| Payment | Stripe **test mode / sandbox** only. Stripe Checkout into the platform account; Stripe holds the money; refunds via Stripe. Seller payout = admin bank transfer, recorded in the system (see note below) |

> **Payout note (changed in Step 5).** Stripe does not allow a Malaysian platform to create connected
> accounts that receive transfers (the platform would have to be loss-liable, which is blocked in MY).
> So there is no Stripe Connect / Transfer. Money is still collected and held by Stripe; on release the
> deal becomes COMPLETED with "seller payout pending", and an admin pays the seller's saved bank account
> and records the reference. Payment code sits behind `App\Contracts\PaymentGateway`, so Transfers can be
> added later if Stripe enables it.

## Core rules (do not break these)
1. **Roles are per deal.** A user is buyer in one deal and seller in another. Either party may create a
   deal and choose their role; the other party joins with a 6-character code and takes the open role.
2. **Verification required.** A user must be `verified` (and not `suspended`) to create, join or pay.
   Enforce in the backend, not only the app.
3. **Seller payout required.** Whoever is the seller (creating or joining as seller) must have bank
   details saved (`User::hasPayoutReady()`). The account number is stored encrypted.
4. **State machine in one place.** All deal status changes go through one service
   (e.g. `App\Services\DealStateMachine`) that checks the allowed transition, runs inside a DB
   transaction, and writes a `transaction_events` row (actor, from, to, note).
5. **Only the verified webhook marks a deal paid.** Returning from Stripe Checkout in the app never
   changes status. Check the webhook signature, amount, and that the event id is not already in
   `stripe_events`.
6. **The seller can never trigger a release.** Only buyer confirmation, an admin dispute decision, or the
   automatic release by the system after the inspection period ends with no dispute.
7. **Stripe calls that move money use idempotency keys** based on the deal id (`Deal::idempotencyKey()`).
8. **Never store card data.** Only Stripe ids (checkout session, payment intent, refund).

## Deal states
`PENDING_ACCEPTANCE → AWAITING_PAYMENT → PAYMENT_PENDING → FUNDS_HELD → SHIPPED → COMPLETED`
plus `DISPUTED`, `RETURN_REQUESTED`, `RETURN_SHIPPED`, `REFUNDED`, `CANCELLED`. Final: COMPLETED, REFUNDED, CANCELLED.
Money is held (`Deal::HELD_STATUSES`) in FUNDS_HELD, SHIPPED, DISPUTED, RETURN_REQUESTED, RETURN_SHIPPED.

| From | To | Trigger | Condition |
| --- | --- | --- | --- |
| (new) | PENDING_ACCEPTANCE | Buyer or seller creates deal | Creator verified, not suspended; if seller, payout ready |
| PENDING_ACCEPTANCE | AWAITING_PAYMENT | Other party joins with code and accepts | Joiner verified, not suspended, not creator; if seller, payout ready |
| PENDING_ACCEPTANCE, AWAITING_PAYMENT | CANCELLED | Buyer or seller | No payment made |
| AWAITING_PAYMENT | PAYMENT_PENDING | Buyer taps Pay | Checkout Session created |
| PAYMENT_PENDING | FUNDS_HELD | Webhook `checkout.session.completed` | Signature valid, amount matches, event not processed |
| PAYMENT_PENDING | AWAITING_PAYMENT | Webhook | Session expired or payment failed |
| FUNDS_HELD | SHIPPED | Seller marks shipped | Courier + tracking number + photo; optional serial no. / IMEI (`shipments.serial_number`) |
| FUNDS_HELD | REFUNDED | Seller cancels before shipping | Stripe refund succeeds |
| FUNDS_HELD | REFUNDED | System (`deals:process-deadlines`) | Not shipped within `dispatch_days` (5) of payment; Stripe refund succeeds |
| SHIPPED | COMPLETED | Buyer confirms received | Unboxing video uploaded first; seller payout becomes pending; admin records bank transfer |
| SHIPPED | COMPLETED | System (`deals:process-deadlines`) | inspection_days after shipped_at passed with no dispute |
| SHIPPED | DISPUTED | Buyer raises dispute | Within inspection_days of shipped_at; unboxing video uploaded first |
| DISPUTED | COMPLETED | Admin decides release | Seller payout becomes pending; admin records bank transfer |
| DISPUTED | REFUNDED | Admin decides refund | Stripe refund succeeds |
| DISPUTED | RETURN_REQUESTED | Admin decides "refund after return" | Money stays held; not allowed a second time after a return |
| RETURN_REQUESTED | RETURN_SHIPPED | Buyer sends the item back (`POST /deals/{id}/return`) | Courier + tracking + photo, within `return_days` (5) of the decision |
| RETURN_REQUESTED | COMPLETED | System (`deals:process-deadlines`) | Not sent back within `return_days`; seller payout becomes pending |
| RETURN_SHIPPED | REFUNDED | Seller confirms it came back, or system after `return_check_days` (3) | Stripe refund succeeds |
| RETURN_SHIPPED | DISPUTED | Seller reports a problem with the return | Within `return_check_days`; dispute reopens, admin decides refund or release |

## Database (MySQL, money as DECIMAL(10,2) MYR)
- **users**: id, name, email (unique), phone (always +60123456789, `App\Support\Phone`; shown +60 12-345 6789; app fields have a fixed +60 prefix), password, google_id (nullable, unique; wiped when anonymised), role (user/admin), admin_role (super/reviewer/finance), verification_status
  (unverified/pending/verified/rejected), account_status (active/flagged/suspended), payout_bank_name,
  payout_account_holder, payout_account_number (encrypted), avatar_path, location_area, location_updated_at, timestamps
- **verifications**: id, user_id, full_name, ic_number (encrypted, `encrypted` cast), ic_number_hash (HMAC-SHA256 of the 12 digits, for search),
  ic_photo_number (encrypted: number ML Kit read on the phone from the IC front photo), ic_photo_check (match/mismatch/unreadable, decided by the server),
  ic_photo_problem (blurry/dark/glare/not_found), ic_front_path, ic_back_path, face_video_path,
  liveness_challenge, status (pending/approved/rejected), reject_reason, reviewed_by, reviewed_at, timestamps
- **deals**: id, code (unique, 6 chars), creator_id, seller_id (nullable), buyer_id (nullable), title,
  description, category, item_condition, price, inspection_days, status, stripe_checkout_session_id,
  stripe_payment_intent_id, stripe_refund_id, accepted_at, paid_at, shipped_at, completed_at,
  seller_paid_at, seller_payout_reference, seller_paid_by, timestamps
- **deal_photos**: id, deal_id, path
- **shipments**: id, deal_id (unique), courier, tracking_number, serial_number (nullable, serial no. / IMEI), proof_photo_path,
  unboxing_video_path + unboxing_uploaded_at (buyer's compulsory unboxing video, see below), shipped_at
- **disputes**: id, deal_id (unique), raised_by, reason, description, seller_response, status
  (open/resolved), decision (refund/release/refund_after_return), decision_reason, decided_by, decided_at,
  return_courier, return_tracking_number, return_proof_photo_path, return_shipped_at, return_problem, return_problem_at,
  return_reminder_sent_at, return_check_reminder_sent_at
- **detail_requests** (deal_id, requester_id, subject_id, stage 1|2, reason, police_report_number/path, status, admin_note, decided_by, decided_at,
  expires_at): a party of a PAID deal asks the admin for the other party's details (`DetailRequestService`). Stage 1 = full name as on the
  verified IC + phone (gate `release-contact-details`: admin, reviewer); stage 2 = IC number + IC front photo, only after stage 1 and with a police
  report (gate `disclose-to-authorities`: admin), logged as `disclosed_to_user`. Shown 30 days; the other party is told; bank never released
- **deal_messages** (deal_id, user_id null = system line, body, photo_path), **deal_chat_reads** (deal_id, user_id, last_read_id),
  **deal_agreements** (deal_id, proposed_by, outcome refund/release/refund_after_return, note, status pending/accepted/declined/withdrawn):
  chat between buyer and seller (`DealChatService`; open once both joined, read-only after a final state, 30/min, push only, no inbox row);
  an accepted agreement shows "Both parties agreed" to the admin and pre-fills the reason, the admin still decides
- **police_reports**: id, dispute_id, user_id, kind (report/result), report_number, file_path, note; disputes also has police_hold_at,
  police_hold_note, police_reminder_sent_at ("Hold for police report": money stays held, deal stays DISPUTED, reminders every 14 days)
- **evidence_requests**: id, dispute_id, party (buyer/seller), question, requested_by (admin), answer, answered_at
  ("Ask for more evidence"; answer photos are dispute_evidence rows)
- **dispute_evidence**: id, dispute_id, user_id, path
- **transaction_events**: id, deal_id, actor_id (null = system/Stripe), from_status, to_status, note, created_at
- **stripe_events**: id, stripe_event_id (unique), type, processed_at
- **moderation_actions**: id, user_id, admin_id, action (flag/unflag/suspend/unsuspend), reason,
  dispute_id (nullable), created_at
- **device_tokens**: id, user_id, token (unique, Firebase), platform, timestamps
- **inbox_messages**: id, user_id (cascade delete), title, body, deal_id (nullable, no FK), screen (nullable), read_at (nullable), timestamps; written by `Notifier` before the push is sent, wiped when a user is anonymised
- **user_reports**: id, reporter_id, reported_user_id, deal_id, reason, description, status (open/resolved),
  outcome (no_action/flagged/suspended), admin_note, resolved_by, resolved_at; **user_report_photos**: report_id, path
- deals also has ship_reminder_sent_at / inspection_reminder_sent_at (24-hour reminder sent once)
- **account_deletions**: id, former_user_id (no FK), method (removed/anonymised), reason, deals_kept, deals_cancelled, admin_id, timestamps;
  users also has account_deleted_at (set when anonymised)
- **ic_access_logs**: id, admin_id, subject_user_id (no FK, log outlives the user), verification_id, action (viewed_user_identity /
  viewed_verification / opened_ic_front / opened_ic_back / opened_face_video), ip_address, created_at. Written by `IcAccessLogger`;
  same admin + same thing within 5 minutes counts once.
- **authority_requests**: id, subject_user_id (no FK), deal_id, agency (pdrm/pdrm_ccid/mcmc/court/other), report_number, request_reference,
  officer_name, officer_id, received_on, notes, admin_id, export_count, last_exported_at, timestamps. Every export also writes
  ic_access_logs action `disclosed_to_authority` (no de-duplication).
- **reviews**: id, deal_id, reviewer_id, reviewee_id, rating (1-5), comment, timestamps; unique (deal_id, reviewer_id).
  Allowed once per party after COMPLETED or REFUNDED; the average shows next to the Verified badge.

## API (`/api`, JSON, Sanctum token except register, login, webhook)
| Method | Endpoint | Who |
| --- | --- | --- |
| POST | /register, /login | Anyone |
| POST | /auth/google (`id_token` from the app's Google sheet; links by Google-verified email; new account -> `needs_phone: true`, app asks for the phone next) | Anyone |
| POST | /forgot-password (email: 6-digit code emailed) · /reset-password (email, code, password, password_confirmation) | Anyone |
| POST | /logout · GET /me | User |
| POST, GET | /verification (IC front, IC back, face video, multipart) | User |
| GET, PUT | /payout (seller bank details; account number returned masked) | Verified user |
| GET, POST | /deals (list mine / create with photos + creator role) | User / verified user |
| GET | /deals/{id} | Party of the deal |
| GET | /deals/code/{code} | Verified user |
| POST | /deals/{id}/accept · /cancel · /pay · /ship · /confirm · /dispute | Per state table |
| POST | /deals/{id}/unboxing (video, mp4/mov/3gp, max 60 MB) | Buyer, SHIPPED, within inspection_days, once |
| POST | /disputes/{id}/respond | Seller |
| POST | /deals/{id}/return (courier, tracking_number, proof_photo) | Buyer, RETURN_REQUESTED |
| POST | /deals/{id}/return/received · /deals/{id}/return/problem (description, evidence[]) | Seller, RETURN_SHIPPED |
| POST | /evidence-requests/{id}/answer (answer, evidence[]) | The party the admin asked, dispute open |
| GET, POST | /deals/{id}/messages (?after=ID; body and/or photo) · POST /deals/{id}/messages/read | Buyer or seller, both joined |
| POST | /deals/{id}/agreements (outcome, note) · /agreements/{id}/accept · decline · withdraw | Buyer or seller, dispute open |
| GET, POST | /deals/{id}/detail-requests (stage, reason; stage 2 + police_report_number, police_report) | Buyer or seller of a paid deal |
| POST | /disputes/{id}/police (kind report/result, report_number, file jpg/png/pdf, note) | Buyer or seller, dispute on police hold |
| POST | /deals/{id}/review (rating 1-5, comment) | Party, after COMPLETED / REFUNDED, once |
| POST, DELETE | /devices (Firebase token for push notifications) | User |
| GET, POST | /notifications (latest 50 + unread_count) · /notifications/read (mark all read) | User |
| GET | /me/summary (counts + money held / waiting / paid out + unread_notifications) | User |
| PUT | /me (phone; name only while NOT verified) · /me/password (logs out other devices) | User |
| POST, DELETE | /me/avatar (profile photo, served by signed link) | User |
| PUT, DELETE | /me/location (`latitude`, `longitude` from GPS -> server saves only "Kajang, Selangor"; coordinates not stored) | User |
| GET | /users/{id}/profile (public trust profile: rating, reviews, history) | Users who share a deal with them, or preview their open deal |
| POST | /users/{id}/report (reason, description, photos[] up to 3) | Same people as above; one open report per pair |
| GET | /files/receipts/{deal} (PDF receipt, signed link given as `receipt_url`, COMPLETED / REFUNDED only) | Parties, admin |
| GET | /files/report-packs/{deal}/{user} ("police report pack" PDF, signed per user as `report_pack_url`; disputed or refunded deals; no IC / phone / email / bank of the other party) | Parties |
| POST | /stripe/webhook | Stripe (signature checked) |
| GET (web) | / (public home page) · /download (demo APK) · /join/{code} (share link page, no deal details) · /.well-known/assetlinks.json (App Links) | Anyone |
| GET, POST (web) | /app/... web app for buyers and sellers (see "Web app" below): login, register, forgot password, location, deals and every deal step, chat, profile, bank details, notifications. `/app/login` is the ONE sign in page: staff land in `/admin` | Users; staff are sent to /admin |

Admin actions (approve/reject verification, refund/release dispute, record seller payout, flag/suspend
user) live in Filament, not in the public API.

## Admin roles (least privilege)
Staff = users with `role = admin`, plus `admin_role`: **Admin** (stored as `super`; everything, changes other staff roles),
**reviewer** (verifications incl. IC files, reports, flag/suspend; no money), **finance** (seller payouts,
dispute refund/release; no IC files, no moderation). Permissions are Gates in `AppServiceProvider`
(`review-verifications`, `resolve-reports`, `moderate-users`, `move-money`, `manage-admins`, `delete-users`, `release-contact-details`, `disclose-to-authorities`), checked by Filament
AND again inside the services. Private files in the admin panel follow the same roles (`PrivateFileController::DEAL_FILE_GATES`):
return parcel, police-hold reports and chat photos need `move-money`, a stage-2 details request police report `disclose-to-authorities`,
user-report photos `resolve-reports`, the rest any staff; `DealResource::fileUrl()` hides links a role may not open. New staff: `php artisan admin:create email "Name" --role=reviewer`.

## Admin (Filament) pages
Dashboard (built around "what is waiting for me"): `NeedsAction` work queue "Waiting on you" (verifications, disputes, payouts, reports,
flagged users; count + how long the oldest has waited; longest wait first, only that row has a filled button; each role sees only what it can act on)
next to `MoneyPath` "Where the money is" (the escrow path: not paid -> held by Stripe (ship / buyer / disputed, in teal) -> payout to send -> paid,
plus refunded; real counts + RM, each stage opens its Transactions tab; the reviewer gets "Where users are" instead, no money) · Verifications (view IC images, play face video, approve / reject with reason) · Transactions (tabs by where the money is: Money held · Waiting to ship · Waiting for buyer · Disputed · Payout to send ·
Not paid yet · Finished, each with a count; columns "Waiting for" + "Deadline" from `DealResource::moneyStep()` (auto-refund /
auto-release countdown, or how long a dispute / payout has waited); dashboard "Pay" opens `?tab=payout`; filter by show parties, Stripe ids, status history, "record seller payout" with bank reference) · Disputes (both sides' evidence, serial no. / IMEI, refund, release or "refund after return"
with reason, optional flag/suspend; "Ask for more evidence" sends a question to the buyer and/or seller, answers shown on the page;
"Item sent back" section with the return parcel and any seller problem; Transactions has an "Item returning" tab) · Users (tabs: overview + money totals, Identity (IC number, IC photos, face video, all submissions; admin/reviewer
only), bank details (full number for admin/finance, masked for reviewer), deals, reports, reviews, moderation history,
logins & devices; search by IC number for admin/reviewer; **Delete user** (admin only, `UserDeletionService`: no deals ->
removed; has deals -> personal data wiped, deals kept as "Deleted user #id" (inbox texts rewritten too), open no-money deals cancelled; blocked while a
deal holds money or seller payout is pending); flag/suspend/unflag/unsuspend with reason). The dashboard also has two charts:
deals per week (created vs completed) and deal outcomes. Reject IC and dispute refund/release have "Quick reasons" (`app/Support/ReasonTemplates.php`): pick one or more, the reason
text is filled in and stays editable; only the final text is saved. Look: `resources/views/filament/theme.blade.php` (plain CSS, no npm build; same "bank back office" look as the public website: navy #0B1F4B top bar
with the white shield logo (`partials/wordmark-mark.blade.php`, shared with the website), one plain near-white page with NO cards (each section = its heading on a 2px navy rule, content on hairlines, space between sections; only modals and dropdowns have boxes), lists and tables
open on a 2px navy rule then hairlines, underline tabs, flat 4px badges with words ("Funds held", `DealResource::statusLabel()`), no gradients or glow,
shadow only on modals/dropdowns; staff sign in on the ONE sign in page `/app/login` (`/admin/login` = `App\Filament\Pages\Auth\Login`, which only redirects there);
menu grouped Work queue / Money / People / Records (`$navigationGroup`); teal = "money is safe" only on the held part of the money path;
font IBM Plex Sans (`->font()` in AdminPanelProvider), amounts as small "RM" + tabular figures (`filament/partials/money.blade.php`); dark mode) + logo `filament/brand.blade.php`. **Colour per staff role** (`App\Filament\Support\RoleTheme`): Admin = navy #1B3570, Reviewer = violet, Finance = green (one accent: primary buttons, links, current menu item, logo tag; filled primary buttons are set by hand in the theme because Filament picks a pale shade for navy); the dashboard path follows the role's job (reviewer: users, no money; admin / finance: money). Looks only; permissions stay in the Gates. Menu = slim icon bar (`sidebarCollapsibleOnDesktop`, closed by default, counts on the icons, names as tooltips);
the ☰ button opens the full menu and the choice is remembered in the browser. Every list/detail page has a header line with pills and a numbers strip
(`getSubheading()` in each page, built with `App\Filament\Support\Hero`). Authority requests (admin only: from a user's page "Authority request" records the official police / court request, then
downloads the disclosure PDF with IC, bank, deals, reports, moderation; `AuthorityDisclosureService`; list page has "Download again").
IC access log (admin only, read-only: who opened whose IC number / photos / video). IC numbers are masked
(`******-**-5678`) in the Users and Verifications lists; search needs the full IC (matched by hash); the review page warns when the
same IC is on another account. Reports (user reports: resolve with no action / flag /
suspend, reporter is notified). Transactions has "Download receipt" for finished deals.

## Out of scope (do not build unless asked)
Partial refunds, email notifications (except the forgot-password code), live money, automatic IC checks against government
records. (Auto-release, the seller dispatch deadline and push notifications were added after the build order.)

## Build order (backend first)
1. Laravel project in `backend/`, MySQL connection, all migrations + models + relationships, seeders
   (1 admin, 2 verified test users, 1 unverified user).
2. Sanctum auth endpoints + `EnsureVerified` / `EnsureNotSuspended` middleware.
3. Verification upload API + Filament Verifications page.
4. Deals: create, preview by code, accept, cancel, with `DealStateMachine` + `transaction_events`.
5. Stripe: seller bank details, Checkout + webhook (Stripe CLI locally), confirm → payout pending, refunds.
6. Ship, dispute, respond; Filament Disputes + Transactions pages.
7. Moderation (flag/suspend) + Filament Users page + dashboard widgets.
8. Feature tests for every state transition and for "seller cannot release" / "duplicate webhook ignored".
   Done: see `docs/TESTING.md` (rule → test and transition → test maps). Run with `cd backend && php artisan test`.
Then the Android app, screen by screen, against the working API.

## Environment
- Stripe keys go in `backend/.env`: `STRIPE_KEY=pk_test_...`, `STRIPE_SECRET=sk_test_...`,
  `STRIPE_WEBHOOK_SECRET=whsec_...` (from `stripe listen` locally).
- Run the backend with `composer serve` (loads `php-dev/uploads.ini` for bigger uploads).
- Android app (`android/`, see `android/README.md`): AGP 9.4.0 (max for the installed Android Studio), Kotlin 2.4, compileSdk/targetSdk 37, minSdk 26.
  Backend URL is `api.baseUrl` in `android/local.properties` (emulator: `http://10.0.2.2:8000/api/`).
  Android 17 needs the runtime permission `ACCESS_LOCAL_NETWORK` to reach a local dev server;
  `LocalNetworkGate.kt` asks for it only when the URL is a local address.
- Face video for verification is **15 seconds** (3 random challenges, 5 s each), recorded in-app with
  CameraX at 480p, checked on the phone by ML Kit (`LivenessChecker.kt`, unit-tested). The emulator's
  front camera has no face, so debug builds offer "Use anyway (test build only)"; release builds do not.
- Deadlines: `php artisan deals:process-deadlines` (refund after return: release if not sent back in `TRUSTBRIDGE_RETURN_DAYS` (5),
  refund if the seller does not check in `TRUSTBRIDGE_RETURN_CHECK_DAYS` (3), with 24-hour reminders; auto-refund if not shipped in `TRUSTBRIDGE_DISPATCH_DAYS`,
  auto-release after the inspection period) is scheduled every 15 minutes. Locally run `php artisan schedule:work`
  in its own terminal; on the server add the usual cron line `* * * * * php artisan schedule:run`.
- Push notifications (Firebase Cloud Messaging): every message text is in `app/Listeners/SendPushNotifications.php`,
  fired after commit by `DealStatusChanged` (from `DealStateMachine`) and three other events. Needs
  `backend/storage/app/firebase-service-account.json` (not in Git) and `android/app/google-services.json`;
  without them the backend only logs notifications and the app skips Firebase.
- **Public demo** (Cloudflare Tunnel `trustbridge`, config `~/.cloudflared/trustbridge.yml`):
  `https://trustbridge.motoride.site` -> this Mac. Stop `composer serve`, then `cd backend && ./demo-start.sh`
  (backend with `.env.demo` = debug off, scheduler, tunnel, keeps the Mac awake; Ctrl+C stops all).
  Stripe sends webhooks to a test-mode endpoint for that URL (secret in `.env.demo`), so `stripe listen` is not
  needed in demo mode. `api.motoride.site` belongs to another project: do not change it.
  Demo APK: `cd android && ./gradlew assembleDebug -PapiBaseUrl=https://trustbridge.motoride.site/api/`.
- Test the app endpoints without the Android app: import `docs/TrustBridge-API.postman_collection.json`
  into Postman (logs in the seeded users and walks a deal through every step).
- Forward webhooks locally (the CLI now requires `--events`):
  `stripe listen --events checkout.session.completed,checkout.session.async_payment_succeeded,checkout.session.expired,checkout.session.async_payment_failed --forward-to localhost:8000/api/stripe/webhook`
- **Share link / QR:** every deal has `share_url` (`https://<server>/join/ABC123`). Deal Created shows it as a QR code;
  Join deal has "Scan QR code" (Google code scanner, Play services). The link opens the app directly when
  `/.well-known/assetlinks.json` lists the APK's signing key (`ANDROID_CERT_SHA256` in `.env` / `.env.demo`, debug key
  now); otherwise the web page has an "Open in TrustBridge" button (`trustbridge://join/CODE`). The app's link host
  comes from `api.baseUrl`. Logged-out users are sent to Join deal right after login.
- **App look** (flat, no gradients): IBM Plex Sans is bundled in `res/font`; cards are flat with a 1dp outline; teal is used only for money held by Stripe and for "verified"; Login has one flat banner above the form (`ui/auth/LoginBanner.kt`, HorizontalPager) that slides every 4 s through four real trust points, each over a real photo with a flat dark layer (`res/drawable-nodpi/banner_*.webp`, free Unsplash photos without brand logos, credits in `android/README.md`), no invented figures. Log out (Profile and the Location needed screen) asks first (`ui/components/ConfirmLogout.kt`); Home and Profile show the money path (held / waiting / paid out); each screen has one filled button (the next step), the rest are outlined or text. Shared components are in `ui/components/Brand.kt` and `ui/components/Money.kt`; dark-aware colour helpers (`tealText()`, `successColor()`, `warningColor()`, `dangerColor()`) are in `ui/theme/Theme.kt`.
- App home shows "Needs your action" (`ActionItems.kt`, from `available_actions`); Deal Detail shows a step tracker and
  countdown (`DealProgress.kt`). Android unit tests: `cd android && ./gradlew testDebugUnitTest`.
- **Notifications inbox + explainer:** the bell on Home opens the Notifications screen. Every server notification is saved in `inbox_messages` by `Notifier` (before the push is sent); opening the inbox marks all read, and tapping a message opens its deal. `HowItWorksScreen` ("How TrustBridge works") is shown once per phone after the first login, using the `intro_seen` DataStore flag, and can be reopened from Profile.
- **Location = GPS, town + state only, MANDATORY.** The user cannot type it. `LocationGate.kt` detects it IN THE BACKGROUND after login
  (no "Detecting" screen; the app stays usable): every app start (new session), after logout, and when the app returns after 60 min.
  Only if detection FAILS does it cover the whole app until it succeeds. It needs
  PRECISE permission (with "Approximate" Android never uses the GPS chip); no permission / GPS off / fake GPS -> Try again / Open Settings /
  Log out. The server enforces it too: create or join a deal needs a location detected in the last
  `TRUSTBRIDGE_LOCATION_MAX_AGE_MINUTES` (120), else 403 `LOCATION_REQUIRED` (`User::hasFreshLocation()`, `DealService`).
  `AreaLocator.kt` reads the GPS chip (fallback fused), refuses fake-GPS (mock) positions, and sends the coordinates ONCE to
  `PUT /me/location`. The server (`App\Services\AreaResolver`) finds the state (point-in-polygon) and the nearest town of
  10,000+ people within 30 km, from `resources/geo/malaysia-areas.json` (GeoNames + geoBoundaries, CC BY, offline), and saves
  only "Kajang, Selangor" + `location_updated_at`. Coordinates are never stored or logged; outside Malaysia -> 422. Rate limit: 10 SAVED updates/hour (controller) + 30 attempts/hour (route), so failed tries (e.g. an emulator at its default US
  location) do not use up the 10; debug builds add an emulator tip to "not in Malaysia". On 429 the app carries on if
  the server's saved location is under 60 min old, else shows "Too many location checks" (`LocationSession.serverLocationStillFresh`).
  Shown under each party's name on deals as "Kajang, Selangor · GPS, detected 2 days ago", on the trust profile and in admin.
  Emulator: choose "Precise", and feed GPS while the app waits (geo fix sends one point only):
  `for i in $(seq 30); do adb emu geo fix 101.7909 2.9927; sleep 1; done` (Kajang).
- **IC encryption:** decrypting needs `APP_KEY`. Losing or changing it makes IC numbers and bank account numbers unreadable,
  so keep a safe copy of `.env` (never in Git).
- **Fingerprint before money actions** (`ui/security/MoneyGuard.kt`, androidx.biometric): Pay, "Yes, release payment" and
  "Save bank account" ask for fingerprint / face or the phone PIN. No screen lock -> "Protect your money" dialog
  (Open Settings / Continue anyway). `MainActivity` is a `FragmentActivity` because BiometricPrompt needs it. Phone-side extra
  layer only; the server still checks everything. Emulator: set a PIN in Settings > Security, add a fingerprint, then
  `adb -e emu finger touch 1` when the prompt shows.
- **Forgot password** (`PasswordResetService`): 6-digit code by email, only its hash stored in `password_reset_tokens`
  (+ `attempts`); 15-minute expiry, single use, 5 wrong codes kills it, one new code per minute, same answer for unknown
  emails; success logs the user out on every phone. With `MAIL_MAILER=log` + `MAIL_LOG_CHANNEL=mail` the email is written to
  `storage/logs/mail.log` (works in demo mode too). Real emails now go through **Brevo SMTP** (`smtp-relay.brevo.com:587`, sender `noreply@trustbridge.motoride.site`;
  domain authenticated with TXT brevo-code + 2 DKIM CNAMEs, "DNS only", under `trustbridge` in Cloudflare; Brevo IP blocking is
  off). Login + SMTP key live only in `.env` / `.env.demo`. **After changing `.env` / `.env.demo`, restart `composer serve` /
  `./demo-start.sh`**: `artisan serve` reads the env once at start, so changed values are not picked up until restart.
- **Database viewer:** phpMyAdmin (`brew install phpmyadmin`, config `/opt/homebrew/etc/phpmyadmin.config.inc.php`, host 127.0.0.1,
  root without password). Start with `cd backend && ./phpmyadmin-start.sh`, open http://127.0.0.1:8080 (this Mac only).
  Do not install XAMPP: its own MySQL would clash with the Homebrew MySQL on port 3306 and hold none of the data.
- **Sign in with Google** (`AuthController::google`, `GoogleIdTokenVerifier` with firebase/php-jwt: Google's public keys cached 1 h, checks signature, expiry, issuer, audience; `GoogleIdTokenVerifierTest` signs real test tokens, `GoogleLoginTest` fakes Google): server needs
  `GOOGLE_CLIENT_ID` (Firebase > Authentication > Google > Web client ID) in `.env` / `.env.demo`; the app needs the same ID as
  `google.webClientId` in `android/local.properties` (or `-PgoogleWebClientId=`), else the button is hidden. The debug key's SHA-1
  must be added to the Firebase Android app. New Google accounts get the Add phone screen (`AddPhoneScreen.kt`) before Home. **Web:** the sign in and register pages show Google's own "Continue with Google" button (Google Identity Services, `app/auth/google.blade.php`, only when `GOOGLE_CLIENT_ID` is set); the ID token is posted with the CSRF token to `POST /app/auth/google` and checked by the same verifier; finding / linking / creating the account is shared with the API in `App\Services\Auth\GoogleAccounts`. A web account without a phone is sent to `/app/phone` first (`EnsureWebUser`). The web client ID must list `http://localhost:8000` and `https://trustbridge.motoride.site` under Authorised JavaScript origins in Google Cloud.
- **IC photo check** (`ui/verify/IcPhotoCheck.kt` + `IcTextReader.kt`, ML Kit text recognition bundled in the app, offline): after the IC front
  photo the app finds the MyKad number (fixes O/0, I/1, S/5 look-alikes, needs a real YYMMDD date) and compares it with the typed number.
  Mismatch blocks Submit; unreadable shows why (dark / glare / blurry from simple pixel checks, else not found) with Retake, but Submit is
  still allowed. The server re-compares and the Verifications page shows the result as a hint; the reviewer still decides.
- **Unboxing video (compulsory)** (`DealService::uploadUnboxingVideo`, `ui/deals/UnboxingVideoScreen.kt`): once SHIPPED, the buyer must
  record the parcel being opened IN THE APP (back camera, no gallery, no sound, up to 5 minutes, 480p at 1 Mbit/s ≈ 40 MB) before
  Confirm or Report a problem (the screen keeps its orientation, a recording cut short by leaving the app is kept, Back asks before discarding); `DisputeService::raise` and `PaymentService::releaseToSeller` (buyer, during the inspection period) refuse
  with `UNBOXING_VIDEO_REQUIRED`. `available_actions` = `record_unboxing` until then. Status stays SHIPPED; the upload is a SHIPPED -> SHIPPED
  timeline line written by `DealStateMachine::record()` (locks and re-checks the deal, so an upload racing the auto-release is refused) and
  the seller is notified. The buyer's Confirm and the auto-release both require the LOCKED deal to still be SHIPPED (DISPUTED -> COMPLETED is legal only for admin decisions). No video = no dispute: after the inspection period the buyer may Confirm without it (same as the auto-release,
  which still runs), and admin decisions never need it. The buyer always sees the video; the seller only once a dispute exists; admins on the Dispute and
  Transaction pages (`admin/private/unboxing-videos/{shipment}`).
- **Public website** (`SiteController`, `layouts/site.blade.php`, `site/home.blade.php`, CSS in `public/site/`: `tokens.css` colours and sizes,
  `base.css` shared rules, `site.css` the page; plain CSS, no npm build): home page explaining the escrow (day counts read from `config/trustbridge.php`),
  questions, "Sign in" / "Create an account" buttons into the web app (`/app/login`, `/app/register`), and the demo APK; `/join/{code}` and `/payment/...` use the same layout. App screens on the page are real captures from the emulator
  (`public/site/img/*.webp`, dummy data). **Demo APK:** build it (see Public demo) and copy it to `backend/storage/app/private/apk/TrustBridge-demo.apk`
  (not in Git); `/download` serves it, without the file every Download button is hidden and `/download` is 404.
- **Web app** (`/app/...`, branch `web-app`): buyers and sellers can use TrustBridge in a browser too. Plain Blade + a normal session login
  (`web` guard); controllers in `app/Http/Controllers/Web/App/`, pages in `resources/views/app/`, layout `layouts/app.blade.php`,
  CSS `public/site/app.css` (after `site.css`, same plain no-card look), JS `public/site/app.js` (browser GPS, camera recorder, chat refresh
  every 10 s). It calls the SAME services as the API, and both share the validation rules in `App\Support\DealRules`, registration in
  `RegisterRequest`, location saving in `LocationService`, Home numbers in `UserSummary`, ratings in `ReviewService`; the deal page shows
  exactly what the app gets (`App\Support\WebDeal::toArray()` = `DealResource`). Differences from the app: verification (IC + face video)
  is app-only, the web shows "Verify in the app"; location uses the browser's Geolocation (cannot detect fake GPS); Pay, "Yes, release
  payment" and "Save bank account" ask for the password every time (`current_password:web`) instead of the fingerprint; the unboxing video
  is recorded in the page with the camera (MediaRecorder, no file picker; the web route also accepts `video/webm`); Stripe returns to
  `/app/deals/{id}?payment=returned`, which only says "waiting for Stripe" (rule 5); no push, the Notifications page is the inbox.
  One sign in page for everyone (`/app/login`): users go to `/app`, staff to `/admin` (Filament + Gates still check the role). `/admin/login` just redirects to `/app/login`; a staff member who opened an admin page first comes back to it after signing in. `EnsureWebUser` ('web.user') sends a signed-in staff member who opens `/app` to `/admin`; the public site's "Sign in" links point to `/app/login`; `BusinessRuleException`, `EnsureVerified` and `EnsureNotSuspended` redirect with
  a message on web pages and answer JSON on the API. Tests: `tests/Feature/WebApp/`.
- Use only Stripe test cards and dummy IC data.
