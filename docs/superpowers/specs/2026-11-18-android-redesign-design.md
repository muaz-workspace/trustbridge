# Android app redesign: design

Date: 2026-11-18 · Status: waiting for approval

## Why

The app looks AI-generated, with the same tells the admin panel had before its redesign: a blue-to-teal gradient
header with a translucent logo and "Good evening, Siti", three equal number tiles on the gradient, floating
cards with round icon bubbles, a coloured stripe down the left of each action row, pill buttons, big corner
radius (up to 32dp) and soft shadows everywhere, and the system font.

The goal is an app that looks like *TrustBridge*: the same identity as the redesigned admin panel
(commit `3cb6c5d`), so the app and the admin read as one product in the viva.

## Goals

- Remove the AI patterns from every screen: gradients, translucent overlays, pills everywhere, stripes, icon
  bubbles, big radius, default shadows.
- Add identity instead of leaving a plain white template (the admin's first attempt failed this way):
  - **Money path**: the user's money drawn as a short vertical track, like the admin's "Where the money is".
    Teal only on money held by Stripe (the app's own meaning: "teal = money is safe").
  - **IBM Plex Sans**, the same font as the admin.
  - **Amounts** as a small "RM" + the number in tabular figures, so amounts line up.
  - **One filled button per screen**: the thing to do next. Everything else is outlined or text.
- Every screen in one go (the user's choice): ~20 screens.

## Non-goals

- No change to behaviour, API calls, navigation, permissions or strings that tests check.
- No new features, no new logo, no illustrations, no new animations.
- No backend changes.

## Anti-goals (a failure even if it builds)

- A sterile flat white template with no identity.
- Looking like a clone of another app.
- Breaking dark mode, `MoneyGuard` (fingerprint before money), `LocationGate`, `LocalNetworkGate`, the camera
  recorder, or the unit tests (`DealProgressTest`, `ActionItems` tests, `LivenessChecker` tests).

## Constraints

- Jetpack Compose + Material 3, AGP 9.4, minSdk 26. The students must be able to explain every composable:
  plain composables, no clever abstractions.
- The font must work offline (the demo may run without Play services): bundle the TTF files.

## Approaches

1. **Pilot first** (theme + Home + Deal Detail, then the rest). Rejected by the user: they want the whole app at once.
2. **Whole app, restyle in place.** Keep `GradientHeader`, `Pill`, etc. but make them draw plain. Smallest diff,
   but the names would lie ("GradientHeader" with no gradient), which is confusing in a viva.
3. **Whole app, new small component set (chosen).** Replace the shared pieces in `components/Brand.kt` with a
   few honest ones and update each screen to use them. More edits, but every name says what it draws.

## Design system

**Dials:** ENERGY 1 / RHYTHM 2 / MOTION 1 (only Material's own transitions, nothing new).

**Colours** (`Theme.kt`, light / dark like the admin):
- Background `#F4F5F7` / `#0D1117`, cards white / `#161B24`, outline `#E2E5EB` / `#2A3140`.
- Navy `#0B1F4B`: logo mark, headings on light mode.
- Blue `#1D4ED8` (dark: `#93B4FF`): the accent, for primary buttons, links and selected states.
- Teal `#0E9F9A` for lines and dots, `#0B7C78` for teal text (5:1 on white); dark `#2DD4BF` / `#5EEAD4`.
  Only for money held by Stripe and "verified".
- Green / amber / red only for real states (completed, waiting, disputed / error).
- `BrandGradient` is removed.

**Shapes:** 6dp (status tags, chips), 8dp (buttons, text fields), 12dp (cards, photos), 16dp (dialogs, sheets).
No pill buttons.

**Elevation:** cards are flat with a 1dp outline. Shadow only where Material puts it on things that float
(dialogs, bottom sheets, menus).

**Type:** IBM Plex Sans 400 / 500 / 600 / 700 in `res/font` (OFL licence file alongside). Bold headings stay.
Amounts use tabular figures (`fontFeatureSettings = "tnum"`).

**Status bar:** no more dark headers, so the icons follow the theme. `LightStatusBarIcons` and
`StatusBarScrim` are removed.

## Shared components (`components/Brand.kt`, rewritten)

| New | Replaces | What it draws |
| --- | --- | --- |
| `BrandMark` | `BrandLogo` | Navy rounded square (8dp) with the white shield, like the admin logo. |
| `ScreenHeader(title, onBack?)` | `GradientHeader` + `HeaderBackRow` | Back arrow + large title on the page background. |
| `MoneyText(amount, size)` | `formatPrice` text | Small muted "RM" + the number in tabular figures. |
| `MoneyPath(stages)` | `HeaderStat` row, `MoneyRow` | Vertical track: dot + label + count/amount per stage; held stages teal. |
| `StatusTag(text, colour)` | `Pill`, `StatusChip` look | Tinted label, 6dp corners, no icon dot. |
| `OutlinedCard` | white shadow cards | Surface with a 1dp outline, 12dp corners. |
| `SectionTitle(title, count?)` | same name | Title + count as muted text, no badge circle. |

`IconBubble`, `HeaderStat`, `Pill`, `RingedAvatar` and `GradientHeader` are deleted. `StepBadge` stays (it
marks real step state) with the new colours.

## Screens

**Home**
1. Top row: `BrandMark` + "TrustBridge", profile photo on the right (tap = Profile). The greeting is removed.
   Under it: name + "Verified" tag (or the existing verify / suspended banner).
2. **Needs your action** comes first. One outlined card with rows separated by dividers (thumbnail, title,
   what to do, countdown). Only the first row has a filled button; the others have outlined buttons. No stripes.
3. **Your money**: `MoneyPath` with the three real numbers from `/me/summary`: In escrow (held for my
   purchases, teal) → Coming to you (waiting to be paid to me) → Paid out to you.
4. Create deal / Join deal as two buttons in one row. Create is filled only when nothing is waiting for the
   user; otherwise both are outlined.
5. My deals: the existing segmented All / Buying / Selling, then one card of rows (48dp thumbnail, title,
   `StatusTag`, `MoneyText`).

**Deal Detail**: plain top bar; photo pager with 12dp corners; title, big `MoneyText` price and `StatusTag`.
The step tracker (`DealProgress.kt`, logic unchanged) gets the path look: dots + line, with paid / held steps in
teal and disputed in red; the countdown becomes a text line under it. Info sections become `OutlinedCard`s.
The action panel has the main action as the only filled button; "Report a problem" is outlined with red text.

**Login / Register / Forgot password** (`AuthLayout`): page background, `BrandMark` + name at the top, form
in an `OutlinedCard`, one filled submit button.

**Form screens** (`FormScreen`: Create deal, Ship, Dispute, Payout, Change password, Report user, Verify
identity): `ScreenHeader` instead of the gradient; `FormCard` becomes an `OutlinedCard`. `OptionTile` loses
its icon bubble; selected = 2dp accent border + light accent tint.

**Deal Created / Join / Payment**: plain header. The 6-character code in large tabular letters; QR code in an
`OutlinedCard`.

**Profile / Public profile**: avatar (photo or initials, no white ring) + name + `StatusTag`s. The money rows
become the same `MoneyPath` as Home; settings rows are plain list rows with a muted leading icon and a chevron.

**Gates and dialogs** (`LocationGate`, `LocalNetworkGate`, `MoneyGuard`, rate / cancel dialogs): theme changes
only.

**Camera** (`FaceVideoRecorder`): only the chrome around the preview changes.

## How it is checked

- `./gradlew testDebugUnitTest` and `assembleDebug` pass.
- Emulator screenshots of every screen in light and dark mode against the seeded backend.
- Click-through: login, Home, create deal, join by code, Deal Detail actions (pay opens Stripe, ship, confirm,
  dispute), profile, payout, logout.
- Antislop Delivery Gate report at the end.

## Calls made by the builder (not decided with the user)

- Approach 3 (new component set), for clear names in the viva.
- The font is bundled from the official IBM Plex release (OFL); this needs one download.
- `BrandMark` reuses the admin's logo design (same shield icon), so no new logo is created.
- Home order: action first, money second, create / join third. The thing to do next comes before the numbers.
- Exact spacing, which Material icons stay, and small layout details inside each screen.
