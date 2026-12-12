# TrustBridge – Full Project Audit (read-only)

Date: 30 Nov 2026 · Branch: `unboxing-video` @ `cdb650a` · Auditor: Claude Code

## 0. How this audit was done

- **Read-only.** No source, config, database record, dependency or Git state was changed. Probe tests (to confirm
  findings) were written in a scratch folder outside the repo and ran only against the test database `trustbridge_test`.
- **Inputs:** backend (131 PHP files in `app/`, 37 migrations, routes), Android (74 Kotlin files), 42 backend + 19
  Android test files, `CLAUDE.md`, `docs/DESIGN.md`, `docs/TESTING.md`, `docs/architecture/`, the Software Test Plan
  (`docs/software testing/output/STP_TrustBridge.docx`), CI workflow.
- **Tools:** graphify knowledge graph (`graphify-out/GRAPH_REPORT.md`: 3,431 nodes, 185 communities; most-connected
  `Deal`, `User`, `BusinessRuleException`, `Dispute`), Android lint, PHPUnit, Gradle, custom scans. The Matt Pocock
  `domain-modeling` lens was used for the domain-language check (glossary vs code, section 7).
- **Not done (and why):** no line coverage (no pcov/Xdebug installed, verified with `php -m`; installing was not
  allowed), no device/emulator run (camera, GPS, TalkBack need hands-on testing), no load test.

### Actual test results (this run)

| Suite | Command | Result |
| --- | --- | --- |
| Backend | `php artisan test` | **513 passed, 0 failed, 0 skipped, 6,680 assertions, 13.1 s** |
| Android unit | `./gradlew testDebugUnitTest` (and `--rerun`) | **104 passed, 0 failed, 0 skipped** (Gradle reported the task up to date: the inputs had not changed since the last full run) |
| Android lint | `./gradlew lintDebug` | 0 errors; 29 warnings (10 GradleDependency, 7 UseKtx, 5 AutoboxingStateCreation, 2 ModifierParameter, 2 AGP version, 1 each InlinedApi, MissingFirebaseInstanceTokenRefresh, NewerVersionAvailable, DataExtractionRules); **0 unused resources** |
| Audit probes | 4 probe tests (scratch folder) | 4/4 reproduced the behaviour described in H-01, M-01, M-02, M-03 |

## Status (updated 1 Dec 2026)

| Phase 1 item | Status | Change |
| --- | --- | --- |
| H-01 auto-release vs dispute | **Fixed** | `PaymentService::autoRelease` requires the locked deal to be SHIPPED; test `DeadlineTest::test_auto_release_racing_a_dispute_does_not_release` (fails without the fix) |
| M-01 buyer Confirm vs dispute | **Fixed** | `PaymentService::releaseToSeller` (buyer) checks SHIPPED and the unboxing video on the locked row; test `PaymentTest::test_buyer_confirm_racing_their_own_dispute_does_not_release` (fails without the fix) |
| H-02 unboxing video lost | **Fixed in code, needs the manual check** | `UnboxingVideoScreen.kt`: orientation locked while shown; a recording stopped by leaving the app (`ERROR_SOURCE_INACTIVE`) is kept and can be uploaded; Back asks "Discard the video?"; warning text. Check on the emulator with TC49-TC51 in `TESTING.md` |
| M-05 stale test docs | **Fixed** | `TESTING.md`: 515 / 104 tests, per-file counts, `AdminFileAccessTest` row, race tests in the transition and limits sections, unboxing test cases TC43-TC52 for the STP; CI job label no longer has a count. The STP .docx itself was not edited: copy TC43-TC52 into it |
| L-08 oversized files (part 1) | **Fixed for `DisputeService`** | Split into `DisputeService` (raise, respond, resolve, evidence; 439 -> 263 lines), `ReturnService` (refund after return) and `PoliceHoldService`; photo storing shared in `Services/Concerns/StoresDisputePhotos`. No behaviour change: 515 tests pass. The 4 other files are still open |
| L-11 personal files in Git | **Fixed** | `docs/software testing/` unstaged and added to `.gitignore` (files kept on disk) |

Phases 2-4 are still open.

## 1. Executive summary

TrustBridge is in good shape for an FYP. The core design is sound: one state machine with row locks, Gates checked
in Filament and again in the services, a verified-and-de-duplicated Stripe webhook, idempotency keys, an exhaustive
state-transition test (17 allowed + 104 refused moves), and documented mutation testing. **No Critical findings.**

The main risks are:

1. **Concurrency on money release (H-01, M-01).** Under the row lock, the automatic release and buyer confirm do not
   re-check that the deal is still `SHIPPED`. Because `DISPUTED → COMPLETED` is a legal move (for admin decisions), a
   dispute that commits in the gap can be overridden. **Reproduced.** The fix is one line each.
2. **The unboxing video can be lost after the parcel is opened (H-02)** if the phone rotates or the app goes to the
   background mid-recording. This hurts the new feature exactly when it matters.
3. **Documentation and test-plan drift (M-05, M-06):** test counts, the STP and the CI label are out of date, and
   boundary-value tests are missing for the main limits.

| Severity | Count |
| --- | ---: |
| Critical | 0 |
| High | 2 |
| Medium | 7 |
| Low | 11 |
| Informational | 6 |

## 2. Findings

Each finding lists: severity · file:line · evidence · root cause · impact · fix · testing · confidence.

### HIGH

#### H-01 Automatic release can pay out a deal that was just disputed
- **Where:** `backend/app/Services/PaymentService.php:160-173` (`autoRelease`), `DealStateMachine.php:35` (`DISPUTED → COMPLETED` allowed), `DeadlineService.php:58-65`.
- **Evidence:** `DeadlineService` loads SHIPPED deals first, then calls `autoRelease($deal)` for each one. Under the
  lock, the closure only checks `isWithinInspectionPeriod()`, never `$locked->status`. Probe 1: a stale SHIPPED copy
  plus a DB row that is DISPUTED with an open dispute → after `autoRelease`, **deal = COMPLETED, dispute = open**.
- **Root cause:** the transition table is shared by admin decisions (DISPUTED → COMPLETED is legal for them), and the
  system path relies on the earlier query instead of the locked row. The class comment ("a dispute raised at the same
  moment wins") is not true for this order of events.
- **Impact:** money is released to the seller while a dispute is open. This breaks the promise that "a dispute freezes
  the money". It leaves inconsistent data (COMPLETED deal with an open dispute), and the admin's later decision fails
  with `INVALID_TRANSITION`. Window: a dispute that passed its inspection check just before the deadline and committed
  after the deadline run read the list. The run also makes Stripe calls earlier in the same loop, which widens the window.
- **Fix:** inside the `autoRelease` closure add `if ($locked->status !== Deal::STATUS_SHIPPED) throw new BusinessRuleException(..., 'INVALID_TRANSITION');`.
  Consider also adding an optional `$expectedFrom` parameter to `transition()` so every caller can state the status it expects.
- **Testing:** a feature test like probe 1 (stale copy + DB DISPUTED → expect exception, deal stays DISPUTED); keep `DeadlineTest::test_disputed_deal_is_never_auto_released`.
- **Confidence:** High (reproduced).

#### H-02 Unboxing video is lost on rotation, incoming call or app switch after the parcel is opened
- **Where:** `android/.../ui/deals/UnboxingVideoScreen.kt:129-134` (state in `remember`), `:155-165` (`onDispose` stops the recording and deletes `videoFile` unless uploading), `:180-191` (a Finalize error → file deleted); `AndroidManifest.xml:33-38` (no orientation lock or `configChanges`; no `requestedOrientation` anywhere in the code).
- **Evidence:** code reading. A configuration change recreates the activity, so `remember` state is lost and
  `onDispose` deletes the file. The camera is bound to the lifecycle, so going to the background stops the source and
  the Recorder finalizes with an error, and the code deletes the file and shows "Recording failed".
- **Root cause:** recording state lives only in the composable, and any Finalize error is treated as "delete".
- **Impact:** the buyer has already opened the parcel and cannot record a genuine unboxing again. Without a video they
  cannot dispute (they can only confirm, or wait for auto-release). This is the main purpose of the feature. The same
  pattern exists in `FaceVideoRecorder.kt`, but there the impact is low (15 s, can redo).
- **Fix:**
  - Lock this screen to portrait (set `requestedOrientation` while it is shown) or keep the state in the ViewModel.
  - On a Finalize error other than "no data", keep the partial file: CameraX normally leaves a playable file when the
    source becomes inactive. Offer "Upload what was recorded".
  - Warn the user before starting: "Do not switch apps or take calls".
- **Testing:** manual on the emulator: rotate mid-recording; press Home mid-recording; simulate an incoming call
  (`adb emu gsm call`). Expect the video to be kept or clearly recoverable.
- **Confidence:** Medium-High (from code; not run on a device in this audit).

### MEDIUM

#### M-01 Buyer Confirm can release a deal that is already DISPUTED
- **Where:** `DealController.php:162` (status check on the unlocked copy), `PaymentService.php:139-150` (`releaseToSeller`: no status check under the lock; the unboxing check also uses the unlocked copy).
- **Evidence:** probe 2: a stale SHIPPED copy with the DB row DISPUTED → `releaseToSeller(buyer)` → **COMPLETED**.
- **Root cause:** same as H-01.
- **Impact:** a buyer double action (Report a problem on one phone, Confirm on another, or a slow network retry)
  releases money during their own dispute and leaves an open dispute behind. Lower than H-01 because only the buyer
  can trigger it.
- **Fix:** in `releaseToSeller`, when the actor is the buyer, pass a closure that requires `$locked->status === SHIPPED`
  and re-checks the unboxing video on the locked row.
- **Testing:** a feature test like probe 2.
- **Confidence:** High (reproduced).

#### M-02 A Stripe refund still "pending" is treated as final; refund failures are never heard
- **Where:** `PaymentService.php:225` (accepts `succeeded` and `pending`), `StripeWebhookController.php:34-39` (no `charge.refund.updated` / `refund.failed`).
- **Evidence:** probe 3: refund status `pending` → deal REFUNDED.
- **Impact:** if Stripe later fails the refund (possible with some payment methods), the deal shows REFUNDED but the
  buyer has no money, and nobody is told.
- **Fix:** handle `charge.refund.updated` (status `failed`) in the webhook. Mark the deal for admin attention (inbox +
  Filament badge), or store `stripe_refund_status`.
- **Testing:** a webhook test with a signed `charge.refund.updated` failed event → admin flag set.
- **Confidence:** High for the behaviour. Real-world likelihood in test-mode card payments is low.

#### M-03 The deal list grows by about 6 queries per finished deal (N+1)
- **Where:** `DealController.php:39-47` → `DealResource` / `Deal::actionsFor` / `canBeReviewedBy` (`Deal.php:262-267`).
- **Evidence:** probe 4: `GET /api/deals` takes **12 queries with 1 completed deal and 66 with 10**. Per deal:
  - 2× party rating `AVG(rating)`
  - 1× `reviews exists`
  - 1× `deal_chat_reads`
  - 1× unread `deal_messages` count
  - 1× `disputes exists`
- **Impact:** the Home and Deals lists slow down as a user's history grows (20 deals ≈ 120 queries). This is fine at
  demo scale and visible at real scale.
- **Fix:**
  - `withAvg`/`withCount` for ratings and unread counts.
  - `withExists` for the reviewer's own review and the dispute.
  - Eager-load `dispute` and `reviews`.
- **Testing:** extend `UnboxingVideoTest::test_deal_list_loads_shipments_in_one_query` into a query-count test with
  10 mixed deals (constant count).
- **Confidence:** High (measured).

#### M-04 The "in-app only" unboxing rule is enforced on the phone only
- **Where:** `DealController.php:177-179` (accepts any mp4/mov/3gp ≤ 60 MB), `DealService.php:210-253`.
- **Evidence:** the server cannot tell an in-app recording from a gallery or edited clip uploaded with Postman. The app
  also lets the buyer "Record again" any number of times before uploading.
- **Impact:** a dishonest buyer can upload a staged video. The admin should treat the video as strong evidence, not proof.
- **Fix:** document this limit in `DESIGN.md` section 19 and in the viva. Optionally, read the MP4 creation time
  server-side (must be after `shipped_at`) as a weak extra check.
- **Testing:** an API test that a non-video file is refused (already covered), plus the optional creation-time check.
- **Confidence:** High.

#### M-05 Test documentation and the Software Test Plan are out of date
- **Where:**
  - `docs/TESTING.md:3` says "492 backend tests and 103 Android"; actual: 513 / 104.
  - `TESTING.md:34` says `UnboxingVideoTest` has 14 tests; actual: 16.
  - `AdminFileAccessTest` (5 tests) is not listed.
  - `.github/workflows/tests.yml:12` labels the job "367 tests".
  - The STP (`docs/software testing/output/STP_TrustBridge.docx`, v1.0 dated 20/11/2026) has 42 TCs and 42 UCs but
    **no unboxing-video test cases** (the feature was added after it).
- **Impact:** examiners compare the numbers. Stale counts weaken the testing chapter, and the new feature has no
  traceable test case.
- **Fix:** update the counts. Add `AdminFileAccessTest` and the 2 new unboxing tests to `TESTING.md`. Add STP test
  cases for unboxing (see catalogue TC-U*). Make the CI label generic ("Backend (Laravel)").
- **Testing:** none (documentation).
- **Confidence:** High.

#### M-06 No boundary-value tests for the main limits
- **Where:** `DealApiTest.php:110-121` checks invalid input in one request (`price 1.00`, `inspection_days 30`). There
  are no tests at the edges.
- **Evidence:** grep found no tests for:
  - price 2.00 / 1.99 / 100000 / 100000.01
  - inspection 1 / 14 / 0 / 15
  - 5 vs 6 photos
  - a video at 60 MB vs 60 MB + 1 KB
  - an action exactly at `inspectionEndsAt` (the code uses `lessThanOrEqualTo`, `Deal.php:273`)
  - dispatch, return and return-check deadlines exactly at the limit
- **Impact:** an off-by-one (for example `<` vs `<=`, or a changed validation rule) would not be caught. Examiners
  look for BVA explicitly.
- **Fix:** add data-provider tests (see catalogue TC-B*).
- **Confidence:** High.

#### M-07 Requirements are not traceable by ID
- **Where:** `docs/DESIGN.md` has no FR IDs (grep `FR` = 0). The STP uses UC01-UC42 and TC01-TC42 but no FR IDs.
  `TESTING.md` maps core rules and transitions to tests, but not requirements.
- **Impact:** the "requirement → test" chain that the examiner asks for has to be rebuilt by hand.
- **Fix:** add an FR table (FR-01…) to DESIGN.md, mapped to UC → TC → PHPUnit test. The transition table in
  `TESTING.md` already provides most of the right column.
- **Confidence:** High.

### LOW

| ID | Finding | Where / evidence | Fix | Confidence |
| --- | --- | --- | --- | --- |
| L-01 | Stripe calls run inside DB transactions with the row locked. If the commit fails after Stripe succeeded, Stripe has refunded but the deal still shows held. Mitigated: a retry uses the same idempotency key within 24 h | `PaymentService.php:61-78, 205-231`; `DisputeService.php:298-333` | Keep, but document it. Optionally record a `refund_requested` timeline note before calling Stripe | High |
| L-02 | A failed (not errored) Stripe refund is cached by idempotency key `…-refund` for 24 h, so the deadline job retries every 15 min and gets the same failure | `Deal.php:185-188`, `DeadlineService.php:155-169` | After `REFUND_FAILED`, alert an admin instead of silent retries | Medium |
| L-03 | Raising a dispute re-checks the inspection period only before the lock, so a request that started in time can commit slightly after the deadline | `DisputeService.php:198-229` | Re-check `isWithinInspectionPeriod()` inside the transition closure | High |
| L-04 | Uploading near the deadline: the server checks after the whole upload is received, so a slow 40 MB upload that ends after the deadline is refused and the buyer loses the right to dispute | `DealService.php:220, 233` | Tell the app the deadline is near; optionally accept uploads that started before the deadline (grace minutes) | Medium |
| L-05 | 401 (expired or revoked token) is handled only on Home and `/me`; other screens show the raw "Unauthenticated." | `HomeScreen.kt:123`, `AuthRepository.kt:59` | A global 401 handler (interceptor → session event → Login) | High |
| L-06 | `safeApiCall` catches only `HttpException` and `IOException`; a JSON shape error (`SerializationException`) would crash the coroutine. Mitigated by `ignoreUnknownKeys` and `explicitNulls=false` | `ApiResult.kt:25-41`, `ApiClient.kt:17-20` | Also catch `SerializationException` → `ApiResult.Error` | Medium |
| L-07 | Misleading test: `test_rule7_retrying_a_failed_refund_uses_the_same_key` cannot prove both tries used the same key, because the fake throws before recording the first call | `CoreRulesTest.php:110-125`, `FakePaymentGateway.php:43-56` | Record the call (with key) before `maybeFail()`, then assert 2 calls with equal keys | High |
| L-08 | Oversized files make review harder: `VerifyIdentityScreen.kt` 509, `TrustBridgeNavHost.kt` 494, `ProfileScreen.kt` 451, `DisputeService.php` 439, `UserInfolist.php` 388 lines | `wc -l` | Split like `DealDetailScreen` (ViewModel / sections / dialogs). Split `DisputeService` into Dispute, Return and PoliceHold services | High |
| L-09 | Login token stored in plain DataStore (not encrypted) | `TokenStore.kt:12-39` | Acceptable with `allowBackup=false`; mention it, or use EncryptedFile/Keystore | High |
| L-10 | Accessibility not verified: 36 `Icon(…, null)` (mostly decorative next to text), 11 `clickable` without a `Role`, no TalkBack test | grep counts | Run TalkBack and Accessibility Scanner on the main flows; add `Role.Button` and descriptions where an icon is the only label | Low |
| L-11 | The files in `docs/software testing/` (PDF/DOCX with student names and IDs) are staged in Git, while earlier commit `1e1ce46` says FYP report files stay out of Git | `git status` | Unstage and add to `.gitignore` if the repo is (or may become) public | High |

### INFORMATIONAL

| ID | Note | Where |
| --- | --- | --- |
| I-01 | Signed file links are bearer URLs for 60 min: a forwarded link opens a police report or the unboxing video without login. This is by design and documented | `SignedLink.php:17`, `DealFileController.php:20-24` |
| I-02 | Rolling back migration `2026_11_19_000004` fails if any deal is in a RETURN_* status (the enum shrinks) | `…000004_add_return_after_refund_decision.php:45-55` |
| I-03 | `transaction_events` cascade-delete with the deal: the audit trail is lost if a deal is ever deleted (no code deletes deals today) | `…000007_create_transaction_events_table.php:16` |
| I-04 | 195 hard-coded `Text("…")` strings and 1 entry in `strings.xml`: no Malay translation possible without refactoring | grep |
| I-05 | Money captured but "ignored" by the webhook (amount or session mismatch) is only logged. No admin queue and no automatic refund | `PaymentService.php:99-104` |
| I-06 | Suspended users can still ship, confirm, dispute and chat on existing deals. This is intended and documented (`routes/api.php:94-122`) | `CLAUDE.md`, routes |

## 3. Audit by category (what was checked, what passed)

### 3.1 Architecture
- **Separation of concerns:**
  - **Good:**
    - Controllers validate input.
    - Services enforce the rules ("is THIS user allowed").
    - `DealStateMachine` enforces the moves, the lock and the timeline.
    - Gates are defined in one place, the `AppServiceProvider` Gates.
    - Stripe sits behind `PaymentGateway`.
  - **Weak spot:** see H-01/M-01. The callers, not the state machine, decide which "from" status they expect.
- **Dependencies (graphify):** `Deal` has 297 links and `User` 250, which is expected for the domain. There are no
  circular service dependencies:
  - `DisputeService` → `PaymentService` → `DealStateMachine`
  - `DealService` → `PaymentService`
- **Duplication:** fixed earlier on this branch (ReadOnlyResource, SignedLink, Multipart, BrandHeader). The dead-code
  scan found 0 unused classes, methods, routes, views or resources, and 2 unused imports (since removed).
- **Complexity / size:** see L-08.

### 3.2 Business logic
- **Lifecycle:**
  - All 11 statuses and 17 moves match `CLAUDE.md`, `DESIGN.md` §4 and `DealStateMachine::TRANSITIONS`.
  - Final states have no way out (tested).
- **Rules verified in code:**
  - Rule 1: roles are per deal; the creator cannot join their own deal (checked under the lock).
  - Rule 2: verified and not suspended (middleware + tests).
  - Rule 3: payout is required for the seller role.
  - Rule 4: every status change goes through the state machine; `Deal::$fillable` excludes `status` and the Stripe ids.
  - Rule 5: only the signed and de-duplicated webhook marks a deal paid, after checking the amount, currency and session.
  - Rule 6: the seller never releases (checked twice).
  - Rule 7: idempotency keys are used.
  - Rule 8: no card data is stored (tested).
- **Unboxing:**
  - Checked on the server before buyer confirm and dispute.
  - Admin decisions and auto-release are exempt.
  - A late confirm without the video is allowed.
  - The upload is race-safe (fixed `cdb650a`).
  - Gaps: H-02, M-04, L-04.
- **Decision table, buyer on a SHIPPED deal (from `Deal::actionsFor`, `Deal.php:317-321`):**

  | Video uploaded | Within inspection | Actions offered | Server allows |
  | --- | --- | --- | --- |
  | No | Yes | record_unboxing | upload; confirm ✗; dispute ✗ |
  | No | No | confirm | confirm ✓ (no video needed); upload ✗; dispute ✗ |
  | Yes | Yes | confirm, dispute | both ✓ |
  | Yes | No | confirm | confirm ✓; dispute ✗ |

  The UI hints and the server rules agree in all four cases.
- **Disputes and returns:**
  - A second-round `refund_after_return` is refused.
  - The return deadlines are re-checked under the lock (`releaseNotReturned` is safe because `RETURN_SHIPPED → COMPLETED` is not a legal move).
  - The police hold keeps the money held.
  - Admin money actions all go through services that check `move-money`: `resolve`, `holdForPolice`, `askForEvidence`, `recordSellerPayout`.
- **Edge cases found:** H-01, M-01, L-03, L-04, I-05.

### 3.3 Software testing
- **Strengths:**
  - Exhaustive state-transition testing (`DealStateMachineTest`: 17 allowed + 104 refused + final states + rollback).
  - Core-rule tests.
  - Webhooks are signed exactly like Stripe signs them.
  - A fake gateway records idempotency keys.
  - End-to-end deal tests.
  - Time travel for deadlines.
  - **Mutation checks are documented** (`TESTING.md` "deliberate bug" table).
  - The new admin file-access matrix test.
- **Techniques present:** state transition (strong); equivalence partitioning (valid/invalid classes per endpoint);
  decision table (roles × gates in `AdminRolesTest` and `AdminFileAccessTest`); regression (513 tests in CI).
- **Gaps:**
  - Boundary values (M-06).
  - Concurrency is only simulated with stale copies (H-01/M-01 show why this matters).
  - No Android UI or instrumented tests (there is no `src/androidTest` folder). Screens, camera, GPS and biometrics are manual only.
  - No coverage figure (no driver; not fabricated here).
  - One misleading test (L-07).
- **False positives:** none found apart from L-07. Many `->assertOk();` lines (99) are followed by database or state
  assertions in the same test (sampled; not counted as weak).

### 3.4 Android
- **Lifecycle and state:** form state lives in ViewModels (it survives rotation); the camera screens keep it in `remember` (H-02).
- **Navigation:** Deal Detail reloads on resume (`LifecycleResumeEffect`), which is correct after Stripe.
- **Network:**
  - 15 s connect and 60 s read/write timeouts.
  - Readable offline message.
  - 401 handled only on Home (L-05).
  - Parse errors not caught (L-06).
- **Permissions:** camera is asked at the point of use with a retry; location is PRECISE and mandatory with mock
  detection (`LocationGate.kt`); notifications are asked on Home.
- **Security:**
  - `allowBackup=false`.
  - Cleartext only to `10.0.2.2`, `localhost` and `127.0.0.1`.
  - The FileProvider shares only `verification/` and `receipts/`.
  - HTTP logging is off in release.
  - Biometric guard on Pay, Release and Save bank account.
- **Memory / leaks:** camera providers are unbound in `onDispose`; no static `Context` holders were found by grep.
  No LeakCanary run.
- **UI consistency:** shared `Brand.kt` and `Money.kt` components; the one-filled-button rule is unit-tested (`PrimaryActionTest`).
- **Accessibility / i18n:** L-10, I-04.
- **Performance:** the list cost is on the server side (M-03).

### 3.5 Database
- **Schema:**
  - Money is stored as `DECIMAL(10,2)`.
  - Statuses are MySQL enums that match the code.
  - UNIQUE on `deals.code`, `stripe_checkout_session_id`, `stripe_events.stripe_event_id`, `shipments.deal_id`,
    `disputes.deal_id`, `reviews(deal_id, reviewer_id)` and `deal_chat_reads(deal_id, user_id)`.
- **Referential integrity:**
  - Foreign keys on every relationship.
  - Deliberate no-FK on logs that must outlive users (`ic_access_logs`, `authority_requests`, `account_deletions`).
  - Restrict on users with deals (deletion is anonymised instead).
- **Indexes:**
  - `deals.status`, plus the FK indexes on buyer, seller and creator.
  - `inbox_messages(user_id, created_at)` and `deal_messages(deal_id, id)`.
  - None missing for the current queries (the list issue is query count, not indexing).
- **Atomicity and concurrency:**
  - Every status change runs in a transaction with `lockForUpdate`.
  - Webhook event and effect are saved in one transaction.
  - `recordSellerPayout` uses a conditional UPDATE (safe against two admins).
  - Gaps: H-01, M-01, L-01.
- **Migrations:** consistent and in order (37); I-02.

### 3.6 Cross-platform consistency
- **Actions:** all 13 `available_actions` values (cancel, pay, ship, record_unboxing, confirm, dispute, respond,
  answer_request, police_upload, return, confirm_return, return_problem, review) are handled in `DealActions.kt`.
  10 of them also appear in `ActionItems.kt`; `cancel`, `dispute` and `return_problem` are intentionally not Home items.
- **Statuses:** all 11 statuses appear in the Android code.
- **API contract:**
  - Every `/api` route is either called by `ApiService.kt` or handed out as a signed link; the webhook is called by Stripe.
  - 6 response fields are parsed but never shown (harmless).
- **Errors:** the backend returns 409 with an `error_code` and a readable message, and Android shows the message.
  Only `NOT_VERIFIED` and `UNBOXING_ALREADY_UPLOADED` are handled specially.
- **Security enforcement:** every app-side rule is repeated on the server (verified with the route middleware and
  service checks). The admin web uses the same Gates as the services.

### 3.7 Documentation
- **Good:**
  - `CLAUDE.md`, `DESIGN.md` (19 sections) and the ADRs (8) match the code for statuses, transitions, unboxing,
    payout, roles and file access.
  - `TESTING.md` has rule→test and transition→test maps, the known limits, and the real Stripe checks.
- **Out of date:** M-05.
- **Missing:** FR IDs (M-07); a short demo runbook (see section 6).
- **Domain language (glossary lens):** the code uses Release, Refund, Deal and Dispute as `GLOSSARY.md` defines them;
  "Transactions" appears only as the admin menu label, as the glossary notes. No conflicts found.

## 4. Prioritised remediation roadmap

| Phase | When | Items | Effort |
| --- | --- | --- | --- |
| 1. Before the demo / viva | Now | **H-01, M-01** (two status guards + 2 tests); **H-02** (lock portrait, keep the partial video, warning text) + manual test; **M-05** (counts, STP unboxing cases); L-11 (unstage personal docs) | ~1 day |
| 2. Testing chapter | Next | **M-06** boundary tests, **M-07** FR traceability table, L-07 test fix, L-03 re-check under the lock | 1-2 days |
| 3. Robustness | After | **M-02** refund-failed webhook, **M-03** N+1, L-05 global 401, L-06 parse errors, L-02 refund-failure alert | 1-2 days |
| 4. Nice to have | Optional | L-08 file splits, L-10 accessibility pass, I-04 strings.xml, M-04 creation-time check, L-01 note | as time allows |

## 5. Missing test case catalogue

| ID | Technique | Scenario | Expected |
| --- | --- | --- | --- |
| TC-C01 | State transition / concurrency | `autoRelease` on a stale SHIPPED copy, DB row DISPUTED | Exception; deal stays DISPUTED; dispute open |
| TC-C02 | Concurrency | Buyer `releaseToSeller` on a stale SHIPPED copy, DB row DISPUTED | Exception; deal stays DISPUTED |
| TC-C03 | Concurrency | Dispute raise whose inspection check passed, committing after the deadline | Refused (after L-03 fix) |
| TC-B01 | BVA | price 2.00 / 1.99 | 201 / 422 |
| TC-B02 | BVA | price 100000.00 / 100000.01 | 201 / 422 |
| TC-B03 | BVA | inspection_days 1, 14 / 0, 15 | 201 / 422 |
| TC-B04 | BVA | photos 5 / 6; photo 5120 KB / 5121 KB | 201 / 422 |
| TC-B05 | BVA | unboxing video 61440 KB / 61441 KB | 200 / 422 |
| TC-B06 | BVA | dispute and upload exactly at `inspectionEndsAt` / +1 s | allowed / `INSPECTION_PERIOD_OVER` |
| TC-B07 | BVA | dispatch deadline exactly at `paid_at + 5 d` / +1 s | not refunded / refunded |
| TC-B08 | BVA | return due and return check exactly at the limit / +1 s | unchanged / auto action |
| TC-U01 | Decision table | The 4 rows of the buyer SHIPPED table (section 3.2), actions and server results | As in the table |
| TC-U02 | Negative | Unboxing upload of a JPEG renamed `.mp4` | 422 |
| TC-U03 | Manual (Android) | Rotate, press Home, or take a call mid-recording | Video kept or recoverable (after H-02 fix) |
| TC-U04 | Manual (Android) | Upload fails, then retry when the server already has the video | Treated as success, back to deal |
| TC-U05 | Access | Seller video URL before and after a dispute; admin roles on `unboxing-videos` | null → URL; all staff 404/200 |
| TC-P01 | Webhook | `charge.refund.updated` failed for a REFUNDED deal | Admin flag (after M-02 fix) |
| TC-P02 | Webhook | Paid session with a wrong amount | Deal unchanged + visible to admin (I-05) |
| TC-P03 | Performance | `GET /api/deals` with 10 mixed deals | Constant query count (after M-03 fix) |
| TC-A01 | Android unit | `safeApiCall` with a malformed JSON body | `ApiResult.Error`, no crash (after L-06 fix) |
| TC-A02 | Android | Any screen gets a 401 | Back to Login (after L-05 fix) |
| TC-A03 | Accessibility (manual) | TalkBack through Create deal → Pay → Confirm | Every control announced with a role |
| TC-R01 | Regression | Fixed `test_rule7`: 2 refund calls with equal keys | Pass |

## 6. FYP readiness assessment

| Area | Status | Notes |
| --- | --- | --- |
| Functionality | **Ready** | All flows built and tested; the unboxing feature is complete on both sides |
| Correctness of money rules | **Ready after Phase 1** | H-01/M-01 are rare races but easy for an examiner to ask about ("what if dispute and auto-release happen together?") |
| Automated testing | **Strong** | 513 + 104 passing, mutation evidence, exhaustive transitions; add BVA (M-06) for the testing marks |
| Documentation | **Nearly ready** | Update counts and STP (M-05); add FR traceability (M-07) |
| Demo risk | **Medium** | Needs on the day: `composer serve`, `php artisan schedule:work`, `stripe listen …` (or `./demo-start.sh` with the tunnel), seeded users, a phone or emulator with a back camera for unboxing (the emulator's virtual scene works), a PIN set for the biometric prompt, and GPS fed with `adb emu geo fix` |
| Viva explainability | **Good** | Comments explain the "why" in plain words; ADRs cover the big decisions; the split DealDetailScreen is easy to walk through |

**Overall:** ready for the FYP demonstration after Phase 1 (about a day of work). No Critical issues; two High issues
with small, well-understood fixes.
