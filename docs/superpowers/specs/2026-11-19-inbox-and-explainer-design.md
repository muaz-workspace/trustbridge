# Inbox and "How TrustBridge works": design

Date: 2026-11-19 · Status: approved in conversation

## Why

To make the app nicer for real users, two problems need fixing:

- Most people have never used escrow, so a first deal is worrying.
- Push notifications are lost once they are swiped away, so people do not know why a deal moved.

English only (no Bahasa Melayu).

## Goals

1. **Explainer.** One screen, "How TrustBridge works":
   - Shown once per phone, after the first login.
   - Can be opened again from Profile.
2. **Inbox.**
   - Every notification the server sends is also saved and listed in the app.
   - A bell on Home shows the unread count.
   - Tapping a message opens its deal (or the Verify screen).

## Non-goals

- No admin panel change, and no new push texts.
- No per-message delete and no message search.
- No translation.

## Anti-goals

- **No template look for the explainer:** no swipe carousel of illustrated pages, no stock images.
- **No inbox that misses messages.** That rules out storing pushes on the phone.
- **No break to current push sending**, which must keep working when Firebase is not set up.

## Approaches

1. **New `inbox_messages` table written by `Notifier::notify()` (chosen).** Every push already goes through
   that one method, so every notification lands in the inbox with no change at the senders. It also works
   without Firebase (dev Mac).
2. **Laravel database notifications.** Every message would have to become its own Notification class: a big
   refactor that brings users nothing.
3. **Store the pushes on the phone only.** Messages are lost on a new phone or a reinstall, and nothing is
   saved without Firebase.

## Design

### Backend

**Table `inbox_messages`**
- **Columns:** `id`, `user_id` (FK, cascadeOnDelete), `title`, `body`, `deal_id` (nullable, no FK, so the
  message outlives a removed deal), `screen` (nullable: `home` / `verify`), `read_at` (nullable), timestamps.
- **Model:** `InboxMessage`. `User::inboxMessages()` (hasMany).
- **Where messages are saved:** `Notifier::notify()` saves the message first, then pushes to each device.
  The message is saved even when the user has no device.

**API**
- `GET /api/notifications` returns the latest 50, newest first, plus `unread_count`.
- `POST /api/notifications/read` marks all of them read.
- `/me/summary` gains `unread_notifications`, so Home can show the badge without an extra call.

**Account deletion**
- Removed users: the `cascadeOnDelete` on `user_id` deletes their messages.
- Anonymised users: `UserDeletionService` deletes their messages explicitly, because the messages contain
  names and deal titles.

### App

**Explainer (`HowItWorksScreen`)**
- **Layout:** the vertical path look of `MoneyPath`, with no amounts.
  - Step 1 is neutral.
  - Steps 2-4 are teal: money held by Stripe.
  - Step 5 is "done".
- **Button:** one filled "Got it".
- **When it shows:** a per-phone flag `intro_seen` in `TokenStore` (DataStore). If it is false after login,
  the app opens the explainer before Home.
- **Opening it again:** a Profile row "How TrustBridge works".

**Inbox (`InboxScreen`)**
- **Bell:** on the Home top row, next to the avatar, with an unread count.
- **List:** messages in one `OutlinedCard`, separated by dividers. Each shows the title (bold if unread), the
  body, and the time.
- **Tapping a message:** `deal_id` opens Deal Detail, `screen = verify` opens Verify, anything else Home.
- **Read state:** opening the inbox calls `POST /notifications/read`.
- **Empty state:** "No notifications yet. Updates about your deals show up here."

Everything uses the existing flat components and colour rules (one filled button per screen, teal only for
held money / verified).

**Explainer copy** (exact, neutral so it reads right for buyer and seller):
- Title "How TrustBridge works", subtitle "The money is protected at every step."
- The five steps (label, then the note under it):
  1. "The buyer pays": "By card on Stripe's secure page. The seller does not get the money yet."
  2. "Stripe holds the money": "It stays held until the deal is finished."
  3. "The seller ships": "With a courier and tracking number, before the shipping deadline. If not, the buyer is refunded."
  4. "The buyer checks the item": "Confirm it is OK, or report a problem before the inspection period ends."
  5. "The money is released": "The seller is paid. If there is a problem, an admin decides: pay the seller or refund the buyer."
- Button "Got it".

## Calls made by the builder

- The explainer is per phone, not per account (agreed in the conversation).
- `unread_notifications` goes in `/me/summary` instead of a separate count endpoint.
- The latest 50 messages are shown, with no paging.
- `MoneyStage.amount` becomes optional, so the explainer can reuse `MoneyPath`.
