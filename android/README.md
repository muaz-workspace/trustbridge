# TrustBridge Android app

Kotlin + Jetpack Compose app for buyers and sellers. It talks to the Laravel API in `../backend`.

## Open and run

1. Start the backend first: `cd ../backend && composer serve`
2. Android Studio → **Open** → choose this `android/` folder. Wait for "Gradle sync" to finish.
3. Pick the emulator (Medium Phone API 37) at the top and press **Run ▶**.

Seeded logins (password `password`): `ali@trustbridge.test`, `siti@trustbridge.test`
(verified), `abu@trustbridge.test` (unverified).

## Which server does the app call?

Set in `local.properties` (not in Git, different per computer):

```
api.baseUrl=http://10.0.2.2:8000/api/
```

- **Emulator:** `10.0.2.2` means "the Mac running the emulator". Keep the line above.
- **Real phone** (same Wi-Fi as the Mac): use the Mac's Wi-Fi IP, e.g. `http://192.168.1.20:8000/api/`,
  and add that IP to `app/src/main/res/xml/network_security_config.xml`
  (Android blocks plain HTTP unless the address is listed there).

After changing it: **Build → Rebuild Project**.

## Code map

```
app/src/main/java/com/trustbridge/app/
  TrustBridgeApp.kt, AppContainer.kt   create shared objects once (API client, repositories)
  MainActivity.kt                      starts Compose; logged in? -> Home, else Login
  data/
    api/ApiService.kt                  every backend endpoint as a Kotlin function (Retrofit)
    api/ApiModels.kt                   JSON <-> Kotlin classes
    api/ApiClient.kt                   adds "Accept: application/json" + "Authorization: Bearer <token>"
    api/ApiResult.kt                   Success / Error (turns Laravel error JSON into readable messages)
    TokenStore.kt                      keeps the login token on the phone (DataStore)
    AuthRepository.kt                  login, register, me, logout
  ui/
    navigation/TrustBridgeNavHost.kt   which screen shows when
    auth/                              A1 Login, A2 Register
    home/                              A3 Home (status banner + My deals: All / Buying / Selling)
    verify/                            A4 Verify Identity, 15 s face video (CameraX + ML Kit), LivenessChecker
    payout/                            A5 Payout bank account
    deals/                             A6 Create, A7 Created (code), A8 Join, A9 Deal Detail,
                                       A10 Payment (Stripe Checkout in a Custom Tab), A11 Ship,
                                       A13 Dispute / Respond (A12 Confirm is a dialog in Deal Detail)
    profile/                           A14 Profile (photo, summary, phone, password, logout),
                                       A15 public trust profile (tap a person's name on a deal)
  push/                                Firebase push notifications: PushRegistrar (token -> backend),
                                       TrustBridgeMessagingService (shows the notification, opens the deal)
    components/, theme/                shared form fields, buttons, photo attachments, colours
```

Each screen has a **ViewModel** holding its state (what is typed, loading, errors) and a
**Screen** composable that draws it. The ViewModel calls a repository; the repository calls the API.

## Look of the app

Flat and plain: IBM Plex Sans is bundled in `res/font` (its OFL licence is in `app/src/main/assets/licenses/IBM-Plex-OFL.txt`), cards are flat with a 1dp
outline, and teal is used only for money held by Stripe and for "verified". Home and Profile show the money
path (held / waiting / paid out). Each screen has one filled button (the next step); everything else is
outlined or text. Shared components are in `ui/components/Brand.kt` and `ui/components/Money.kt`; the
dark-aware colour helpers (`tealText()`, `successColor()`, `warningColor()`, `dangerColor()`) are in
`ui/theme/Theme.kt`.

## Notifications and explainer

The bell on Home opens the Notifications screen. Every notification the server sends is also saved in `inbox_messages` (by `Notifier`); opening the inbox marks all messages read, and tapping one opens its deal. `HowItWorksScreen` ("How TrustBridge works") is shown once per phone after the first login, remembered by the `intro_seen` DataStore flag, and can be reopened from Profile.

## Demo APK for a real phone

The demo uses the public address (backend running with `backend/demo-start.sh`):

```bash
./gradlew assembleDebug -PapiBaseUrl=https://trustbridge.motoride.site/api/
cp app/build/outputs/apk/debug/app-debug.apk TrustBridge-demo.apk
```

Android Studio's Run button still uses the local address from `local.properties`.

## Build from the command line (optional)

```bash
./gradlew assembleDebug        # builds app/build/outputs/apk/debug/app-debug.apk
./gradlew installDebug         # installs on the running emulator / phone
```

## Photo credits (Login banner)

The four photos behind the Login banner (`app/src/main/res/drawable-nodpi/banner_*.webp`) are from
[Unsplash](https://unsplash.com) under the [Unsplash License](https://unsplash.com/license) (free to use in apps, no
attribution required; credited here anyway). They were cropped to the banner shape and saved as WebP.

| File | Photo | Photographer |
| --- | --- | --- |
| `banner_pay.webp` | [Paying with a phone](https://unsplash.com/photos/QiPe0UpC0_U) | David Dvořáček |
| `banner_verified.webp` | [Woman facing her phone's front camera](https://unsplash.com/photos/young-woman-taking-a-selfie-with-headphones-OuKFx-GIkoY) | Vitaly Gariev |
| `banner_parcel.webp` | [Plain cardboard box](https://unsplash.com/photos/brown-cardboard-box-on-white-surface-5gSAWojmSpQ) | Christopher Bill |
| `banner_fair.webp` | [Two people shaking hands](https://unsplash.com/photos/two-people-shaking-hands-n95VMLxqM2I) | Cytonn Photography |
