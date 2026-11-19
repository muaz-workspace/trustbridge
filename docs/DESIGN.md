# TrustBridge – System Design (FYP1)

Nov 17, 2026 · @Muaz · updated Nov 19, 2026 to match the built system

## 1. Overview

TrustBridge is built as two projects: a Kotlin Android app for buyers and sellers, and one Laravel project that serves both the REST API and the admin web dashboard. Stripe (test mode) collects the buyer's payment and holds it; TrustBridge never holds card data or the money itself. When the deal is released, an admin pays the seller by bank transfer and records it (section 12).

&#91;embedded content: System architecture · 2 projects, 3 external parts\]

The escrow state rules sit inside Laravel, so both the app and the admin panel go through the same checks.

| Layer | Technology | Used by |
| --- | --- | --- |
| Mobile app | Kotlin + Jetpack Compose, Retrofit (HTTP), Coil (images), CameraX + ML Kit Face Detection (face video), androidx.biometric (fingerprint), Firebase Cloud Messaging (push) | Buyer, Seller |
| Backend API | Laravel 13 + Sanctum (token auth) | Android app |
| Admin dashboard | Laravel + Filament admin panel | Staff (super admin, reviewer, finance) |
| Database | MySQL | Backend |
| File storage | Laravel private storage (IC images, face videos, item, shipping, evidence and report photos, profile photos) | Backend |
| Payment | Stripe Checkout + webhooks + refunds, test mode; seller payout by admin bank transfer | Backend |

**MVP scope (built for the demo)**

- Register, login, one account can be buyer in one deal and seller in another
- Identity verification: IC photos + short face video with liveness challenge, admin approve or reject, verified badge; only verified users can create or pay for a deal
- Escrow transaction: create deal, invite by code, accept, pay, funds held, ship, confirm, release
- Dispute: buyer raises with evidence, admin decides full refund or full release
- Admin web: verification queue, all transactions, disputes, status history log, flag and suspend users

**Added after FYP1** (sections 11 to 18): mandatory GPS location, manual seller payout, automatic deadlines and reminders, staff roles and IC protection, reviews and user reports, push notifications with an in-app inbox, account security features.

**Out of scope:** partial refunds, email notifications (except the forgot-password code), live-money processing, automatic IC checks against government records.

## 2. Actors and use cases

There are three human actors and one external system. Buyer and Seller are roles a user takes per transaction, not separate account types. Either party can create a deal and choose whether they are the buyer or the seller; the other party joins with the code and accepts. Admin is split into three staff roles (super admin, reviewer, finance; section 14).

&#91;embedded content: Use case diagram · 4 actors, 16 use cases\]

The diagram shows the original 16 use cases; UC17 to UC26 were added later.

| ID | Use case | Actor | Platform |
| --- | --- | --- | --- |
| UC01 | Register and log in | Buyer, Seller | Android |
| UC02 | Submit identity verification (IC front, IC back, face video) | Buyer, Seller | Android |
| UC03 | Create deal as buyer or seller (item, price, condition, photos, inspection days) | Buyer, Seller | Android |
| UC04 | Join deal with code or QR and accept terms (takes the open role) | Buyer, Seller | Android |
| UC05 | Pay into escrow via Stripe Checkout | Buyer | Android + Stripe |
| UC06 | Mark as shipped (courier, tracking no., photo) | Seller | Android |
| UC07 | Confirm item received and OK | Buyer | Android |
| UC08 | Raise dispute with reason and evidence | Buyer | Android |
| UC09 | Respond to dispute with evidence | Seller | Android |
| UC10 | Cancel deal before payment (or seller cancels before shipping, buyer refunded) | Buyer, Seller | Android |
| UC11 | View deal timeline and status | Buyer, Seller | Android |
| UC12 | Review verification (approve or reject with reason) | Reviewer | Web |
| UC13 | Monitor all transactions and status history | Admin | Web |
| UC14 | Resolve dispute (refund buyer or release to seller) | Finance | Web |
| UC15 | Confirm payment and refund events | Stripe | Webhook |
| UC16 | Flag or suspend a user, with reason | Reviewer | Web |
| UC17 | Save seller bank details for payouts | Seller | Android |
| UC18 | Record seller payout (bank transfer reference) | Finance | Web |
| UC19 | Rate the other party after the deal | Buyer, Seller | Android |
| UC20 | Report a user (reason, description, photos) and resolve the report | Buyer, Seller; Reviewer | Android; Web |
| UC21 | View the other party's trust profile | Buyer, Seller | Android |
| UC22 | Receive notifications and read the inbox | Buyer, Seller | Android |
| UC23 | Reset a forgotten password with an emailed code | Buyer, Seller | Android |
| UC24 | Auto-refund unshipped deals and auto-release after inspection | System (scheduler) | Backend |
| UC25 | Delete or anonymise a user | Super admin | Web |
| UC26 | Record an authority (police / court) request and export the disclosure | Super admin | Web |

## 3. Identity verification flow

A user must be **Verified** before they can create, join or pay for a deal; the backend enforces this, not only the app.

1. User opens *Verify Identity* and enters full name and IC number (dummy data during FYP).
2. User photographs IC front and IC back, then records a 15-second face video with the front camera (no gallery upload). The app shows three random challenges, one every 5 seconds, for example turn head, blink, smile; ML Kit face detection checks on the phone that one real face performed it, so a printed photo or another person's picture fails.
3. Status becomes **Pending**; the request appears in the admin verification queue.
3a. **IC photo check (on the phone).** Right after the IC front photo, ML Kit text recognition (inside the app, offline, nothing sent elsewhere) reads the card and the app looks for the MyKad number (YYMMDD-PB-####, with common look-alikes such as O/0 and S/5 fixed). If it matches the typed number the user sees a green tick; if the photo shows another number, Submit is blocked until the number is fixed or the photo retaken; if nothing can be read the app says why (too dark, glare, blurry, or the number was not found) and offers Retake, but still allows Submit. The server compares the numbers again and stores the result.
4. A reviewer (or super admin) opens the request, views the IC images and plays the face video beside the typed details, checking the face matches the IC photo. The page warns if the same IC number is already on another account, and shows the IC photo check (matches / does not match / could not be read and why) as a hint.
5. The reviewer either **Approves** (status Verified, badge shown on profile and in deals) or **Rejects** with a reason (status Rejected). "Quick reasons" fill in common reject texts, which stay editable.
6. A rejected user sees the reason and can resubmit, which creates a new Pending request.

Rules: IC images and face videos are stored in private storage and served only to the owner and the staff allowed to see them; a user has at most one Pending request at a time; every decision records the admin, time and reason. The IC number is stored encrypted and every time staff open IC data it is logged (section 14). The liveness check is basic, not certified anti-spoofing (a replayed screen video or deepfake could still pass), so the admin review stays. The IC photo check is also only a hint: it runs on the phone, so a tampered app could send a false reading, and OCR can miss a real number.

## 4. Escrow transaction states

Every deal moves through eleven states (nine in FYP1, plus two for "refund after return", section 6), and only the transitions below are allowed; any other request is rejected by the backend. All changes go through one service, `DealStateMachine`, which checks the move, runs inside a database transaction and writes a row to `transaction_events` (actor, from, to, note).

&#91;embedded content: Escrow transaction state diagram · 9 states\]

The happy path runs along the top row and down the right side; the left and bottom states are cancellations and refunds. The diagram shows the nine FYP1 states; RETURN\_REQUESTED and RETURN\_SHIPPED sit between DISPUTED and REFUNDED / COMPLETED.

| From | To | Triggered by | Condition |
| --- | --- | --- | --- |
| (new) | PENDING\_ACCEPTANCE | Buyer or seller creates deal | Creator is Verified, not suspended, location detected in the last 2 hours; if creating as seller, bank details saved |
| PENDING\_ACCEPTANCE | AWAITING\_PAYMENT | Other party joins with code and accepts | Joiner is Verified, not suspended, not the creator, fresh location; if joining as seller, bank details saved |
| PENDING\_ACCEPTANCE, AWAITING\_PAYMENT | CANCELLED | Buyer or seller | No payment made |
| AWAITING\_PAYMENT | PAYMENT\_PENDING | Buyer taps Pay | Stripe Checkout session created |
| PAYMENT\_PENDING | FUNDS\_HELD | Stripe webhook | `checkout.session.completed`, signature valid, amount matches, event not processed before |
| PAYMENT\_PENDING | AWAITING\_PAYMENT | Stripe webhook | Session expired or payment failed |
| FUNDS\_HELD | SHIPPED | Seller marks shipped | Courier, tracking number and proof photo given; optional serial no. / IMEI |
| FUNDS\_HELD | REFUNDED | Seller cancels before shipping | Stripe refund succeeds |
| FUNDS\_HELD | REFUNDED | System (`deals:process-deadlines`) | Seller did not ship within 5 days of payment; Stripe refund succeeds |
| SHIPPED | COMPLETED | Buyer confirms received | Seller payout becomes pending |
| SHIPPED | COMPLETED | System (`deals:process-deadlines`) | Inspection period ended with no dispute; seller payout becomes pending |
| SHIPPED | DISPUTED | Buyer raises dispute | Within the inspection period |
| DISPUTED | COMPLETED | Admin (finance) decides release | Seller payout becomes pending |
| DISPUTED | REFUNDED | Admin (finance) decides refund | Stripe refund succeeds |
| DISPUTED | RETURN\_REQUESTED | Admin (finance) decides refund after return | Money stays held; only once per deal |
| RETURN\_REQUESTED | RETURN\_SHIPPED | Buyer sends the item back | Courier, tracking number and photo, within 5 days of the decision |
| RETURN\_REQUESTED | COMPLETED | System (`deals:process-deadlines`) | Not sent back within 5 days; seller payout pending |
| RETURN\_SHIPPED | REFUNDED | Seller confirms it came back, or system after 3 days | Stripe refund succeeds |
| RETURN\_SHIPPED | DISPUTED | Seller reports a problem with the return | Within 3 days; the admin decides refund or release |

COMPLETED, REFUNDED and CANCELLED are final. The seller can never trigger a release; only the buyer's confirmation, an admin decision, or the automatic release when the inspection period ends with no dispute.

## 5. Payment hold and release

The buyer's money is charged to the TrustBridge Stripe platform account (Stripe Checkout, test mode) and stays there. Stripe holds it until the deal ends: a refund goes back to the buyer through Stripe; a release is paid to the seller by an admin bank transfer (section 12 explains why Stripe Connect transfers are not used).

&#91;embedded content: Payment hold and release sequence · 4 participants\]

Solid arrows are requests and dashed arrows are replies; the steps below spell out each one.

**Hold**

1. Buyer taps **Pay** in the app and confirms with fingerprint or phone PIN; the app calls `POST /api/deals/{id}/pay`.
2. Laravel creates a Stripe Checkout Session (amount, MYR, deal id in metadata, idempotency key from the deal id) and returns its URL; state becomes PAYMENT\_PENDING.
3. The app opens the URL in a Chrome Custom Tab; the buyer pays with a Stripe test card.
4. Stripe sends `checkout.session.completed` to `POST /api/stripe/webhook`.
5. Laravel verifies the webhook signature, checks the amount and that the event id is not already in `stripe_events`, then sets FUNDS\_HELD and stores the PaymentIntent id.
6. The app refreshes the deal and shows **Funds Held**. The Stripe dashboard shows the payment in the platform balance.

**Release**

1. Buyer taps **Item received and OK** and confirms with fingerprint (`POST /api/deals/{id}/confirm`), or the inspection period ends with no dispute, or an admin decides release.
2. The state becomes COMPLETED and the deal shows **Seller payout pending**.
3. A finance admin transfers the amount to the seller's saved bank account and records the bank reference in the Transactions page ("Record seller payout"). `seller_paid_at`, `seller_payout_reference` and `seller_paid_by` are saved and the seller is notified.

**Refund**: Laravel calls Stripe Refund on the stored PaymentIntent (idempotency key from the deal id) and sets REFUNDED only after Stripe confirms.

The app returning from checkout never marks a deal as paid; only the verified webhook does. All Stripe calls sit behind `App\Contracts\PaymentGateway`, so the tests use a fake gateway and Stripe Transfers could be added later.

## 6. Dispute flow and user moderation

A dispute freezes the money until an admin decides full refund or full release.

1. While the deal is SHIPPED and within the inspection period, the buyer taps **Report a problem**.
2. Buyer picks a reason (not received, not as described, damaged, fake, other), writes a description and uploads up to 5 photos. State becomes DISPUTED; the automatic release no longer applies.
3. Seller sees the dispute and can add a response and up to 5 photos.
4. A finance admin (or super admin) opens the dispute on the web dashboard and sees the deal terms, item photos, shipping proof and both sides' evidence.
5. Before deciding, the admin can **Ask for more evidence**: a question to the buyer, the seller or both (e.g. "send a photo of the serial number"). They are notified, answer in the app with text and up to 5 photos, and the answer appears on the dispute page. This can be repeated, so neither side is limited to one round.
6. The admin chooses **Refund buyer**, **Release to seller** or **Refund after return** and must write a reason ("Quick reasons" help). In the same step the admin can flag or suspend the party who tried to cheat.
7. Refund: Laravel refunds through Stripe (REFUNDED). Release: the seller payout becomes pending (COMPLETED). Both users are notified with the decision and reason.

**Refund after return** (for a buyer who may be keeping a genuine item while claiming it is fake). The money stays held and:

1. The deal becomes RETURN\_REQUESTED. The buyer must send the item back within 5 days (`TRUSTBRIDGE_RETURN_DAYS`) with a courier, tracking number and parcel photo, or the payment is released to the seller automatically.
2. The deal becomes RETURN\_SHIPPED. The seller has 3 days (`TRUSTBRIDGE_RETURN_CHECK_DAYS`) to tap **Item received back** (the buyer is refunded) or **Problem with the return** (a different item, a serial no. / IMEI that does not match the one recorded when shipping, damaged, nothing arrived). If the seller does neither, the buyer is refunded automatically.
3. A problem report reopens the dispute; the admin sees the return parcel and the seller's report and decides **refund** or **release** (a second return is not offered).

**Chat and agreements.** Once both parties have joined, they can chat in the deal (text and photos; the chat stays readable but closed after the deal ends). Many disputes are a misunderstanding, so during a dispute either side can **propose an agreement** (full refund, release, or refund after return) that the other accepts or declines. The admin reads the chat on the deal and dispute pages; an accepted agreement shows "Both parties agreed: …" and pre-fills the decision reason, but the admin still clicks the decision, so no money moves because of the chat. The app reminds users to keep payment inside TrustBridge and never share an OTP.

**Police hold** (when the admin cannot tell who lied). The admin taps **Hold for police report** with a message to both parties. The deal stays DISPUTED, so the money stays held and nothing is decided automatically. Each party makes a police report (the existing police report pack helps) and uploads the report number and a photo; when the case is settled they upload the police result. Each side sees only its own files; the admin sees both on the dispute page. Parties without a result are reminded every 14 days, and the dashboard lists these disputes as "Waiting for police" with how long they have waited. The admin can still decide at any time.

Each party is reminded 24 hours before their return deadline. The seller still cannot release money: the release after a missed return is done by the system.

**User moderation.** A reviewer (or super admin) can flag or suspend a user from the Users page, while resolving a user report, or while resolving a dispute, and must give a reason; every action is logged in `moderation_actions`.

- **Flagged:** the user can still trade, but anyone joining their deal sees a red *Flagged by admin* warning before accepting. Used for suspicious behaviour, such as losing a dispute over a fake or missing item.
- **Suspended:** the user can log in only to see existing deals; creating, joining and paying are blocked by the backend. Deals already holding money stay open for the admin to refund or release.
- **Undo:** the admin can unflag or unsuspend with a reason; the full history shows on the user's admin page.

## 7. Database design

The FYP1 design had ten MySQL tables; the built system has 18 of its own (plus Laravel's tokens, password reset, cache and jobs tables). `deals` is the centre, and every other table hangs off it or off `users`. Money is stored as `DECIMAL(10,2)` in MYR.

&#91;embedded content: Entity relationship diagram · 10 tables\]

The diagram shows the ten original tables. A user links to deals twice, once as seller and once as buyer; each deal has at most one shipment and one dispute.

**Original tables (updated columns)**

| Table | Key columns | Relationships |
| --- | --- | --- |
| users | id, name, email (unique), phone, password, google\_id (Sign in with Google), role (user / admin), admin\_role (super / reviewer / finance), verification\_status (unverified / pending / verified / rejected), account\_status (active / flagged / suspended), payout\_bank\_name, payout\_account\_holder, payout\_account\_number (encrypted), avatar\_path, location\_area, location\_updated\_at, account\_deleted\_at | Has many verifications; seller or buyer of many deals |
| verifications | id, user\_id, full\_name, ic\_number (encrypted), ic\_number\_hash (for search), ic\_photo\_number (encrypted), ic\_photo\_check (match / mismatch / unreadable), ic\_photo\_problem, ic\_front\_path, ic\_back\_path, face\_video\_path, liveness\_challenge, status, reject\_reason, reviewed\_by, reviewed\_at | Belongs to user; reviewed\_by → users (admin) |
| deals | id, code (unique, 6 chars), creator\_id, seller\_id (nullable), buyer\_id (nullable), title, description, category, item\_condition, price, inspection\_days, status, stripe\_checkout\_session\_id, stripe\_payment\_intent\_id, stripe\_refund\_id, accepted\_at, paid\_at, shipped\_at, completed\_at, seller\_paid\_at, seller\_payout\_reference, seller\_paid\_by, ship\_reminder\_sent\_at, inspection\_reminder\_sent\_at | creator\_id, seller\_id and buyer\_id → users; the role the creator did not take stays empty until someone joins |
| deal\_photos | id, deal\_id, path | Belongs to deal |
| shipments | id, deal\_id (unique), courier, tracking\_number, serial\_number (optional serial no. / IMEI), proof\_photo\_path, shipped\_at | One per deal |
| disputes | id, deal\_id (unique), raised\_by, reason, description, seller\_response, status (open / resolved), decision (refund / release / refund\_after\_return), decision\_reason, decided\_by, decided\_at, return\_courier, return\_tracking\_number, return\_proof\_photo\_path, return\_shipped\_at, return\_problem, return\_problem\_at, return reminder times | One per deal; raised\_by, decided\_by → users |
| dispute\_evidence | id, dispute\_id, user\_id, path | Belongs to dispute and uploader |
| transaction\_events | id, deal\_id, actor\_id (null = system or Stripe), from\_status, to\_status, note, created\_at | Belongs to deal; audit history |
| stripe\_events | id, stripe\_event\_id (unique), type, processed\_at | Stops the same webhook being processed twice |
| moderation\_actions | id, user\_id, admin\_id, action (flag / unflag / suspend / unsuspend), reason, dispute\_id (nullable), created\_at | Belongs to user; admin\_id → users; optional link to the dispute that caused it |

`stripe_account_id` (users) and `stripe_transfer_id` (deals) from FYP1 were removed when the seller payout became a bank transfer.

**Tables added later**

| Table | Key columns | Purpose |
| --- | --- | --- |
| device\_tokens | id, user\_id, token (unique), platform | Firebase token of each phone, for push notifications |
| evidence\_requests | id, dispute\_id, party (buyer / seller), question, requested\_by, answer, answered\_at | "Ask for more evidence": an admin question in a dispute and the answer |
| inbox\_messages | id, user\_id, title, body, deal\_id (nullable, no FK), screen (nullable), read\_at | Every notification, kept so the user can read it later in the app |
| reviews | id, deal\_id, reviewer\_id, reviewee\_id, rating (1-5), comment; unique (deal\_id, reviewer\_id) | One rating per party per finished deal |
| user\_reports, user\_report\_photos | reporter\_id, reported\_user\_id, deal\_id, reason, description, status, outcome (no\_action / flagged / suspended), admin\_note, resolved\_by, resolved\_at; report\_id, path | Users reporting each other; resolved by a reviewer |
| account\_deletions | id, former\_user\_id (no FK), method (removed / anonymised), reason, deals\_kept, deals\_cancelled, admin\_id | Record that an account was deleted, and how |
| ic\_access\_logs | id, admin\_id, subject\_user\_id (no FK), verification\_id, action, ip\_address, created\_at | Who opened whose IC number, photos or video |
| authority\_requests | id, subject\_user\_id (no FK), deal\_id, agency, report\_number, request\_reference, officer\_name, officer\_id, received\_on, notes, admin\_id, export\_count, last\_exported\_at | Official police / court requests for a user's data |

"No FK" columns are on purpose: these logs must outlive the user they describe.

## 8. Screens and pages

The Android app has 20 screens and the admin web has 9 pages.

**Android app (buyer and seller)**

| No. | Screen | Main content |
| --- | --- | --- |
| A1 | Login | Banner that slides every 4 seconds through four real trust points, each over a real photo (money held by Stripe, verified users, refund if not shipped, fair disputes); email, password, links to Register and Forgot password |
| A2 | Register | Name, email, phone, password |
| A3 | Home | Verification banner, money path (held / waiting / paid out), "Needs your action", My deals, Create deal and Join deal, bell with unread count |
| A4 | Verify Identity | Full name, IC number, IC front, IC back, face video recording with challenge prompts, status |
| A5 | Payout bank account (seller) | Bank name, account holder, account number (shown masked); saving asks for fingerprint |
| A6 | Create Deal | I am the Buyer / Seller choice, title, category, condition, price, description, up to 5 photos, inspection days |
| A7 | Deal Created | 6-character deal code, QR code of the share link, Share button |
| A8 | Join Deal | Enter code or scan QR, see deal summary, the other party's verified badge, rating and location (or a Flagged warning) and the role you will take, Accept |
| A9 | Deal Detail | Item info, step tracker with countdown, status timeline, the one action button for the current user and state, receipt / report pack links, rate the other party |
| A10 | Payment | Opens Stripe Checkout, then waits for the webhook and shows Funds Held |
| A11 | Mark as Shipped / Send the item back | Courier, tracking number, proof photo; serial no. / IMEI when shipping. The same form lets the buyer send the item back after "refund after return" |
| A12 | Raise Dispute / Respond / Problem with the return / Answer the admin | Reason, description or answer, evidence photos |
| A13 | Profile | Details, avatar, verification badge, money path, phone, location, bank, change password, How TrustBridge works, logout |
| A14 | Trust profile | The other party's rating, reviews, deal history, location; Report button |
| A15 | Report user | Reason, description, up to 3 photos |
| A16 | Change password | Current and new password; other phones are logged out |
| A17 | Forgot password | Email, then 6-digit code and new password |
| A18 | Notifications | Inbox of the latest 50 messages; tapping opens the deal |
| A19 | How TrustBridge works | Short explainer, shown once after the first login and from Profile |
| A20 | Location needed | Shown only if the background GPS check fails: Try again, Open Settings, Log out (section 11) |

Confirm received is a dialog on Deal Detail, not a separate screen.

**Admin web (Filament)**

| No. | Page | Main content | Who |
| --- | --- | --- | --- |
| W1 | Login | Staff email and password | Staff |
| W2 | Dashboard | "Waiting on you" work queue, "Where the money is" path (reviewer: "Where users are"), deals per week and outcome charts | Staff |
| W3 | Verifications | Queue; detail shows the IC images and plays the face video, Approve and Reject with reason | Super, reviewer |
| W4 | Transactions | Tabs by where the money is, "Waiting for" and "Deadline" columns; detail shows parties, Stripe ids and status history; Record seller payout (super, finance only); Download receipt | Staff |
| W5 | Disputes | Both sides' evidence and answers, serial no. / IMEI, return parcel; Ask for more evidence; Refund, Release or Refund after return with reason, optional flag / suspend | Super, finance |
| W6 | Users | Tabs: overview, Identity, bank, deals, reports, reviews, moderation, logins and devices; flag / suspend; Delete user, Authority request and Change staff role (super only) | Staff (tabs and actions by role) |
| W7 | Reports | User reports; resolve with no action, flag or suspend | Super, reviewer |
| W8 | Authority requests | Recorded police / court requests, Download again | Super |
| W9 | IC access log | Read-only list of who opened which IC data | Super |

## 9. API endpoints

The Android app uses 48 JSON routes under `/api`; all except register, login, Google sign-in, forgot / reset password and the Stripe webhook need a Sanctum bearer token. File routes use signed links.

| Method | Endpoint | Purpose | Who |
| --- | --- | --- | --- |
| POST | /register, /login | Create account, get token | Anyone |
| POST | /auth/google | Sign in with Google: the app sends Google's ID token; the server checks it and logs in, links by email, or creates an account (then asks for the phone) | Anyone |
| POST | /forgot-password, /reset-password | Email a 6-digit code; set a new password with it | Anyone |
| POST | /logout | Revoke token | User |
| GET, PUT | /me | Profile and status; update phone (name only while not verified) | User |
| GET | /me/summary | Deal counts, money held / waiting / paid out, unread notifications | User |
| PUT | /me/password | Change password, logs out other phones | User |
| POST, DELETE | /me/avatar | Profile photo | User |
| PUT, DELETE | /me/location | Send the GPS position once; the server saves only "Town, State" (section 11) | User |
| POST, GET | /verification | Submit IC images and face video (multipart); latest status and reason | User |
| GET, PUT | /payout | Seller bank details (account number returned masked) | Verified user |
| GET, POST | /deals | My deals; create deal with photos and the creator's role | User / verified user |
| GET | /deals/{id} | Deal detail, timeline and `available_actions` | Party of the deal |
| GET | /deals/code/{code} | Preview deal before joining | Verified user |
| POST | /deals/{id}/accept | Join and accept the open role | Verified user |
| POST | /deals/{id}/cancel | Cancel before payment, or seller cancels before shipping | Party |
| POST | /deals/{id}/pay | Create Stripe Checkout session, return URL | Buyer |
| POST | /deals/{id}/ship | Courier, tracking, proof photo | Seller |
| POST | /deals/{id}/confirm | Confirm received, release (payout pending) | Buyer |
| POST | /deals/{id}/dispute | Raise dispute with evidence | Buyer |
| POST | /disputes/{id}/respond | Seller response and evidence | Seller |
| POST | /deals/{id}/return | Refund after return: send the item back (courier, tracking, photo) | Buyer |
| POST | /deals/{id}/return/received, /deals/{id}/return/problem | The item came back (buyer refunded), or it is not right (admin decides again) | Seller |
| POST | /evidence-requests/{id}/answer | Answer the admin's question with text and photos | The asked party |
| POST | /deals/{id}/review | Rate the other party (1-5, comment), once | Party, after COMPLETED / REFUNDED |
| GET | /users/{id}/profile | Trust profile: rating, reviews, history | Users who share a deal with them |
| POST | /users/{id}/report | Report a user (reason, description, up to 3 photos) | Same people; one open report per pair |
| POST, DELETE | /devices | Register or remove the phone's Firebase token | User |
| GET | /notifications | Latest 50 inbox messages + unread count | User |
| POST | /notifications/read | Mark all as read | User |
| GET | /files/... | Deal photos, shipping proof, dispute evidence, avatars, receipts (PDF), police report pack (PDF) | Owner / parties / staff, signed link |
| POST | /stripe/webhook | Receive Stripe events (signature checked) | Stripe |

Admin actions (approve, reject, refund, release, record payout, moderation, delete user, authority export) run inside the Filament web pages, so they need no public API. Outside `/api`, `/join/{code}` is the share-link page and `/.well-known/assetlinks.json` lets the link open the app.

## 10. Design decisions and changes from the proposal

The design keeps the proposal's three modules and escrow lifecycle but changes the stack and trims the scope to what the demo needs. These changes should be agreed with the supervisor and reflected in the FYP1 report.

| Area | Proposal | This design | Reason |
| --- | --- | --- | --- |
| Mobile app | React Native + TypeScript | Kotlin + Jetpack Compose | Team choice; native Android |
| Backend | Python FastAPI | Laravel | Team already knows Laravel; one project gives API and admin web |
| Admin dashboard | Separate React app | Filament inside Laravel | Fewer projects, faster to build |
| Database | PostgreSQL | MySQL | Default with Laravel and common hosting |
| Payment provider | Razorpay Curlec first, Stripe as alternative | Stripe test mode first, provider adapter kept | Test mode is usable immediately; Curlec can be added behind the same adapter |
| Seller payout (changed later) | Not specified | FYP1: Stripe Connect transfer. Built: admin bank transfer, recorded in the system (section 12) | Stripe does not allow this setup for a Malaysian platform |
| Lifecycle | 11 steps incl. reconciliation | 11 states: full refund, full release, or refund after return; no partial refunds | Smaller scope for a working demo |
| Security | Full list in section 5.10 | Token auth, verified-only actions, server-side state rules, webhook signature, no card data stored; later also staff roles, encrypted IC and bank numbers, IC access log, fingerprint before money actions (sections 14, 17) | Start with a working flow, then protect personal data |
| Location (added later) | Not in the proposal | Mandatory GPS location, shown as "Town, State" only (section 11) | A typed location could say anything, so the other party could not trust it |
| Notifications (added later) | Not specified | Push notifications + in-app inbox (section 16) | Users must know when it is their turn, or deadlines pass |

**Open items**

- [x] Confirm the stack change with the supervisor
- [x] Create a Stripe account and enable Connect in test mode (later dropped: see section 12)
- [x] Decide what happens if the buyer never confirms: the money is released automatically when the
  inspection period ends with no dispute; if the seller never ships, the buyer is refunded automatically
  5 days after payment (section 13)
- [x] Decide the hosting for the demo backend: the laptop runs the backend and a Cloudflare Tunnel gives it the public HTTPS address https://trustbridge.motoride.site (Stripe webhooks go to a test-mode endpoint on that address)

## 11. Location: mandatory GPS, town and state only

Buyers and sellers of high-value items want to know roughly where the other person is (same town, or
another state that needs a courier). The first version let users type their area, but typed text can say
anything, so it could not be trusted. The location now comes from the phone's GPS and cannot be typed.

**Flow**

1. Every time the app opens (a new session), after logout, and when it returns after more than 60 minutes,
   the app detects the location in the background (`LocationGate.kt`) while the user carries on; there is no
   waiting screen. The user only has to allow the permission the first time. Only if detection fails (no
   precise permission, GPS off, fake GPS, outside Malaysia) does a full-screen "Location needed" step cover
   the app until it succeeds.
2. The app needs **precise** location. With "approximate" only, Android never uses the GPS chip (only Wi-Fi /
   mobile network guesses), so it would not really be GPS.
3. The phone takes one fresh GPS position (`AreaLocator.kt`). Positions from fake-GPS ("mock location") apps
   are refused.
4. The coordinates are sent once: `PUT /api/me/location { latitude, longitude }`.
5. The **server** turns them into an area (`AreaResolver.php`), using an offline Malaysian place list
   (`resources/geo/malaysia-areas.json`: GeoNames towns with 10,000+ people and geoBoundaries state borders,
   both CC BY 4.0):
   - state = the state border (polygon) the point falls inside (ray casting);
   - town = the nearest town in that state within 30 km; none that close -> state only (e.g. "Sarawak").
   - Outside Malaysia (e.g. Singapore) -> refused (422).
6. Only the text ("Kajang, Selangor") and the time are saved in `users.location_area` / `location_updated_at`.
7. Both parties see it under each other's name on the deal, e.g. "Kajang, Selangor · GPS, detected today",
   and on the trust profile and the admin Users page.

**Rules**

| Rule | Where it is enforced |
| --- | --- |
| Creating or joining a deal needs a location detected in the last 2 hours (`TRUSTBRIDGE_LOCATION_MAX_AGE_MINUTES`), else 403 `LOCATION_REQUIRED` | Server: `User::hasFreshLocation()`, `DealService::create` / `accept` |
| Area comes only from GPS; the old free-text field is refused | Server: `ProfileController::updateLocation` |
| At most 10 saved location updates per hour, and 30 attempts per hour (failed attempts, e.g. outside Malaysia, do not use up the 10); if the limit is reached but the saved location is under 60 minutes old, the app carries on, otherwise it asks the user to wait | Server: `ProfileController::updateLocation` + route rate limit; App: `LocationGate.kt` |
| No permission / GPS off / fake GPS -> cannot continue (Try again, Open Settings, Log out) | App: `LocationGate.kt`, `AreaLocator.kt` |

**Privacy**

- GPS coordinates are used only for the lookup and are never stored or logged. Only "Town, State" is kept,
  which is about as precise as telling someone which town you live in.
- The conversion runs on our own server with an offline file, so no outside service (e.g. Google) receives
  the user's position.
- Deleting an account removes the area.

**Why on the server and not on the phone?** If the phone turned GPS into text, anyone could send any text
straight to the API. With the server doing it, the area is always a real place from the list.

**Limits (for the viva).** No app can fully prove a GPS position: a rooted phone, or someone calling the API
with made-up coordinates, could still send a false position. TrustBridge raises the bar (no typing, mock
apps refused, fresh position needed for each deal, rate limit) and shows when the location was detected,
so the other party can judge it. Users outside Malaysia cannot pass the location step; TrustBridge is a
Malaysia-only platform.

## 12. Seller payout by admin bank transfer

**Why it changed.** The FYP1 design sent the seller's money with a Stripe Connect transfer. Stripe does not
let a Malaysian platform create connected accounts that receive transfers (the platform would have to be
loss-liable, which is blocked in Malaysia). So there is no Stripe Connect.

**What is built.**

1. A seller saves their bank details once (`PUT /api/payout`, Payout bank account screen, fingerprint to
   save). The account number is stored encrypted and shown masked (`********5566`). Creating or joining a
   deal as seller needs these details (`User::hasPayoutReady()`).
2. The buyer's money is still collected and held by Stripe, and refunds still go through Stripe.
3. On release the deal becomes COMPLETED with **Seller payout pending**.
4. A finance admin opens Transactions → "Payout to send", transfers the money from the TrustBridge bank
   account to the seller's account, and records the bank reference. The seller gets a "Payout sent"
   notification with the reference.
5. Home and Profile in the app show the seller's money path: held by Stripe, coming to you, paid out.

**Design choice.** Payment code sits behind `App\Contracts\PaymentGateway` (`StripePaymentGateway` in the
app, `FakePaymentGateway` in tests). If Stripe enables transfers later, only that class changes.

## 13. Deadlines and reminders

Without deadlines, a seller who never ships or a buyer who never confirms would leave the money stuck.

| Deadline | What happens | Reminder |
| --- | --- | --- |
| Seller must ship within 5 days of payment (`TRUSTBRIDGE_DISPATCH_DAYS`) | Buyer is refunded automatically through Stripe | Seller is reminded 24 hours before |
| Buyer has `inspection_days` after shipping to confirm or dispute | Money is released automatically (seller payout pending) | Buyer is reminded 24 hours before |
| Refund after return: buyer must send the item back within 5 days of the decision (`TRUSTBRIDGE_RETURN_DAYS`) | Money is released to the seller | Buyer is reminded 24 hours before |
| Refund after return: seller must check the returned item within 3 days (`TRUSTBRIDGE_RETURN_CHECK_DAYS`) | Buyer is refunded through Stripe | Seller is reminded 24 hours before |

The command `php artisan deals:process-deadlines` (`DeadlineService`) runs every 15 minutes through the
Laravel scheduler. It moves deals through `DealStateMachine` like any other actor (actor = system), so the
history and notifications are the same. Each reminder is sent once (`ship_reminder_sent_at`,
`inspection_reminder_sent_at`). A disputed deal is never auto-released. The app's Deal Detail shows the
countdown, and the admin Transactions page shows the deadline column.

## 14. Staff roles and protecting personal data

**Staff roles (least privilege).** Staff are users with `role = admin` plus an `admin_role`. Permissions are
Laravel Gates in `AppServiceProvider`, checked by the Filament pages and again inside the services, so a
hidden button is not the only protection.

| Gate | Super | Reviewer | Finance |
| --- | :---: | :---: | :---: |
| review-verifications (incl. IC files) | Yes | Yes | |
| resolve-reports | Yes | Yes | |
| moderate-users (flag / suspend) | Yes | Yes | |
| move-money (refund, release, record payout) | Yes | | Yes |
| manage-admins | Yes | | |
| delete-users | Yes | | |
| disclose-to-authorities | Yes | | |

New staff are created with `php artisan admin:create email "Name" --role=reviewer`. Each role has its own
accent colour in the admin panel (super blue, reviewer violet, finance green); this is only a visual cue.

**IC numbers.**

- Stored encrypted (Laravel `encrypted` cast, key = `APP_KEY`). Losing `APP_KEY` makes IC and bank numbers
  unreadable, so `.env` is backed up and never put in Git.
- A second column, `ic_number_hash` (HMAC-SHA256 of the 12 digits), allows search by the full IC without
  decrypting every row. Lists show the IC masked (`******-**-5678`).
- Every time staff view an IC number, photo or face video, `IcAccessLogger` writes `ic_access_logs`
  (same admin + same item within 5 minutes counts once). Only the super admin can read the log.

**Authority requests.** When police or a court officially asks for a user's data, a super admin records the
request (agency, report number, officer) and downloads a disclosure PDF (IC, bank, deals, reports,
moderation) from `AuthorityDisclosureService`. Every export adds an `ic_access_logs` row
`disclosed_to_authority`.

**Details requests between users** (`DetailRequestService`, admin page "Detail requests"). After being cheated, a user may need to contact or report the other party. A party of a paid deal can ask the admin, in two stages:

| Stage | Released | Needs | Who approves |
| --- | --- | --- | --- |
| 1 | Full name (as on the verified IC) and phone | A reason | Super admin or reviewer (`release-contact-details`) |
| 2 | IC number and IC front photo | Stage 1 released, plus a police report number and file | Super admin only (`disclose-to-authorities`) |

PDPA: only for a stated purpose, the minimum data per stage, shown to the requester for 30 days only, the other party is always told what was shared and why, stage 2 is written to `ic_access_logs` (`disclosed_to_user`), and bank details are never given to users (police get them only through an official authority request).

**Deleting a user** (super admin only, `UserDeletionService`):

- No deals → the account is removed.
- Has deals → personal data (name, email, phone, IC files, bank, photo, location, inbox) is wiped and the
  account shows as "Deleted user #id", so the other party's deal history and receipts still make sense.
  The name is also replaced in other users' inbox messages. Open deals without money are cancelled.
- Blocked while a deal holds money or a seller payout is pending.
- Recorded in `account_deletions`.

## 15. Trust between users

- **Reviews.** After a deal is COMPLETED or REFUNDED, each party can rate the other once (1-5 stars and a
  comment). The average shows next to the Verified badge.
- **Trust profile.** `GET /users/{id}/profile` shows rating, reviews, deal history and location. Only users who
  share a deal with that person (or are previewing their open deal) can see it.
- **Reports.** A user can report someone they dealt with (reason, description, up to 3 photos; one open report
  per pair). A reviewer resolves it with no action, flag or suspend, and the reporter is notified.
- **Receipt.** Finished deals have a PDF receipt (`receipt_url`) for both parties and admins.
- **Police report pack.** For disputed or refunded deals, each party can download a PDF with the deal facts,
  timeline and a note of the evidence TrustBridge keeps, to bring to the police. It never includes the other party's IC, phone, email or
  bank; police get those only through an official authority request (section 14).

## 16. Notifications and the inbox

Every status change sends a push notification (Firebase Cloud Messaging) to the person who has to act next,
for example "Payment received, please ship". All texts are in `app/Listeners/SendPushNotifications.php`,
fired after the database commit by `DealStatusChanged` (from `DealStateMachine`) and four other events:
verification reviewed, dispute responded, review submitted, seller paid out.

A push can be missed (phone off, notifications blocked), so `Notifier` first saves every message in
`inbox_messages`, then sends the push. The bell on Home shows the unread count; opening the inbox marks
all read; tapping a message opens its deal. If the deal no longer exists, the app shows "This item no longer
exists." Without the Firebase files the backend only logs the notifications, so development works without
Firebase.

**How TrustBridge works.** A short explainer is shown once per phone after the first login (DataStore flag
`intro_seen`) and can be reopened from Profile. It explains in plain words that Stripe holds the money until
the buyer confirms.

## 17. Account security in the app

| Feature | How it works |
| --- | --- |
| Sign in with Google | Google's own account sheet on the phone (Credential Manager) gives an ID token; the server checks its signature, expiry and that it was made for our app (`GoogleIdTokenVerifier`), then logs in by Google id, links to the account with the same Google-verified email, or creates one; a new account must add its phone number before Home. The app never sees the Google password |
| Forgot password | 6-digit code by email (Brevo SMTP); only its hash is stored; 15-minute expiry, single use, 5 wrong tries kills it, one new code per minute; same answer for unknown emails; success logs out every phone (`PasswordResetService`) |
| Change password | Needs the current password; logs out the other phones |
| Fingerprint before money actions | Pay, "Yes, release payment" and "Save bank account" ask for fingerprint / face or the phone PIN (`MoneyGuard.kt`). No screen lock → "Protect your money" warning. Phone-side extra layer only; the server still checks everything |
| Share link and QR | Each deal has `https://<server>/join/CODE`; Deal Created shows it as a QR code, Join deal can scan it. The link opens the app (Android App Links) or a web page with an "Open in TrustBridge" button. The page shows no deal details |
| Private files | All uploads are in private storage and served through signed links only to the owner, the parties or allowed staff |

## 18. Testing

379 backend feature tests (PHPUnit) and 58 Android unit tests (JUnit), all passing on 19 Nov 2026, and run
by GitHub Actions on every push. Every allowed state change is tested, every forbidden one is refused, and
the key rules have their own tests ("seller cannot release", "duplicate webhook ignored", "only the webhook
marks a deal paid"). Tests never call Stripe: `FakePaymentGateway` records what would have been sent. The
full rule → test and transition → test maps are in `docs/TESTING.md`.

## 19. Lying in a dispute: what protects each side

Built after FYP1 for disputes where one side lies, e.g. a buyer who receives a genuine item in good condition but claims
it is fake (they were first listed here as future work).

| Problem | Built | Where |
| --- | --- | --- |
| A refund was immediate, so a buyer who won a dispute (even wrongly) kept the item and the money | **Refund after return**: the buyer is refunded only when the item comes back (section 6) | `DisputeService::shipReturn / confirmReturn / reportReturnProblem`, states RETURN\_REQUESTED, RETURN\_SHIPPED |
| "Fake" is hard to prove from photos, and a buyer could keep the real item and send back a copy | **Serial no. / IMEI** recorded by the seller when shipping, shown to both sides and the admin; dispute and return photos must show the same number | `shipments.serial_number` |
| The admin could only judge what was uploaded, and each side had one round | **Ask for more evidence**: the admin asks either side a question, as often as needed | `evidence_requests`, `DisputeService::askForEvidence / answerRequest` |

For the viva: the platform never decides a dispute by itself (an admin weighs both sides' evidence, and can flag or
suspend the side that lied), every user is identity-verified, and a refund after return means lying about a genuine item
no longer pays. Still not possible: an independent authenticity check of the item (e.g. by a watch expert), and partial refunds.
