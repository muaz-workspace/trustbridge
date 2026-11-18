# TrustBridge – Backend Testing

**311 automated tests, all passing** (PHPUnit 12, Laravel 13, run on 17 Nov 2026).

## How to run

```bash
cd backend
php artisan test                         # everything (about 4 seconds)
php artisan test --filter=EndToEndTest   # one file
php artisan test --testdox               # readable list of every test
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
| `DealStateMachineTest` | 84 | Every allowed move (12) works and is logged; every other from→to pair (69) is refused and changes nothing; final states; rollback |
| `DealApiTest` | 27 | Create, preview by code, accept, cancel, list, show, signed photo links |
| `ModerationTest` | 22 | Flag / unflag / suspend / unsuspend rules, effect in the app, Users page, moderation from a dispute, dashboard counts |
| `PaymentTest` | 17 | Pay (Checkout), confirm (release), seller cancel = refund, bank details (encrypted), recording seller payout |
| `ShipAndDisputeTest` | 13 | Ship, raise dispute (inspection period), seller response, signed evidence links |
| `AdminDisputeAndTransactionTest` | 13 | Admin refund / release, failed Stripe refund, Disputes and Transactions pages, record payout, admin-only files |
| `StripeWebhookTest` | 11 | Signature, duplicates, wrong amount / session / unpaid, expiry, delayed payment success/failure |
| `CoreRulesTest` | 10 | Gaps found in Step 8 (see below) |
| `AuthTest` | 10 | Register, login, logout, `/me`, cannot self-promote to admin |
| `VerificationApiTest` | 9 | IC + face video upload, one pending at a time, resubmit after rejection |
| `VerificationReviewTest` | 9 | Admin approve / reject, Filament page, private IC files |
| `MiddlewareTest` | 6 | `identity.verified` and `not.suspended` |
| `EndToEndTest` | 6 | Whole deals from start to finish (see below) |
| `PushNotificationTest` | 15 | Who is notified for each event, device registration, nothing sent on rollback, uninstalled phones, push failure never breaks an action |
| `AdminRolesTest` | 10 | Super / reviewer / finance: pages, buttons, services refuse when bypassed, IC files, role changes, `admin:create` |
| `RemindersReportsReceiptsTest` | 10 | 24-hour deadline reminders (once only), report a user + admin resolve, PDF receipt, tracking link |
| `ProfileTest` | 11 | Summary money, edit phone, name locked after verification, change password (other devices logged out), photo, public trust profile and who may see it |
| `ReviewTest` | 8 | Ratings after completed/refunded deals, once per party, average shown when joining, admin view |
| `DashboardChartsTest` | 3 | Deals-per-week and deal-outcome charts: numbers and rendering |
| `FcmPushSenderTest` | 4 | Firebase HTTP v1 message format (faked), invalid / temporary errors, log-only fallback |
| `DeadlineTest` | 13 | Auto-release after the inspection period, auto-refund when not shipped in time, retries, schedule |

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
| SHIPPED → COMPLETED | System: inspection over | `DeadlineTest::test_released_automatically_after_the_inspection_period`, `test_not_released_while_the_buyer_can_still_inspect`, `test_disputed_deal_is_never_auto_released` |
| SHIPPED → COMPLETED | Buyer confirms | `PaymentTest::test_buyer_confirms_and_deal_completes_with_payout_pending`, `test_cannot_confirm_before_shipping` |
| SHIPPED → DISPUTED | Buyer disputes | `ShipAndDisputeTest::test_buyer_raises_dispute_with_evidence`, `test_cannot_dispute_after_inspection_period`, `test_seller_cannot_raise_dispute` |
| DISPUTED → COMPLETED | Admin releases | `AdminDisputeAndTransactionTest::test_admin_releases_to_seller`, `EndToEndTest::test_dispute_path_ends_in_release` |
| DISPUTED → REFUNDED | Admin refunds | `AdminDisputeAndTransactionTest::test_admin_refunds_buyer`, `test_failed_stripe_refund_keeps_dispute_open`, `EndToEndTest::test_dispute_path_ends_in_refund_and_seller_suspended` |
| Any move not in the table | – | `DealStateMachineTest::test_forbidden_move_is_refused_and_changes_nothing` (69 cases), `test_final_states_have_no_way_out` |

## Core rules (CLAUDE.md) → tests

| # | Rule | Tests |
| --- | --- | --- |
| 1 | Roles are per deal | `DealApiTest::test_buyer_creates_deal_without_payout_account`, `test_seller_joins_buyer_created_deal`, `test_list_shows_only_my_deals_with_role_filter` |
| 2 | Verified and not suspended to create, join, pay | `MiddlewareTest` (6), `DealApiTest::test_unverified_user_cannot_create/join/preview`, `CoreRulesTest::test_rule2_*` (3), `ModerationTest::test_suspended_user_is_blocked_then_unsuspended_user_can_trade_again` |
| 3 | Seller must have payout details | `DealApiTest::test_cannot_create_as_seller_without_payout`, `test_joining_as_seller_needs_payout`, `PaymentTest::test_seller_saves_bank_details_encrypted` |
| 4 | All status changes through the state machine, logged | `DealStateMachineTest` (84), `EndToEndTest` (exact timeline with actors in every journey), `DealApiTest::test_user_cannot_set_status_or_parties_when_creating` |
| 5 | Only the verified webhook marks a deal paid; duplicates ignored | `StripeWebhookTest` (11), `PaymentTest::test_return_page_never_changes_the_deal`, `CoreRulesTest::test_rule5_*` (2) |
| 6 | Seller can never trigger a release | `PaymentTest::test_seller_can_never_release`, `CoreRulesTest::test_rule6_*` (2), `AdminDisputeAndTransactionTest::test_only_admin_resolves`, `PaymentTest::test_only_admin_records_payout_and_only_for_completed_deals` |
| 7 | Idempotency keys for money moves | `PaymentTest::test_buyer_starts_checkout`, `test_seller_cancels_after_payment_and_buyer_is_refunded`, `CoreRulesTest::test_rule7_retrying_a_failed_refund_uses_the_same_key`, `EndToEndTest::test_expired_checkout_then_pay_again_with_a_new_session` |
| 8 | Never store card data | `CoreRulesTest::test_rule8_no_table_has_card_data_columns`, `test_rule8_deal_json_never_contains_stripe_or_bank_secrets` |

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
  millisecond) are not load-tested.
- **Line coverage** is not measured: no coverage driver (pcov/Xdebug) is installed. Coverage is shown by
  the rule and transition tables above instead. To measure it: `pecl install pcov`, then
  `php artisan test --coverage`.
- The **Android app** is not built yet; its tests come with it.
