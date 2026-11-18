# TrustBridge – System Design (FYP1)

Nov 17, 2026 · @Muaz

## 1. Overview

TrustBridge is built as two projects: a Kotlin Android app for buyers and sellers, and one Laravel project that serves both the REST API and the admin web dashboard. Stripe (test mode) collects the buyer's payment and holds it until TrustBridge instructs release or refund; TrustBridge never holds money itself.

&#91;embedded content: System architecture · 2 projects, 3 external parts\]

The escrow state rules sit inside Laravel, so both the app and the admin panel go through the same checks.

| Layer | Technology | Used by |
| --- | --- | --- |
| Mobile app | Kotlin + Jetpack Compose, Retrofit (HTTP), Coil (images), CameraX + ML Kit Face Detection (face video) | Buyer, Seller |
| Backend API | Laravel 11 + Sanctum (token auth) | Android app |
| Admin dashboard | Laravel + Filament admin panel | Administrator |
| Database | MySQL | Backend |
| File storage | Laravel private storage (IC images, face videos, item and evidence photos) | Backend |
| Payment | Stripe Checkout + webhooks, test mode (separate charges and transfers) | Backend |

**MVP scope (built for the demo)**

- Register, login, one account can be buyer in one deal and seller in another
- Identity verification: IC photos + short face video with liveness challenge, admin approve or reject, verified badge; only verified users can create or pay for a deal
- Escrow transaction: create deal, invite by code, accept, pay, funds held, ship, confirm, release
- Dispute: buyer raises with evidence, admin decides full refund or full release
- Admin web: verification queue, all transactions, disputes, status history log, flag and suspend users

**Out of scope for now:** auto-release on timeout, seller dispatch deadline, partial refunds, push or email notifications, in-app chat, live-money processing, automatic IC checks against government records.

## 2. Actors and use cases

There are three human actors and one external system. Buyer and Seller are roles a user takes per transaction, not separate account types. Either party can create a deal and choose whether they are the buyer or the seller; the other party joins with the code and accepts.

&#91;embedded content: Use case diagram · 4 actors, 16 use cases\]

| ID | Use case | Actor | Platform |
| --- | --- | --- | --- |
| UC01 | Register and log in | Buyer, Seller | Android |
| UC02 | Submit identity verification (IC front, IC back, face video) | Buyer, Seller | Android |
| UC03 | Create deal as buyer or seller (item, price, condition, photos, inspection days) | Buyer, Seller | Android |
| UC04 | Join deal with code and accept terms (takes the open role) | Buyer, Seller | Android |
| UC05 | Pay into escrow via Stripe Checkout | Buyer | Android + Stripe |
| UC06 | Mark as shipped (courier, tracking no., photo) | Seller | Android |
| UC07 | Confirm item received and OK | Buyer | Android |
| UC08 | Raise dispute with reason and evidence | Buyer | Android |
| UC09 | Respond to dispute with evidence | Seller | Android |
| UC10 | Cancel deal before payment | Buyer, Seller | Android |
| UC11 | View deal timeline and status | Buyer, Seller | Android |
| UC12 | Review verification (approve or reject with reason) | Admin | Web |
| UC13 | Monitor all transactions and status history | Admin | Web |
| UC14 | Resolve dispute (refund buyer or release to seller) | Admin | Web |
| UC15 | Confirm payment, transfer and refund events | Stripe | Webhook |
| UC16 | Flag or suspend a user, with reason | Admin | Web |

## 3. Identity verification flow

A user must be **Verified** before they can create, join or pay for a deal; the backend enforces this, not only the app.

1. User opens *Verify Identity* and enters full name and IC number (dummy data during FYP).
2. User photographs IC front and IC back, then records a 15-second face video with the front camera (no gallery upload). The app shows three random challenges, one every 5 seconds, for example turn head, blink, smile; ML Kit face detection checks on the phone that one real face performed it, so a printed photo or another person's picture fails.
3. Status becomes **Pending**; the request appears in the admin verification queue.
4. Admin opens the request, views the IC images and plays the face video beside the typed details, checking the face matches the IC photo.
5. Admin either **Approves** (status Verified, badge shown on profile and in deals) or **Rejects** with a reason (status Rejected).
6. A rejected user sees the reason and can resubmit, which creates a new Pending request.

Rules: IC images and face videos are stored in private storage and served only to the owner and admins; a user has at most one Pending request at a time; every decision records the admin, time and reason. The liveness check is basic, not certified anti-spoofing (a replayed screen video or deepfake could still pass), so the admin review stays.

## 4. Escrow transaction states

Every deal moves through nine states, and only the transitions below are allowed; any other request is rejected by the backend. Each change writes a row to `transaction_events`.

&#91;embedded content: Escrow transaction state diagram · 9 states\]

The happy path runs along the top row and down the right side; the left and bottom states are cancellations and refunds.

| From | To | Triggered by | Condition |
| --- | --- | --- | --- |
| (new) | PENDING\_ACCEPTANCE | Buyer or seller creates deal | Creator is Verified and not suspended; if creating as seller, payout is set up |
| PENDING\_ACCEPTANCE | AWAITING\_PAYMENT | Other party joins with code and accepts | Joiner is Verified, not suspended and not the creator; if joining as seller, payout is set up |
| PENDING\_ACCEPTANCE, AWAITING\_PAYMENT | CANCELLED | Buyer or seller | No payment made |
| AWAITING\_PAYMENT | PAYMENT\_PENDING | Buyer taps Pay | Stripe Checkout session created |
| PAYMENT\_PENDING | FUNDS\_HELD | Stripe webhook | `checkout.session.completed`, signature valid, amount matches |
| PAYMENT\_PENDING | AWAITING\_PAYMENT | Stripe webhook | Session expired or payment failed |
| FUNDS\_HELD | SHIPPED | Seller marks shipped | Courier and tracking number given |
| FUNDS\_HELD | REFUNDED | Seller cancels before shipping | Stripe refund succeeds |
| SHIPPED | COMPLETED | Buyer confirms received | Stripe transfer to seller succeeds |
| SHIPPED | COMPLETED | System (scheduled job) | Inspection period ended with no dispute |
| FUNDS_HELD | REFUNDED | System (scheduled job) | Seller did not ship within 5 days of payment |
| SHIPPED | DISPUTED | Buyer raises dispute | Within inspection period |
| DISPUTED | COMPLETED | Admin decides release | Stripe transfer succeeds |
| DISPUTED | REFUNDED | Admin decides refund | Stripe refund succeeds |

COMPLETED, REFUNDED and CANCELLED are final. The seller can never trigger a release; only the buyer's confirmation or an admin decision can.

## 5. Payment hold and release

The buyer's money is charged to the TrustBridge Stripe platform account and stays there until a separate transfer sends it to the seller's connected account. This uses Stripe's *separate charges and transfers*, in test mode for the FYP.

&#91;embedded content: Payment hold and release sequence · 4 participants\]

Solid arrows are requests and dashed arrows are replies; the steps below spell out each one.

**Hold**

1. Buyer taps **Pay** in the app; the app calls `POST /api/deals/{id}/pay`.
2. Laravel creates a Stripe Checkout Session (amount, MYR, deal id in metadata) and returns its URL; state becomes PAYMENT\_PENDING.
3. The app opens the URL in a Chrome Custom Tab; the buyer pays with a Stripe test card.
4. Stripe sends `checkout.session.completed` to `POST /api/stripe/webhook`.
5. Laravel verifies the webhook signature, checks the amount and that the event was not processed before, then sets FUNDS\_HELD and stores the PaymentIntent id.
6. The app refreshes the deal and shows **Funds Held**. The Stripe dashboard shows the payment in the platform balance, with no transfer yet.

**Release**

1. Buyer taps **Item received and OK** (`POST /api/deals/{id}/confirm`).
2. Laravel creates a Stripe Transfer to the seller's connected account for the deal amount, with an idempotency key based on the deal id.
3. On success the state becomes COMPLETED and the transfer id is stored; the Stripe dashboard now shows the transfer.

**Refund** uses the same pattern: Laravel calls Stripe Refund on the stored PaymentIntent and sets REFUNDED only after Stripe confirms.

The app returning from checkout never marks a deal as paid; only the verified webhook does.

## 6. Dispute flow and user moderation

A dispute freezes the money until an admin decides full refund or full release.

1. While the deal is SHIPPED and within the inspection period, the buyer taps **Report a problem**.
2. Buyer picks a reason (not received, not as described, damaged, fake, other), writes a description and uploads up to 5 photos. State becomes DISPUTED.
3. Seller sees the dispute and can add a response and up to 5 photos.
4. Admin opens the dispute on the web dashboard and sees the deal terms, item photos, shipping proof and both sides' evidence.
5. Admin chooses **Refund buyer** or **Release to seller** and must write a reason. In the same step the admin can flag or suspend the party who tried to cheat.
6. Laravel calls Stripe (refund or transfer); the deal becomes REFUNDED or COMPLETED, and both users see the decision and reason.

**User moderation.** The admin can flag or suspend a user from the Users page or while resolving a dispute, and must give a reason; every action is logged in `moderation_actions`.

- **Flagged:** the user can still trade, but anyone joining their deal sees a red *Flagged by admin* warning before accepting. Used for suspicious behaviour, such as losing a dispute over a fake or missing item.
- **Suspended:** the user can log in only to see existing deals; creating, joining and paying are blocked by the backend. Deals already holding money stay open for the admin to refund or release.
- **Undo:** the admin can unflag or unsuspend with a reason; the full history shows on the user's admin page.

## 7. Database design

Ten MySQL tables cover the MVP; `deals` is the centre, and every other table hangs off it or off `users`. Money is stored as `DECIMAL(10,2)` in MYR.

&#91;embedded content: Entity relationship diagram · 10 tables\]

A user links to deals twice, once as seller and once as buyer; each deal has at most one shipment and one dispute.

| Table | Key columns | Relationships |
| --- | --- | --- |
| users | id, name, email (unique), phone, password, role (user / admin), verification\_status (unverified / pending / verified / rejected), account\_status (active / flagged / suspended), stripe\_account\_id | Has many verifications; seller or buyer of many deals |
| verifications | id, user\_id, full\_name, ic\_number, ic\_front\_path, ic\_back\_path, face\_video\_path, liveness\_challenge, status, reject\_reason, reviewed\_by, reviewed\_at | Belongs to user; reviewed\_by → users (admin) |
| deals | id, code (unique, 6 chars), creator\_id, seller\_id (nullable), buyer\_id (nullable), title, description, category, item\_condition, price, inspection\_days, status, stripe\_checkout\_session\_id, stripe\_payment\_intent\_id, stripe\_transfer\_id, stripe\_refund\_id, accepted\_at, paid\_at, shipped\_at, completed\_at | creator\_id, seller\_id and buyer\_id → users; the role the creator did not take stays empty until someone joins |
| deal\_photos | id, deal\_id, path | Belongs to deal |
| shipments | id, deal\_id (unique), courier, tracking\_number, proof\_photo\_path, shipped\_at | One per deal |
| disputes | id, deal\_id (unique), raised\_by, reason, description, seller\_response, status (open / resolved), decision (refund / release), decision\_reason, decided\_by, decided\_at | One per deal; raised\_by, decided\_by → users |
| dispute\_evidence | id, dispute\_id, user\_id, path | Belongs to dispute and uploader |
| transaction\_events | id, deal\_id, actor\_id (null = system or Stripe), from\_status, to\_status, note, created\_at | Belongs to deal; audit history |
| stripe\_events | id, stripe\_event\_id (unique), type, processed\_at | Stops the same webhook being processed twice |
| moderation\_actions | id, user\_id, admin\_id, action (flag / unflag / suspend / unsuspend), reason, dispute\_id (nullable), created\_at | Belongs to user; admin\_id → users; optional link to the dispute that caused it |

## 8. Screens and pages

The Android app needs 14 screens and the admin web needs 6 pages.

**Android app (buyer and seller)**

| No. | Screen | Main content |
| --- | --- | --- |
| A1 | Splash / Login | Email, password, link to register |
| A2 | Register | Name, email, phone, password |
| A3 | Home | Verification banner, My deals list (as buyer / as seller tabs), Create deal and Join deal buttons |
| A4 | Verify Identity | Full name, IC number, IC front, IC back, face video recording with challenge prompts, status |
| A5 | Payout Setup (seller) | Button that opens Stripe Connect onboarding; shows Ready once done |
| A6 | Create Deal | I am the Buyer / Seller choice, title, category, condition, price, description, up to 5 photos, inspection days |
| A7 | Deal Created | 6-character deal code and Share button |
| A8 | Join Deal | Enter code, see deal summary, the other party's verified badge (or a Flagged warning) and the role you will take, Accept |
| A9 | Deal Detail | Item info, status timeline, the one action button for the current user and state |
| A10 | Payment Result | Waiting for confirmation, then Funds Held |
| A11 | Mark as Shipped | Courier, tracking number, proof photo |
| A12 | Confirm Received | Item OK confirmation dialog |
| A13 | Raise / Respond to Dispute | Reason, description, evidence photos |
| A14 | Profile | Details, verification badge, logout |

**Admin web (Filament)**

| No. | Page | Main content |
| --- | --- | --- |
| W1 | Login | Admin email and password |
| W2 | Dashboard | Counts: pending verifications, open disputes, funds held, completed deals, flagged users |
| W3 | Verifications | Queue with filter; detail shows the IC images and plays the face video, Approve and Reject with reason |
| W4 | Transactions | All deals with status filter; detail shows parties, Stripe ids and status history |
| W5 | Disputes | Open disputes; detail shows both sides' evidence, Refund or Release with reason |
| W6 | Users | List of users with verification and account status; Flag, Suspend, Unflag, Unsuspend with reason; moderation history |

## 9. API endpoints

The Android app talks to 19 JSON endpoints under `/api`; all except register, login and the Stripe webhook need a Sanctum bearer token.

| Method | Endpoint | Purpose | Who |
| --- | --- | --- | --- |
| POST | /api/register | Create account | Anyone |
| POST | /api/login | Get token | Anyone |
| POST | /api/logout | Revoke token | User |
| GET | /api/me | Profile and verification status | User |
| POST | /api/verification | Submit IC images and face video (multipart) | User |
| GET | /api/verification | Latest request status and reason | User |
| POST | /api/payout/onboard | Get Stripe Connect onboarding link | Seller |
| GET | /api/deals | My deals (as buyer and as seller) | User |
| POST | /api/deals | Create deal with photos and the creator's role (buyer or seller) | Verified user |
| GET | /api/deals/{id} | Deal detail and status timeline | Seller or buyer of the deal |
| GET | /api/deals/code/{code} | Preview deal before joining | Verified user |
| POST | /api/deals/{id}/accept | Join and accept the open role (buyer or seller) | Verified user |
| POST | /api/deals/{id}/cancel | Cancel before payment, or seller cancels before shipping | Seller or buyer |
| POST | /api/deals/{id}/pay | Create Stripe Checkout session, return URL | Buyer |
| POST | /api/deals/{id}/ship | Courier, tracking, proof photo | Seller |
| POST | /api/deals/{id}/confirm | Confirm received, triggers release | Buyer |
| POST | /api/deals/{id}/dispute | Raise dispute with evidence | Buyer |
| POST | /api/disputes/{id}/respond | Seller response and evidence | Seller |
| POST | /api/stripe/webhook | Receive Stripe events (signature checked) | Stripe |
| PUT, DELETE | /api/me/location | Send the GPS position once; the server saves only "Town, State" (added later, see section 11) | User |

Admin actions (approve, reject, refund, release) run inside the Filament web pages, so they need no public API.

## 10. Design decisions and changes from the proposal

The design keeps the proposal's three modules and escrow lifecycle but changes the stack and trims the scope to what the demo needs. These changes should be agreed with the supervisor and reflected in the FYP1 report.

| Area | Proposal | This design | Reason |
| --- | --- | --- | --- |
| Mobile app | React Native + TypeScript | Kotlin + Jetpack Compose | Team choice; native Android |
| Backend | Python FastAPI | Laravel | Team already knows Laravel; one project gives API and admin web |
| Admin dashboard | Separate React app | Filament inside Laravel | Fewer projects, faster to build |
| Database | PostgreSQL | MySQL | Default with Laravel and common hosting |
| Payment provider | Razorpay Curlec first, Stripe as alternative | Stripe test mode first, provider adapter kept | Test mode is usable immediately; Curlec can be added behind the same adapter |
| Lifecycle | 11 steps incl. reconciliation | 9 states, full refund or full release only | Smaller scope for a working demo |
| Security | Full list in section 5.10 | Core only: token auth, verified-only actions, server-side state rules, webhook signature, no card data stored | Focus on a working flow |
| Location (added later) | Not in the proposal | Mandatory GPS location, shown as "Town, State" only (section 11) | A typed location could say anything, so the other party could not trust it |

**Open items**

- [x] Confirm the stack change with the supervisor
- [x] Create a Stripe account and enable Connect in test mode
- [x] Decide what happens if the buyer never confirms: the money is released automatically when the
  inspection period ends with no dispute; if the seller never ships, the buyer is refunded automatically
  5 days after payment (scheduled job `deals:process-deadlines`, every 15 minutes)
- [x] Decide the hosting for the demo backend: the laptop runs the backend and a Cloudflare Tunnel gives it the public HTTPS address https://trustbridge.motoride.site (Stripe webhooks go to a test-mode endpoint on that address)

## 11. Location: mandatory GPS, town and state only

Buyers and sellers of high-value items want to know roughly where the other person is (same town, or
another state that needs a courier). The first version let users type their area, but typed text can say
anything, so it could not be trusted. The location now comes from the phone's GPS and cannot be typed.

**Flow**

1. Every time the app opens (a new session), after logout, and when it returns after more than 60 minutes,
   a full-screen location step covers the app (`LocationGate.kt`). It runs by itself; the user only has to
   allow the permission the first time.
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
| At most 10 location updates per hour | Server: route rate limit |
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
