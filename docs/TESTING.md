# TrustBridge – Testing

**515 backend tests and 104 Android unit tests, all passing** (PHPUnit 12 / Laravel 13 and JUnit 4, run on 1 Dec 2026).
Both run automatically on every push to GitHub (GitHub Actions, see `.github/workflows/tests.yml`).

## How to run

```bash
cd backend
php artisan test                         # everything (about 4 seconds)
php artisan test --filter=EndToEndTest   # one file
php artisan test --testdox               # readable list of every test

cd android
./gradlew testDebugUnitTest              # Android unit tests (plain Kotlin logic, no phone needed)
```

- Tests use their own MySQL database, `trustbridge_test` (see `phpunit.xml`), so they never touch
  the development data in `trustbridge`.
- Tests never call Stripe. `PaymentGateway` is replaced by `tests/Fakes/FakePaymentGateway.php`,
  which records what would have been sent to Stripe (amounts, idempotency keys).
- Webhooks are signed exactly like Stripe signs them (HMAC-SHA256), using a test secret
  (`tests/Concerns/SendsStripeWebhooks.php`), so the real signature check is exercised.
- Uploaded files go to a fake disk (`Storage::fake`), so tests leave no files behind.

## Test files

| File | Tests | What it covers |
| --- | ---: | --- |
| `DealStateMachineTest` | 124 | Every allowed move (17, incl. the 5 refund-after-return moves) works and is logged; every other from→to pair of the 11 states (104) is refused and changes nothing; final states; rollback |
| `DealApiTest` | 28 | Create, preview by code, accept, cancel, list, show, signed photo links, friendly message for a deal that no longer exists |
| `ModerationTest` | 24 | Flag / unflag / suspend / unsuspend rules, effect in the app, Users page, moderation from a dispute, dashboard counts and "Waiting on you" queue (per role, longest wait first) |
| `PaymentTest` | 18 | Pay (Checkout), confirm (release), seller cancel = refund, bank details (encrypted), recording seller payout; a buyer Confirm racing their own dispute does not release |
| `UnboxingVideoTest` | 16 | Compulsory unboxing video: buyer only, after shipping, once, inside the inspection period, video files up to 60 MB; confirm and dispute refused without it; auto-release and admin release still work; confirm without it after the inspection period; an upload racing the auto-release is refused; buyer sees it, seller only after a dispute; admin plays it on the Dispute and Transaction pages; reminder text; deal list loads shipments in one query |
| `ShipAndDisputeTest` | 15 | Ship (with optional serial no. / IMEI, checked and upper-cased), raise dispute (inspection period), seller response, signed evidence links |
| `ReturnFlowTest` | 13 | Refund after return: admin decision keeps the money held, buyer sends it back in time (only the buyer), seller confirms (refund with idempotency key) or reports a problem (admin decides again, no second return), not sent back = released, not checked = refunded, reminders once, seller can never release, admin page button and tab |
| `DetailRequestTest` | 7 | Details requests: stage 1 name from the IC + phone and the other party told, stage 2 only after stage 1 and with a police report, only an admin releases IC (IC photo link, IC access log), only parties of a paid deal, one pending, hidden after 30 days, rejection note, admin page approves, finance cannot open it |
| `DealChatTest` | 5 | Chat: both sides send text / photo (signed link), unread count and mark read, push without an inbox row, only parties and only after both joined, read-only after the deal ends, empty messages and more than 30/minute refused, admin reads it on the deal page |
| `DealAgreementTest` | 4 | Agreements: propose and accept (not your own), nothing moves by itself, system lines, one pending at a time, decline and withdraw (only the proposer), only during a dispute, admin sees "Both parties agreed" and the reason is pre-filled |
| `PoliceHoldTest` | 7 | Police hold: money stays held, both parties asked, report before result, each sees only own files, only parties and only on hold, reminder every 14 days to whoever has no result, deciding ends the hold, reviewer cannot hold or hold twice, admin page |
| `EvidenceRequestTest` | 7 | Ask for more evidence: both sides notified, each sees only its own question, answer once with photos, only the asked party, nothing after the decision, reviewer cannot ask, admin page |
| `AdminDisputeAndTransactionTest` | 15 | Admin refund / release, failed Stripe refund, Disputes and Transactions pages, record payout, admin-only files, serial no. / IMEI on the dispute page and searchable in both lists |
| `StripeWebhookTest` | 11 | Signature, duplicates, wrong amount / session / unpaid, expiry, delayed payment success/failure |
| `CoreRulesTest` | 10 | Gaps found in Step 8 (see below) |
| `AuthTest` | 10 | Register, login, logout, `/me`, cannot self-promote to admin |
| `VerificationApiTest` | 13 | IC + face video upload, one pending at a time, resubmit after rejection; IC photo check: match stored encrypted, the server decides a mismatch, unreadable keeps the reason, unknown reason refused, old apps without the check still work |
| `VerificationReviewTest` | 11 | Admin approve / reject, Filament page, private IC files, IC photo check shown (mismatch with the number read, could not be read and why) |
| `MiddlewareTest` | 6 | `identity.verified` and `not.suspended` |
| `EndToEndTest` | 6 | Whole deals from start to finish (see below) |
| `InboxTest` | 10 | Every notification is saved in the inbox (even with no device or a failing push, null deal / screen), inbox list (own messages, newest first, capped at 50), mark all read + unread count in `/me/summary`, wiped on account anonymisation, the deleted user's name replaced in other users' messages, guests refused |
| `PushNotificationTest` | 15 | Who is notified for each event, device registration, nothing sent on rollback, uninstalled phones, push failure never breaks an action |
| `AdminRolesTest` | 10 | Admin / reviewer / finance: pages, buttons, services refuse when bypassed, IC files, role changes, `admin:create` |
| `AdminFileAccessTest` | 5 | Private deal files per staff role (`DEAL_FILE_GATES`): every type × role allowed or refused, finance cannot open a stage-2 police report, normal users refused, links hidden for roles that may not open them |
| `RemindersReportsReceiptsTest` | 10 | 24-hour deadline reminders (once only), report a user + admin resolve, PDF receipt, tracking link |
| `ProfileTest` | 11 | Summary money, edit phone, name locked after verification, change password (other devices logged out), photo, public trust profile and who may see it |
| `ReviewTest` | 8 | Ratings after completed/refunded deals, once per party, average shown when joining, admin view |
| `DashboardChartsTest` | 3 | Deals-per-week and deal-outcome charts: numbers and rendering |
| `FcmPushSenderTest` | 4 | Firebase HTTP v1 message format (faked), invalid / temporary errors, log-only fallback |
| `DeadlineTest` | 14 | Auto-release after the inspection period, auto-refund when not shipped in time, retries, schedule; an auto-release racing a dispute does not release |
| `LocationAreaTest` | 11 | GPS -> "Town, State" on the server (Kajang, Putrajaya, deep Sarawak, Singapore refused), only the text is stored, typed areas refused, no fresh location = cannot create / join a deal, shown on deal + profile, removed on account deletion, failed tries outside Malaysia do not use up the 10 saves per hour, 11th save in an hour refused |
| `ReportPackAndAuthorityTest` | 8 | Police report pack (only for deals that went wrong, no personal data of the other party, signed per user), authority requests (admin only, required details, every export logged) |
| `GoogleIdTokenVerifierTest` | 7 | The real Google token check, with tokens signed by a test key served as Google's keys: good token, another app's token, wrong issuer, expired, wrong key, garbage, unverified email |
| `GoogleLoginTest` | 8 | Sign in with Google (Google faked): new account without phone, link by email to the same account, found by Google id after an email change, bad token / unverified email refused, server not set up, adding the phone, anonymised account not found again |
| `PhoneTest` | 5 | Phone numbers: every common way of typing gives +60123456789, landlines / foreign / short numbers refused, pretty +60 12-345 6789, register saves +60, the User model always stores +60 |
| `PasswordResetTest` | 8 | 6-digit code: full flow, same answer for unknown emails, 5 wrong codes, 15-minute expiry, one code per minute, rate limit, email content |
| `IcProtectionTest` | 7 | IC number encrypted at rest, hash search, masked in lists, IC access log (once per 5 minutes, survives deletion), same-IC warning |
| `UserDeletionTest` | 6 | Removed vs anonymised, blocked while money is held or a payout is pending, admin only |
| `ShareLinkTest` | 5 | `share_url`, `/join/{code}` page shows no deal details, bad codes, `assetlinks.json` |
| `AdminUserDetailsTest` | 5 | What admin / reviewer / finance see on a user's page (IC vs bank details), IC search |
| `AdminMoneyTabsTest` | 3 | Transactions tabs by where the money is, "Waiting for" and "Deadline" columns |
| `AdminDesignTest` | 2 | Header line with numbers on every admin page, colour and dashboard per staff role |

## State transitions → tests

Each transition is tested through its real trigger (API request, signed webhook or admin page),
not only through the state machine.

| From → To | Trigger | Main tests |
| --- | --- | --- |
| (new) → PENDING_ACCEPTANCE | Create deal | `DealApiTest::test_seller_creates_deal_with_photos`, `test_buyer_creates_deal_without_payout_account`, `test_cannot_create_as_seller_without_payout`, `test_unverified_user_cannot_create`, `test_suspended_user_cannot_create` |
| PENDING_ACCEPTANCE → AWAITING_PAYMENT | Join with code | `DealApiTest::test_buyer_joins_seller_created_deal`, `test_seller_joins_buyer_created_deal`, `test_joining_as_seller_needs_payout`, `test_creator_cannot_join_own_deal`, `test_unverified_user_cannot_join`, `CoreRulesTest::test_rule2_suspended_user_cannot_join_a_deal` |
| PENDING_ACCEPTANCE / AWAITING_PAYMENT → CANCELLED | Cancel | `DealApiTest::test_creator_cancels_before_anyone_joins`, `test_buyer_cancels_while_awaiting_payment`, `test_outsider_cannot_cancel`, `EndToEndTest::test_cancel_before_payment` |
| AWAITING_PAYMENT → PAYMENT_PENDING | Buyer taps Pay | `PaymentTest::test_buyer_starts_checkout`, `test_seller_cannot_pay`, `test_stripe_error_leaves_deal_unchanged`, `CoreRulesTest::test_rule2_unverified_buyer_cannot_pay` |
| PAYMENT_PENDING → FUNDS_HELD | Webhook | `StripeWebhookTest::test_paid_checkout_marks_deal_funds_held`, `test_delayed_payment_success_marks_funds_held` |
| PAYMENT_PENDING → AWAITING_PAYMENT | Webhook | `StripeWebhookTest::test_expired_checkout_returns_deal_to_awaiting_payment`, `test_delayed_payment_failure_returns_deal_to_awaiting_payment`, `EndToEndTest::test_expired_checkout_then_pay_again_with_a_new_session` |
| FUNDS_HELD → SHIPPED | Seller ships | `ShipAndDisputeTest::test_seller_ships_after_payment`, `test_buyer_cannot_ship`, `test_cannot_ship_before_payment` |
| FUNDS_HELD → REFUNDED | Seller cancels | `PaymentTest::test_seller_cancels_after_payment_and_buyer_is_refunded`, `test_buyer_cannot_cancel_after_payment`, `test_failed_refund_keeps_funds_held` |
| FUNDS_HELD → REFUNDED | System: not shipped in time | `DeadlineTest::test_refunded_automatically_when_seller_does_not_ship_in_time`, `test_not_refunded_before_the_dispatch_deadline`, `test_stripe_failure_is_retried_next_run_and_does_not_block_other_deals` |
| SHIPPED → COMPLETED | System: inspection over | `DeadlineTest::test_released_automatically_after_the_inspection_period`, `test_not_released_while_the_buyer_can_still_inspect`, `test_disputed_deal_is_never_auto_released`, `test_auto_release_racing_a_dispute_does_not_release` |
| SHIPPED → COMPLETED | Buyer confirms | `PaymentTest::test_buyer_confirms_and_deal_completes_with_payout_pending`, `test_cannot_confirm_before_shipping`, `test_buyer_confirm_racing_their_own_dispute_does_not_release`, `UnboxingVideoTest::test_buyer_cannot_confirm_without_the_video` |
| SHIPPED → DISPUTED | Buyer disputes | `ShipAndDisputeTest::test_buyer_raises_dispute_with_evidence`, `test_cannot_dispute_after_inspection_period`, `test_seller_cannot_raise_dispute` |
| DISPUTED → COMPLETED | Admin releases | `AdminDisputeAndTransactionTest::test_admin_releases_to_seller`, `EndToEndTest::test_dispute_path_ends_in_release` |
| DISPUTED → REFUNDED | Admin refunds | `AdminDisputeAndTransactionTest::test_admin_refunds_buyer`, `test_failed_stripe_refund_keeps_dispute_open`, `EndToEndTest::test_dispute_path_ends_in_refund_and_seller_suspended` |
| DISPUTED → RETURN_REQUESTED | Admin: refund after return | `ReturnFlowTest::test_refund_after_return_keeps_the_money_held_and_asks_the_buyer_to_send_it_back`, `test_admin_page_offers_refund_after_return_and_shows_the_returning_tab` |
| RETURN_REQUESTED → RETURN_SHIPPED | Buyer sends it back | `ReturnFlowTest::test_buyer_sends_the_item_back`, `test_only_the_buyer_can_send_it_back_and_only_in_time` |
| RETURN_REQUESTED → COMPLETED | System: not sent back in time | `ReturnFlowTest::test_not_sent_back_in_time_releases_the_money_to_the_seller` |
| RETURN_SHIPPED → REFUNDED | Seller confirms / system after 3 days | `ReturnFlowTest::test_seller_confirms_the_item_came_back_and_the_buyer_is_refunded`, `test_seller_who_does_not_check_in_time_means_the_buyer_is_refunded` |
| RETURN_SHIPPED → DISPUTED | Seller: problem with the return | `ReturnFlowTest::test_seller_reports_a_problem_and_the_admin_decides_again` |
| Any move not in the table | – | `DealStateMachineTest::test_forbidden_move_is_refused_and_changes_nothing` (104 cases), `test_final_states_have_no_way_out` |

## Core rules (CLAUDE.md) → tests

| # | Rule | Tests |
| --- | --- | --- |
| 1 | Roles are per deal | `DealApiTest::test_buyer_creates_deal_without_payout_account`, `test_seller_joins_buyer_created_deal`, `test_list_shows_only_my_deals_with_role_filter` |
| 2 | Verified and not suspended to create, join, pay | `MiddlewareTest` (6), `DealApiTest::test_unverified_user_cannot_create/join/preview`, `CoreRulesTest::test_rule2_*` (3), `ModerationTest::test_suspended_user_is_blocked_then_unsuspended_user_can_trade_again` |
| 3 | Seller must have payout details | `DealApiTest::test_cannot_create_as_seller_without_payout`, `test_joining_as_seller_needs_payout`, `PaymentTest::test_seller_saves_bank_details_encrypted` |
| 4 | All status changes through the state machine, logged | `DealStateMachineTest` (124), `EndToEndTest` (exact timeline with actors in every journey), `DealApiTest::test_user_cannot_set_status_or_parties_when_creating` |
| 5 | Only the verified webhook marks a deal paid; duplicates ignored | `StripeWebhookTest` (11), `PaymentTest::test_return_page_never_changes_the_deal`, `CoreRulesTest::test_rule5_*` (2) |
| 6 | Seller can never trigger a release | `PaymentTest::test_seller_can_never_release`, `ReturnFlowTest::test_seller_can_never_release_during_a_return`, `CoreRulesTest::test_rule6_*` (2), `AdminDisputeAndTransactionTest::test_only_admin_resolves`, `PaymentTest::test_only_admin_records_payout_and_only_for_completed_deals` |
| 7 | Idempotency keys for money moves | `PaymentTest::test_buyer_starts_checkout`, `test_seller_cancels_after_payment_and_buyer_is_refunded`, `CoreRulesTest::test_rule7_retrying_a_failed_refund_uses_the_same_key`, `EndToEndTest::test_expired_checkout_then_pay_again_with_a_new_session` |
| 8 | Never store card data | `CoreRulesTest::test_rule8_no_table_has_card_data_columns`, `test_rule8_deal_json_never_contains_stripe_or_bank_secrets` |

**Added later: mandatory GPS location.** A user must have a location detected by GPS in the last 2 hours to create or
join a deal; the coordinates are never stored.

| Rule | Tests |
| --- | --- |
| No fresh location -> cannot create a deal | `LocationAreaTest::test_cannot_create_a_deal_without_a_gps_location`, `test_cannot_create_a_deal_with_an_old_location` |
| No fresh location -> cannot join a deal (deal unchanged) | `LocationAreaTest::test_cannot_join_a_deal_without_a_fresh_location` |
| Detecting again unlocks it | `LocationAreaTest::test_detecting_again_allows_creating_the_deal` |
| Area comes from GPS only, never typed; coordinates not stored | `LocationAreaTest::test_user_sends_gps_and_only_the_area_text_is_saved`, `test_typed_area_and_bad_positions_are_rejected` |
| Correct town / state, outside Malaysia refused | `LocationAreaTest::test_resolver_turns_gps_into_town_and_state` |

## Do the tests catch real mistakes? (mutation check)

To check the tests are not just passing by accident, a core rule was deliberately broken in the code,
the full suite was run, and the original code was restored (verified identical afterwards).

| Deliberate bug | Result |
| --- | --- |
| `PaymentService` lets the seller release | Caught: 1 test failed (`test_seller_can_never_release`) |
| Confirm endpoint skips its buyer check | Caught: 1 test failed. The seller still could **not** release: the second check in `PaymentService` blocked it (defence in depth) |
| State machine accepts any move | Caught: 69 tests failed |
| Webhook duplicate check removed | Caught: 2 tests failed. The payment was still **not** applied twice: the UNIQUE index on `stripe_events` rejected it (Stripe got a 500 instead of 200) |
| Webhook ignores the amount paid at Stripe | Caught: 1 test failed (`test_wrong_amount_is_not_accepted`) |

## Checked against real Stripe (test mode)

Automated tests use a fake gateway, so these were also run by hand against the TrustBridge sandbox:

- Checkout Session created with the right amount (sen), currency MYR and deal id in metadata.
- Session expired with the Stripe CLI → real signed webhook → deal back to AWAITING_PAYMENT; same event
  re-sent → ignored.
- Real test-card payment refunded through `StripePaymentGateway`; same idempotency key returned the same
  refund; a second refund was refused.
- Full ship → dispute → respond → admin refund with a real Stripe refund (RM1,350).
- Not automated: paying on the Stripe Checkout page itself (needs a browser; card 4242 4242 4242 4242).

## Known limits

- **Concurrency** is protected with row locks (`lockForUpdate`) and UNIQUE indexes, but PHPUnit runs one
  request at a time, so true simultaneous requests (e.g. two people joining the same deal in the same
  millisecond) are not load-tested. The two money races found in the audit (`docs/AUDIT.md` H-01, M-01) are tested
  by giving the service a stale copy of the deal while the database row has already moved on (DISPUTED):
  `DeadlineTest::test_auto_release_racing_a_dispute_does_not_release` and
  `PaymentTest::test_buyer_confirm_racing_their_own_dispute_does_not_release`. Both fail without the fix.
- **Line coverage** is not measured: no coverage driver (pcov/Xdebug) is installed. Coverage is shown by
  the rule and transition tables above instead. To measure it: `pecl install pcov`, then
  `php artisan test --coverage`.
- **Android:** the unit tests cover plain Kotlin logic only (no phone needed). Screens, camera, GPS and
  fingerprint were checked by hand on the emulator (e.g. the location gate: permission prompt, "Approximate"
  refused and upgraded to "Precise", GPS fix -> server saved "Kajang, Selangor").
- **GPS can be faked** by a rooted phone or by calling the API with made-up coordinates. The app refuses
  mock-location apps and the server keeps the detection time, but no app can fully prove a position.

## Unboxing video test cases (to add to the Software Test Plan)

The STP v1.0 (20 Nov 2026) was written before the unboxing video existed. These cases continue its numbering;
link them to the "confirm receipt" and "raise dispute" use cases.

| ID | Technique | Steps | Expected result | Automated / manual |
| --- | --- | --- | --- | --- |
| TC43 | Decision table | Buyer opens a SHIPPED deal with no video, inside the inspection period | Only "Record unboxing video" is shown; Confirm and Report a problem are refused with `UNBOXING_VIDEO_REQUIRED` | `UnboxingVideoTest` |
| TC44 | Decision table | Same, after the inspection period ended | Only Confirm is shown and works without a video; upload and dispute are refused | `UnboxingVideoTest::test_video_not_accepted_after_the_inspection_period` |
| TC45 | Equivalence partitioning | Upload a valid MP4 / a non-video file / a video over 60 MB | 200 / 422 / 422 | `UnboxingVideoTest` |
| TC46 | State transition | Upload the video, then upload again | First accepted (timeline SHIPPED → SHIPPED), second refused `UNBOXING_ALREADY_UPLOADED` | `UnboxingVideoTest` |
| TC47 | Negative / access | Seller tries to upload; seller opens the deal before and after a dispute | 403; video link hidden before a dispute, shown after | `UnboxingVideoTest` |
| TC48 | Concurrency | Upload finishes as the auto-release completes the deal | Upload refused, file deleted, no timeline row | `UnboxingVideoTest::test_upload_racing_the_auto_release_is_refused` |
| TC49 | Manual (Android) | Start recording, then turn the phone | Screen stays in its orientation; recording continues | Manual, emulator |
| TC50 | Manual (Android) | Start recording, then press Home (or `adb emu gsm call 0123456789`), come back | "Recording stopped when the app left the screen"; the recorded part can be uploaded | Manual, emulator |
| TC51 | Manual (Android) | Record, then press Back before uploading | "Discard the video?" asks first; Stay keeps the video | Manual, emulator |
| TC52 | Manual (admin) | Open a disputed deal as admin, reviewer and finance | The video plays on the Dispute and Transaction pages for all staff | Manual, browser |

## Android unit tests

| File | Tests | What it covers |
| --- | ---: | --- |
| `IcPhotoCheckTest` | 13 | Reading the MyKad number from OCR text (other card text, spaces / no dashes, O/0 I/1 S/5 look-alikes, not a date, phone numbers), comparing with the typed number, why a photo could not be read (dark, glare, blurry, sharp but no number) |
| `LivenessCheckerTest` | 10 | Face video challenges: honest user passes, a still photo fails, challenge in the wrong part or with closed eyes / no real nod fails, missing face or a second person fails, 3 different random challenges |
| `DealProgressTest` | 10 | Step tracker on Deal Detail (paid, completed, dispute, returning, refund, cancelled), countdown while shipping / inspecting / sending back / checking the return, remaining-time text |
| `AreaLocatorTest` | 6 | "detected today / yesterday / N days / months ago" under a person's area |
| `JoinLinksTest` | 6 | Reading the deal code from share links (incl. local server with port), `trustbridge://` links and typed codes; anything else refused |
| `MoneyGuardTest` | 4 | Fingerprint / PIN before money actions: asks when the phone has a lock, suggests one when it has none, fallback, cancel vs lockout |
| `LocationGateTest` | 7 | When the background location check runs again (new session, after 60 minutes); after a rate limit (429) the app carries on only if the saved location is under 60 minutes old; emulator tip added to "not in Malaysia" in debug builds only |
| `ActionItemsTest` | 5 | "Needs your action" on Home: only deals with something to do, most urgent first, the admin's question, send back / check the return, police report upload |
| `InboxTest` | 7 | Tapping a message opens its deal (deal wins over screen), the Verify screen or Home; bell badge hidden at 0, capped at "9+" |
| `HowItWorksTest` | 4 | Explainer has the five steps in order, money held in the middle step, no amounts, every step has a note |
| `MoneyTest` | 3 | "3,800.00" grouping, bad input shows 0, money path stages in order |
| `PrimaryActionTest` | 5 | Only one filled button per screen: the first main action wins, review alone is filled, none when there is no main action, return actions (the problem report stays outlined), police upload asks for the report first then the result |
| `HomeLayoutTest` | 2 | "Create deal" is filled only when nothing is waiting and the user can trade |
| `LoginBannerTest` | 6 | Login banner: four messages, each with a title and note, short enough for the box, no invented figures (user counts, reviews, percentages), changes every 3-6 seconds, one different photo per message |
| `ConfirmLogoutTest` | 3 | The "Log out?" question before logging out: asks, says what happens next, buttons say what they do |
| `PhoneFormatTest` | 3 | Phone field after the fixed +60: typed with or without 0 / 60, not-a-mobile refused, pretty format, editing a saved number |
| `DetailRequestTest` (app) | 4 | Which stage can be asked next: stage 1 first, none while one waits, stage 2 only after stage 1 was released (again after a rejection), nothing after stage 2 |
| `ChatUiTest` | 4 | Chat button with new-message count, polling does not add a message twice, agreement outcomes use the server's words, safety line |
| `ForgotPasswordTest` | 1 | The reset code must be exactly 6 digits |
