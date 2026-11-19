# Inbox and Explainer Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Save every notification in an inbox the user can open from a bell on Home, and show a one-screen "How TrustBridge works" explainer once per phone (reopenable from Profile).

**Architecture:**
- **Backend:** `Notifier::notify()` writes an `inbox_messages` row before pushing. Two endpoints list the messages and mark them read, and `/me/summary` carries the unread count.
- **App:** Home gets a bell, plus new Inbox and HowItWorks screens. The explainer reuses `MoneyPath`, and a DataStore flag shows it once.

**Tech Stack:** Laravel 13 + Sanctum + PHPUnit (backend). Kotlin, Jetpack Compose, Retrofit, DataStore, JUnit 4 (Android).

**Spec:** `docs/superpowers/specs/2026-11-19-inbox-and-explainer-design.md`

## Global Constraints

- English only. No em dash in any UI text. Use the explainer copy from the spec exactly.
- No change to existing push texts, and no admin panel change.
- Push sending must keep working without Firebase: `LogPushSender` must still be called.
- **App look:** use the existing flat components only (`OutlinedCard`, `ScreenHeader`, `MoneyPath`, `PrimaryButton`). One filled button per screen. Teal only for money held by Stripe / verified. Use the dark-aware colour helpers (`tealText()`, `successColor()`, `warningColor()`, `dangerColor()`). Buttons get 8dp corners. Touch targets are 44dp or more, and icon-only buttons have a content description.
- **Readable code:** the students must explain every line. Use plain code with a short comment on each new class and composable.
- **Tests:** after every task, `cd backend && php artisan test` and `cd android && ./gradlew testDebugUnitTest assembleDebug` must pass.

## Review Focus

- **Message saved even with no device:** a user with no device token must still get the inbox row. Test it in Task 1.
- **A push failure must not lose the message.** If `PushSender::send` throws, the row must already exist. Test it in Task 1.
- **No one reads another user's messages:** `GET /notifications` returns only the caller's rows. Test it in Task 2.
- **Anonymised user:** account deletion with the anonymise method removes their inbox rows. Test it in Task 2.
- **Message whose deal was removed:** tapping a message whose deal no longer exists shows the existing Deal Detail error ("not found"), not a crash. Check it in Task 6.

---

## File map

| File | Change |
| --- | --- |
| `backend/database/migrations/2026_11_19_000001_create_inbox_messages_table.php` | new |
| `backend/app/Models/InboxMessage.php`, `app/Models/User.php` | new model + `inboxMessages()` |
| `backend/app/Services/Notifier.php` | save the row first |
| `backend/app/Http/Controllers/Api/InboxController.php`, `routes/api.php` | 2 endpoints |
| `backend/app/Http/Controllers/Api/ProfileController.php` (`summary`) | `unread_notifications` |
| `backend/app/Services/UserDeletionService.php` | delete rows when anonymising |
| `backend/tests/Feature/InboxTest.php` | new |
| `android/.../data/api/ApiModels.kt`, `ApiService.kt`, `data/ProfileRepository.kt` | DTOs + calls |
| `android/.../data/TokenStore.kt` | `intro_seen` flag |
| `android/.../ui/components/Money.kt`, `Brand.kt` | `amount` optional |
| `android/.../ui/inbox/InboxScreen.kt`, `ui/inbox/Inbox.kt` | new screen + pure helpers |
| `android/.../ui/intro/HowItWorksScreen.kt` | new screen |
| `android/.../ui/home/HomeScreen.kt`, `ui/profile/ProfileScreen.kt`, `ui/navigation/TrustBridgeNavHost.kt` | bell, Profile row, routes |
| `CLAUDE.md`, `android/README.md`, `docs/TESTING.md` | document it |

---

### Task 1: Inbox table and Notifier saves every message

**Files:**
- Create: the migration, `app/Models/InboxMessage.php`, `tests/Feature/InboxTest.php`
- Modify: `app/Models/User.php`, `app/Services/Notifier.php`

**Interfaces:**
- Produces:
  - Table `inbox_messages` with these columns:
    - `id`
    - `user_id` (FK users, `cascadeOnDelete`)
    - `title` string
    - `body` text
    - `deal_id` unsignedBigInteger nullable, with no FK
    - `screen` string(20) nullable
    - `read_at` timestamp nullable
    - timestamps
    - index on (`user_id`, `created_at`)
  - `InboxMessage` model with `fillable` = user_id, title, body, deal_id, screen, read_at, and `read_at` cast to datetime.
  - `User::inboxMessages(): HasMany`.
  - `Notifier::notify(?User, string $title, string $body, array $data = [])` has the same signature. It now first runs `$user->inboxMessages()->create([...])`, with `deal_id` from `$data['deal_id']` and `screen` from `$data['screen']`, both nullable. Then it pushes as before.

- [ ] **Step 1: Write the failing tests** in `InboxTest`:
  - `test_notify_saves_the_message_even_without_a_device`: a user with no device token. Call `app(Notifier::class)->notify($user, 'Payout sent', 'Text', ['deal_id' => 7])`. Assert the database has `inbox_messages` with user_id, title 'Payout sent', deal_id 7, read_at null.
  - `test_message_is_saved_before_a_failing_push`: bind a `PushSender` fake whose `send` throws `RuntimeException`. The user has one device token. Call notify. Assert the row exists and no exception escaped.
  - `test_a_deal_status_change_lands_in_both_inboxes`: move a deal to FUNDS_HELD through the existing path used in `PushNotificationTest`. Assert the seller has a row titled 'Payment received - ship now' and the buyer has one titled 'Payment confirmed'.
- [ ] **Step 2:** Run `php artisan test --filter=InboxTest`. Expected: FAIL (no table).
- [ ] **Step 3:** Add the migration, the model, the relation and the `Notifier` change.
- [ ] **Step 4:** Run `php artisan test`. Expected: all pass, including the existing `PushNotificationTest`.
- [ ] **Step 5:** Commit `Inbox: save every notification in inbox_messages`.

### Task 2: Inbox API, unread count, account deletion

**Files:**
- Create: `app/Http/Controllers/Api/InboxController.php`
- Modify: `routes/api.php` (inside the `auth:sanctum` group, next to `/devices`), `ProfileController::summary`, `UserDeletionService`, `tests/Feature/InboxTest.php`, `CLAUDE.md` (database list: `inbox_messages`; API table: the 2 endpoints; `/me/summary` mentions the unread count), `docs/TESTING.md` (add the new tests to the rule → test map)

**Interfaces:**
- Produces:
  - `GET /api/notifications` returns `{ "data": [ {id, title, body, deal_id, screen, read, created_at} ... up to 50, newest first ], "unread_count": int }`. `read` is a bool (`read_at !== null`) and `created_at` is ISO 8601.
  - `POST /api/notifications/read` sets `read_at = now()` on the caller's unread rows and returns `{ "message": "Marked as read.", "unread_count": 0 }`.
  - `/me/summary` JSON gains `"unread_notifications": int`.

- [ ] **Step 1: Write the failing tests:**
  - `test_list_shows_only_my_messages_newest_first`: 2 users, rows for both. Assert the count, the order, and that the other user's titles are absent.
  - `test_list_is_capped_at_50`
  - `test_mark_read_sets_read_at_and_count_goes_to_zero`: also assert `/me/summary` `unread_notifications` goes from 2 to 0.
  - `test_anonymised_user_loses_inbox_messages`: a user with a completed deal, so deletion anonymises. Run `UserDeletionService::delete` with a super admin. Assert 0 rows for that user id.
  - `test_guests_cannot_read_the_inbox`: 401.
- [ ] **Step 2:** Run them. Expected: FAIL.
- [ ] **Step 3:** Implement the controller, routes and summary field. In `UserDeletionService`'s anonymise branch, add `$user->inboxMessages()->delete();` next to `deviceTokens()->delete()`.
- [ ] **Step 4:** Run `php artisan test`. Expected: all pass.
- [ ] **Step 5:** Commit `Inbox: list and mark-read API, unread count in summary`.

### Task 3: App data layer and pure inbox helpers

**Files:**
- Create: `ui/inbox/Inbox.kt` (pure functions), test `ui/inbox/InboxTest.kt`
- Modify: `data/api/ApiModels.kt`, `data/api/ApiService.kt`, `data/ProfileRepository.kt`, `data/TokenStore.kt`

**Interfaces:**
- Produces:
  - DTOs:
    - `@Serializable data class InboxMessageDto(val id: Long, val title: String, val body: String, @SerialName("deal_id") val dealId: Long? = null, val screen: String? = null, val read: Boolean, @SerialName("created_at") val createdAt: String)`
    - `@Serializable data class InboxResponse(val data: List<InboxMessageDto>, @SerialName("unread_count") val unreadCount: Int)`
  - `SummaryDto` gains `@SerialName("unread_notifications") val unreadNotifications: Int = 0`.
  - `ApiService`: `@GET("notifications") suspend fun inbox(): InboxResponse` and `@POST("notifications/read") suspend fun markInboxRead(): MessageResponse`. Use the existing simple-message DTO if one exists; otherwise add one.
  - `ProfileRepository`: `suspend fun inbox(): ApiResult<InboxResponse>` and `suspend fun markInboxRead(): ApiResult<Unit>`, following the file's existing `apiCall` pattern.
  - `TokenStore`: `suspend fun introSeen(): Boolean` and `suspend fun setIntroSeen()`, with key `booleanPreferencesKey("intro_seen")`. `clear()` must NOT reset it, because the flag is per phone.
  - `sealed interface InboxTarget { data class Deal(val id: Long) : InboxTarget; data object Verify : InboxTarget; data object Home : InboxTarget }` and `fun inboxTarget(m: InboxMessageDto): InboxTarget`. A `dealId` gives Deal, else `screen == "verify"` gives Verify, else Home.
  - `fun badgeText(unread: Int): String?`: null for 0, "1".."9", and "9+" above 9.

- [ ] **Step 1: Write the failing tests** in `InboxTest.kt`:
  - deal id → `Deal(7)`
  - screen verify → `Verify`
  - nothing → `Home`
  - deal id wins over screen
  - `badgeText(0) == null`, `badgeText(3) == "3"`, `badgeText(12) == "9+"`
- [ ] **Step 2:** Run `./gradlew testDebugUnitTest --tests '*InboxTest*'`. Expected: FAIL.
- [ ] **Step 3:** Implement everything listed above.
- [ ] **Step 4:** Run `./gradlew testDebugUnitTest assembleDebug`. Expected: PASS.
- [ ] **Step 5:** Commit `App: inbox data layer and intro flag`.

### Task 4: Inbox screen and the bell on Home

**Files:**
- Create: `ui/inbox/InboxScreen.kt` (screen + small ViewModel in the same style as the other screens)
- Modify: `ui/home/HomeScreen.kt` (top row), `ui/navigation/TrustBridgeNavHost.kt` (route `INBOX = "inbox"`), and wherever the Home ViewModel factory lives

**Interfaces:**
- Consumes: `ProfileRepository.inbox()`, `markInboxRead()`, `inboxTarget()`, `badgeText()`, `summary.unreadNotifications`.
- Produces: the `Routes.INBOX` route and `InboxScreen(vm, onBack, onOpenDeal: (Long) -> Unit, onOpenVerify: () -> Unit, onOpenHome: () -> Unit)`.

- [ ] **Step 1: Bell.** On the Home top row, left of the avatar, add a 48dp `IconButton` (Icons.Outlined.Notifications, contentDescription "Notifications"). When `badgeText(summary.unreadNotifications)` is not null, show a small badge (Material3 `BadgedBox` + `Badge`, error colour). Tapping it navigates to `Routes.INBOX`. Home refreshes on resume as today, so the badge clears after returning.
- [ ] **Step 2: Screen.**
  - **Header:** `ScreenHeader("Notifications", onBack)`.
  - **Loading:** a spinner.
  - **Error:** `ErrorText` + "Try again".
  - **Empty:** the spec's copy.
  - **List:** one `OutlinedCard` with dividers. Each row is the title (SemiBold when unread, Normal when read), the body (bodyMedium, onSurfaceVariant) and the time (labelSmall, via the existing date formatter in `DealUi.kt`). The whole row is clickable with role Button.
  - **Mark read:** after the list loads, call `markInboxRead()` once. Keep the bold state for this visit, so the user sees which messages were new.
  - **Tap:** use `inboxTarget()` to choose the callback.
- [ ] **Step 3:** Run `./gradlew testDebugUnitTest assembleDebug`. Expected: PASS.
- [ ] **Step 4: Emulator check.** Install ONLY on emulator-5554:
  - Create at least one inbox row first by causing a real notification. For example, as Siti, open a deal that is completed and still needs a review, and rate it; that sends Ali a "rated you" message. Or ask the controller to insert rows.
  - Screenshot Home with the badge, the Inbox in light and dark, Home after returning (badge gone), and a tapped message opening its deal.
- [ ] **Step 5:** Commit `App: notification inbox and bell on Home`.

### Task 5: "How TrustBridge works" explainer

**Files:**
- Create: `ui/intro/HowItWorksScreen.kt`, test `ui/intro/HowItWorksTest.kt`
- Modify: `ui/components/Money.kt` (`MoneyStage.amount: String? = null`), `ui/components/Brand.kt` (`MoneyPath` hides the amount when null), `ui/navigation/TrustBridgeNavHost.kt` (route `HOW_IT_WORKS = "how-it-works?first={first}"`; after a successful login, go to it with `first=true` when `!tokenStore.introSeen()`, else Home), `ui/profile/ProfileScreen.kt` (row "How TrustBridge works", Icons.Outlined.HelpOutline, opens with `first=false`)

**Interfaces:**
- Produces:
  - `fun howItWorksSteps(): List<MoneyStage>`, which returns the five steps from the spec in order. Kinds: TODO, HELD, HELD, HELD, DONE. Labels and notes are copied exactly from the spec. `amount` is null.
  - `HowItWorksScreen(onDone: () -> Unit, showBack: Boolean)`. "Got it" calls `onDone`. The NavHost's `onDone` runs `setIntroSeen()`. If `first=true` it then goes to Home, clearing the back stack like login does today; otherwise it pops back to Profile.

- [ ] **Step 1: Write the failing tests:**
  - `howItWorksSteps().map { it.label }` equals the 5 spec labels.
  - The kinds are `[TODO, HELD, HELD, HELD, DONE]`.
  - Every amount is null.
  - No label or note contains "—".
  - `MoneyTest`'s `homeMoneyStages` amounts still pass.
- [ ] **Step 2:** Run them. Expected: FAIL.
- [ ] **Step 3:** Implement.
  - **Screen:** page background, a `BrandMark` + "TrustBridge" row like `AuthLayout`, the title (headlineSmall), the subtitle (bodyMedium, onSurfaceVariant), then `OutlinedCard { MoneyPath(howItWorksSteps()) }`, then the full-width `PrimaryButton("Got it")`.
  - **Back:** a back arrow only when `showBack`.
  - **Content:** no images.
- [ ] **Step 4:** Run `./gradlew testDebugUnitTest assembleDebug`. Expected: PASS.
- [ ] **Step 5: Emulator check** (emulator-5554 only):
  - **First login:** clear the app data (`adb -s emulator-5554 shell pm clear com.trustbridge.app`), log in as siti. The explainer shows. Tap "Got it" to reach Home.
  - **Second login:** log out and in again. The explainer does not show.
  - **From Profile:** Profile > How TrustBridge works opens it with a back arrow.
  - **Screenshots:** light and dark.
  - **Location limit:** keep logins to a minimum (10 per hour per user).
- [ ] **Step 6:** Commit `App: How TrustBridge works explainer`.

### Task 6: Whole check and docs

- [ ] **Step 1: Message whose deal was removed.** As Siti, open the inbox and tap a message whose deal does not exist. Ask the controller to insert one with a missing `deal_id`. Expected: the Deal Detail error state, with no crash.
- [ ] **Step 2: Docs.** Add one paragraph each to `CLAUDE.md` (app bullets: the bell + inbox, the explainer once per phone) and `android/README.md`.
- [ ] **Step 3:** Run both full test suites. Expected: PASS.
- [ ] **Step 4:** Commit `Docs: inbox and explainer`.
