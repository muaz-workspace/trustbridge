# Android App Redesign Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Restyle every screen of the TrustBridge Android app so it reads as TrustBridge (money path, teal = money held, IBM Plex Sans, one filled button per screen) instead of an AI template, with no change in behaviour.

**Architecture:** New theme in `ui/theme/Theme.kt` plus a small honest component set in `ui/components/Brand.kt`; every screen is moved off the old gradient components onto the new ones; the old components are deleted last so the compiler finds any screen that was missed.

**Tech Stack:** Kotlin 2.4, Jetpack Compose (BOM 2026.09.00) + Material 3, AGP 9.4, JUnit 4 unit tests.

**Spec:** `docs/superpowers/specs/2026-11-18-android-redesign-design.md`

## Global Constraints

- No change to behaviour, API calls, navigation, permissions, or strings that tests check.
- No new features, no new logo or illustrations, no new animations (MOTION 1).
- Colours: background `#F4F5F7` / dark `#0D1117`; cards white / `#161B24`; outline `#E2E5EB` / `#2A3140`; Navy `#0B1F4B`; Blue `#1D4ED8` (dark `#93B4FF`); teal lines `#0E9F9A` (dark `#2DD4BF`), teal text `#0B7C78` (dark `#5EEAD4`). Teal only for money held by Stripe and "verified". Green / amber / red only for real states.
- Shapes: 6dp tags/chips, 8dp buttons/fields, 12dp cards/photos, 16dp dialogs/sheets. No pill buttons.
- Cards flat with a 1dp outline; shadows only on dialogs, sheets and menus.
- Font: IBM Plex Sans 400/500/600/700 bundled in `res/font` with its OFL licence; amounts use `fontFeatureSettings = "tnum"`.
- One filled button per screen (the next thing to do); everything else outlined or text.
- No em dash in any UI text.
- `./gradlew testDebugUnitTest` and `./gradlew assembleDebug` pass after every task.

## Review Focus

- **Dark mode:** every screen must stay readable in dark mode (teal text `#5EEAD4`, accent `#93B4FF`); check each screen in dark mode in Task 9.
- **Zero / missing money:** `SummaryDto` amounts of `"0.00"` or unparsable strings must show `RM 0.00`, never crash: test in Task 2.
- **Long titles and large amounts:** "Sony A7 III body with 3 lenses and bag" and `RM 123,456.00` must not overflow a 360dp-wide phone: `maxLines` + ellipsis on titles, amounts never wrap; check in Task 9 at the smallest emulator width.
- **Status bar icons:** without dark headers the status bar icons must follow the theme on every screen (dark icons in light mode), including after leaving the camera screen: check in Task 9.
- **No action items:** Home with zero "Needs your action" items must make "Create deal" the filled button: test in Task 4.

---

## File map

| File | Change |
| --- | --- |
| `app/src/main/res/font/ibm_plex_sans_{regular,medium,semibold,bold}.ttf`, `app/src/main/res/font/OFL.txt` | new |
| `ui/theme/Theme.kt` | colours, shapes, typography; remove `BrandGradient` |
| `ui/components/Brand.kt` | rewritten: `BrandMark`, `ScreenHeader`, `MoneyText`, `MoneyPath`, `StatusTag`, `OutlinedCard`, `SectionTitle` |
| `ui/components/Money.kt` | new: pure money helpers (unit-tested) |
| `ui/auth/*` | AuthLayout, Login, Register, Forgot |
| `ui/home/HomeScreen.kt` | new layout |
| `ui/deals/*` | Deal Detail, DealHero, DealProgress (UI only), DealUi, Create, Created, Join, Payment, Ship, Dispute |
| `ui/components/FormScreen.kt`, `Components.kt` | form chrome |
| `ui/payout`, `ui/profile/*`, `ui/verify/VerifyIdentityScreen.kt` | restyle |
| `CLAUDE.md`, `android/README.md` | describe the new look |

(Paths under `ui/` are in `android/app/src/main/java/com/trustbridge/app/ui/`; tests in `android/app/src/test/java/com/trustbridge/app/ui/`.)

---

### Task 1: Font and theme

**Files:**
- Create: `app/src/main/res/font/ibm_plex_sans_regular.ttf`, `_medium.ttf`, `_semibold.ttf`, `_bold.ttf`, `OFL.txt`
- Modify: `ui/theme/Theme.kt`

**Interfaces:**
- Produces: colour vals `Navy`, `Blue`, `BlueLight`, `Teal` (= `#0E9F9A`), `TealText` (`#0B7C78`), `Success`, `Warning`, `Danger` (unchanged names kept); `@Composable fun tealText(): Color` and `fun tealLine(): Color` that return the light or dark value; `PlexSans: FontFamily`; `AppShapes` as in Global Constraints (extraSmall 6, small 8, medium 12, large 16, extraLarge 16). `BrandGradient` is still present until Task 8 deletes it (other screens use it until then).

- [ ] **Step 1:** Download IBM Plex Sans TTFs (Regular, Medium, SemiBold, Bold) and the OFL licence from the official release `https://github.com/IBM/plex` (package `@ibm/plex-sans`); rename to the snake_case names above (Android resource names).
- [ ] **Step 2:** In `Theme.kt` add `PlexSans = FontFamily(Font(R.font.ibm_plex_sans_regular, FontWeight.Normal), ... Medium, SemiBold, Bold)`, apply it to every style of `AppTypography` (keep the existing bold headings), set the light / dark colour schemes to the Global Constraints values, and set `AppShapes`.
- [ ] **Step 3:** Run `./gradlew testDebugUnitTest assembleDebug`. Expected: BUILD SUCCESSFUL.
- [ ] **Step 4:** Commit `Android theme: IBM Plex Sans, flat colours and smaller corners`.

### Task 2: Money helpers and the new components

**Files:**
- Create: `ui/components/Money.kt`, test `ui/components/MoneyTest.kt`
- Modify: `ui/components/Brand.kt` (add new components; old ones stay until Task 8)

**Interfaces:**
- Produces:
  - `fun moneyNumber(amount: String): String`: `"3800"` → `"3,800.00"`, unparsable → `"0.00"` (US grouping, 2 decimals).
  - `enum class StageKind { TODO, HELD, ACTION, DONE, PROBLEM }`
  - `data class MoneyStage(val label: String, val amount: String, val kind: StageKind, val note: String? = null)`
  - `fun homeMoneyStages(s: SummaryDto): List<MoneyStage>` returns exactly:
    `MoneyStage("In escrow", s.heldForMyPurchases, HELD, "Held by Stripe until you confirm")`,
    `MoneyStage("Coming to you", s.waitingToBePaidToMe, ACTION, "Released, bank transfer pending")`,
    `MoneyStage("Paid out to you", s.paidOutToMe, DONE)`.
  - Composables in `Brand.kt`: `BrandMark(size: Int = 32)`, `ScreenHeader(title: String, onBack: (() -> Unit)? = null, subtitle: String? = null)`, `MoneyText(amount: String, style: TextStyle = MaterialTheme.typography.titleMedium, color: Color = Color.Unspecified)` (draws small muted "RM" + `moneyNumber`, tabular figures), `MoneyPath(stages: List<MoneyStage>, modifier: Modifier = Modifier)` (vertical line + 10dp dots; HELD dot and line segment `tealLine()`, label `tealText()`; ACTION amber dot; DONE navy dot (dark: onSurface); PROBLEM red; TODO hollow), `StatusTag(text: String, color: Color)` (6dp corners, 12% tint background, coloured text, no dot), `OutlinedCard(modifier: Modifier = Modifier, content: @Composable ColumnScope.() -> Unit)` (surface colour, 1dp `outlineVariant` border, 12dp corners, no elevation), and the existing `SectionTitle(title, count?)` changed to show the count as muted text.

- [ ] **Step 1: Write the failing test** `MoneyTest`:
```kotlin
@Test fun formatsGrouping() = assertEquals("3,800.00", moneyNumber("3800"))
@Test fun badInputIsZero() { assertEquals("0.00", moneyNumber("")); assertEquals("0.00", moneyNumber("abc")) }
@Test fun homeStagesInOrder() {
    val s = SummaryDto(buying = 1, selling = 0, completed = 3, heldForMyPurchases = "3800.00", waitingToBePaidToMe = "0.00", paidOutToMe = "1200.50")
    assertEquals(listOf("In escrow" to StageKind.HELD, "Coming to you" to StageKind.ACTION, "Paid out to you" to StageKind.DONE),
        homeMoneyStages(s).map { it.label to it.kind })
    assertEquals("1200.50", homeMoneyStages(s)[2].amount)
}
```
- [ ] **Step 2:** Run `./gradlew testDebugUnitTest --tests '*MoneyTest*'`. Expected: FAIL (unresolved `moneyNumber`).
- [ ] **Step 3:** Implement `Money.kt`, then the composables listed above in `Brand.kt`. Change `formatPrice` in `DealUi.kt` to `"RM" + moneyNumber(price)` so the two never disagree.
- [ ] **Step 4:** Run `./gradlew testDebugUnitTest assembleDebug`. Expected: all tests PASS, build succeeds.
- [ ] **Step 5:** Commit `Android: money helpers and new flat components`.

### Task 3: Login, Register, Forgot password

**Files:** Modify `ui/auth/AuthLayout.kt`, `LoginScreen.kt`, `RegisterScreen.kt`, `ForgotPasswordScreen.kt`

**Interfaces:** Consumes `BrandMark`, `OutlinedCard`, `PrimaryButton`.

- [ ] **Step 1:** `AuthLayout`: page background, `BrandMark(40)` + "TrustBridge" (titleLarge, Navy / onSurface) at the top, then the screen title, then the form inside `OutlinedCard`. Remove `GradientHeader`, `BrandLogo`, `LightStatusBarIcons`. The submit button is the only filled button; secondary links stay `TextButton`.
- [ ] **Step 2:** `PrimaryButton` (`Components.kt`): 48dp tall, `MaterialTheme.shapes.small` (8dp). `FormField`: shape small.
- [ ] **Step 3:** Run `./gradlew testDebugUnitTest assembleDebug` (`ForgotPasswordTest` must still pass). Expected: PASS.
- [ ] **Step 4:** Install on the emulator (`./gradlew installDebug`), screenshot Login light + dark (`adb exec-out screencap -p`); check no gradient, logo mark shows, status bar icons are dark in light mode.
- [ ] **Step 5:** Commit `Android: flat login, register and forgot password`.

### Task 4: Home

**Files:** Modify `ui/home/HomeScreen.kt`; test `ui/home/HomeLayoutTest.kt` (new)

**Interfaces:**
- Consumes: `homeMoneyStages`, `MoneyPath`, `MoneyText`, `StatusTag`, `OutlinedCard`, `BrandMark`, `actionItems` (unchanged).
- Produces: `fun createIsPrimary(actionCount: Int): Boolean` (true only when `actionCount == 0`), in `HomeScreen.kt`.

- [ ] **Step 1: Write the failing test** `HomeLayoutTest`:
```kotlin
@Test fun createIsFilledOnlyWhenNothingWaits() { assertTrue(createIsPrimary(0)); assertFalse(createIsPrimary(2)) }
```
- [ ] **Step 2:** Run it. Expected: FAIL (unresolved `createIsPrimary`).
- [ ] **Step 3:** Rebuild the Home layout in the spec's order: top row (`BrandMark` + "TrustBridge", avatar on the right, tap = Profile; greeting removed), name + `StatusTag("Verified", tealText())` or the existing `StatusBanner`; "Needs your action" as one `OutlinedCard` with rows split by `HorizontalDivider` (48dp thumbnail, title `maxLines = 1`, what-to-do text, countdown), first row's button filled, other rows outlined, no stripe, no `IconBubble`; "Your money" `OutlinedCard` with `MoneyPath(homeMoneyStages(summary))`; Create / Join buttons in one row (Create filled when `createIsPrimary(actions.size)`, else outlined; Join always outlined); "My deals" segmented row then one `OutlinedCard` of deal rows. Remove `GradientHeader`, `HeaderStat`, `ActionTile`, `pullUp`, `StatusBarScrim`.
- [ ] **Step 4:** Run `./gradlew testDebugUnitTest assembleDebug`. Expected: PASS (`ActionItemsTest` unchanged).
- [ ] **Step 5:** Install, log in as `siti@trustbridge.test` / `password` against the running backend, screenshot Home light + dark, tap each action row and each deal row (opens Deal Detail), Create and Join (open their screens), avatar (opens Profile).
- [ ] **Step 6:** Commit `Android: Home with action list first and money path`.

### Task 5: Deal Detail, deal rows and the step tracker

**Files:** Modify `ui/deals/DealDetailScreen.kt`, `DealHero.kt`, `DealProgress.kt` (composables only; `progressSteps` and deadline logic unchanged), `DealUi.kt` (`StatusChip` → draws `StatusTag`; `DealCard` → flat row used inside a card)

**Interfaces:** Consumes `MoneyText`, `StatusTag`, `OutlinedCard`, `tealLine()`.

- [ ] **Step 1:** Top bar: plain `TopAppBar` with page-background colour. `PhotoPager` 12dp corners. Under it: title (`headlineSmall`, 2 lines max), `MoneyText(deal.price, headlineMedium)`, `StatusChip`.
- [ ] **Step 2:** `StepTracker` / `StepDot`: path look (dots joined by a 2dp line). DONE steps from "Paid" onward and CURRENT while money is held use `tealLine()`; PROBLEM red; STOPPED hollow dashed; TODO hollow grey. The countdown becomes one line of text under the tracker (amber when under 24 hours, as today).
- [ ] **Step 3:** `InfoSection`s become `OutlinedCard`s. `ActionPanel`: exactly one `PrimaryButton` (the first action the current code shows); any other money action becomes `OutlinedButton`; "Report a problem" `OutlinedButton` with `Danger` text; Cancel stays a text-coloured outlined button. Rate and Cancel dialogs: only the theme changes.
- [ ] **Step 4:** Run `./gradlew testDebugUnitTest assembleDebug`. Expected: PASS (`DealProgressTest` unchanged).
- [ ] **Step 5:** Install; open a SHIPPED deal (buyer Siti: iPhone 15 Pro) and a COMPLETED one; screenshot light + dark; tap Refresh, the tracking number copy button, "Item received and OK" up to the fingerprint prompt (then cancel), "Report a problem" (opens Dispute).
- [ ] **Step 6:** Commit `Android: flat Deal Detail with path-style tracker`.

### Task 6: Form screens

**Files:** Modify `ui/components/FormScreen.kt`, `ui/deals/CreateDealScreen.kt`, `ShipScreen.kt`, `DisputeScreen.kt`, `ui/payout/PayoutScreen.kt`, `ui/profile/ChangePasswordScreen.kt`, `ReportUserScreen.kt`, `ui/verify/VerifyIdentityScreen.kt`, `ui/components/PhotoAttachments.kt`

**Interfaces:** Consumes `ScreenHeader`, `OutlinedCard`.

- [ ] **Step 1:** `FormScreen` uses `ScreenHeader(title, onBack)` instead of the gradient; `FormCard` = `OutlinedCard` with title + hint; `OptionTile` loses its icon bubble (icon drawn plain, onSurfaceVariant), selected = 2dp `primary` border + `primary` 8% tint; `ChoiceRow` unchanged apart from theme; `ResultCard` loses its bubble (icon 32dp in its colour). `StepBadge` uses the new colours.
- [ ] **Step 2:** Each listed screen: replace any remaining `GradientHeader` / `HeaderBackRow` / `Pill` / `IconBubble` with the new components; one filled submit button per screen.
- [ ] **Step 3:** Run `./gradlew testDebugUnitTest assembleDebug`. Expected: PASS (`LivenessCheckerTest`, `MoneyGuardTest` unchanged).
- [ ] **Step 4:** Install; open each screen once and screenshot it (Create deal, Ship, Dispute, Payout, Change password, Report user, Verify identity); on Create deal pick a role and a category, add a photo, check validation errors still show.
- [ ] **Step 5:** Commit `Android: flat form screens`.

### Task 7: Deal Created, Join, Payment, Profile, Public profile

**Files:** Modify `ui/deals/DealCreatedScreen.kt`, `JoinDealScreen.kt`, `PaymentScreen.kt`, `ui/profile/ProfileScreen.kt`, `PublicProfileScreen.kt`, `ui/components/QrCode.kt` (frame only), `ui/components/Avatar.kt` (only if it draws a ring)

**Interfaces:** Consumes `ScreenHeader`, `OutlinedCard`, `MoneyPath`, `homeMoneyStages`, `StatusTag`, `MoneyText`.

- [ ] **Step 1:** Deal Created: `ScreenHeader`; the 6-character code in `displaySmall` with `fontFeatureSettings = "tnum"` and letter spacing 0.1em; QR inside `OutlinedCard`; Share is the filled button.
- [ ] **Step 2:** Join and Payment: `ScreenHeader`, content in `OutlinedCard`, one filled button.
- [ ] **Step 3:** Profile: avatar (no `RingedAvatar`) + name + `StatusTag`s; the money rows become `MoneyPath(homeMoneyStages(summary))`; settings rows = plain rows (leading icon onSurfaceVariant, title, value, chevron) separated by dividers inside an `OutlinedCard`; logout stays a text button in `Danger`. Public profile: same header pattern, rating + reviews in `OutlinedCard`s, "Report user" outlined.
- [ ] **Step 4:** Run `./gradlew testDebugUnitTest assembleDebug`. Expected: PASS (`JoinLinksTest` unchanged).
- [ ] **Step 5:** Install; screenshot each screen light + dark; on Join type the code of an open deal and check the preview; on Profile tap each row (opens its screen) and the avatar change button.
- [ ] **Step 6:** Commit `Android: flat deal created, join, payment and profile`.

### Task 8: Delete the old components and update the docs

**Files:** Modify `ui/components/Brand.kt`, `ui/theme/Theme.kt`, gates (`ui/location/LocationGate.kt`, `ui/navigation/LocalNetworkGate.kt`, `ui/security/MoneyGuard.kt`: theme only, fix any old component use), `CLAUDE.md`, `android/README.md`

- [ ] **Step 1:** Delete `GradientHeader`, `LightStatusBarIcons`, `BrandLogo`, `Pill`, `HeaderStat`, `IconBubble`, `HeaderBackRow`, `RingedAvatar`, `StatusBarScrim` from `Brand.kt` and `BrandGradient` from `Theme.kt`.
- [ ] **Step 2:** Run `grep -rn "GradientHeader\|BrandGradient\|HeaderStat\|IconBubble\|Pill(\|RingedAvatar\|StatusBarScrim\|RoundedCornerShape(50)\|—" app/src/main`. Expected: no output.
- [ ] **Step 3:** Run `./gradlew testDebugUnitTest assembleDebug`. Expected: PASS.
- [ ] **Step 4:** In `CLAUDE.md` (Environment, app bullets) and `android/README.md`, describe the look in one short paragraph: Plex Sans, flat outlined cards, teal only for held money, money path on Home and Profile, components in `ui/components/Brand.kt`.
- [ ] **Step 5:** Commit `Android: remove gradient components, document the new look`.

### Task 9: Whole-app check and Delivery Gate

- [ ] **Step 1:** On the emulator (Kajang GPS: `adb emu geo fix 101.7909 2.9927`), with the backend running, walk the full flow as Ali (seller) and Siti (buyer): register screen, login, location gate, Home, create deal, Deal Created, join by code, pay (Stripe test page opens), ship, confirm with fingerprint (`adb -e emu finger touch 1`), rate, profile, payout, change password, logout.
- [ ] **Step 2:** Screenshot every screen in light and dark mode (Settings > Display > Dark theme), plus Home and Deal Detail on the smallest emulator width; check the Review Focus list item by item.
- [ ] **Step 3:** Run `./gradlew testDebugUnitTest assembleDebug` one last time. Expected: PASS.
- [ ] **Step 4:** Write the antislop Delivery Gate report (all four blocks) with the click-through as evidence.
