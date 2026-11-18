# TrustBridge

Escrow for peer-to-peer trading of high-value goods in Malaysia (cameras, laptops, watches).
The buyer pays, Stripe holds the money, and it goes to the seller only after the buyer confirms
the item arrived, or an admin decides a dispute.

Final Year Project, UniKL, BIT Software Engineering. **Stripe test mode and dummy IC data only.**

[![Tests](https://github.com/muaz-workspace/trustbridge/actions/workflows/tests.yml/badge.svg)](https://github.com/muaz-workspace/trustbridge/actions/workflows/tests.yml)

| Folder | What |
| --- | --- |
| `backend/` | Laravel REST API + Filament admin panel (`/admin`), MySQL |
| `android/` | Kotlin + Jetpack Compose app for buyers and sellers (open in Android Studio) |
| `docs/` | `DESIGN.md` (system design), `TESTING.md` (tests), Postman collection |
| `CLAUDE.md` | Full working notes: rules, states, API, environment |

## How it works

1. Users verify their identity (IC photos + a 15-second face video, checked by an admin).
2. Either party creates a deal and shares a 6-character code or QR; the other joins.
3. Both parties' town and state are detected by GPS (e.g. "Kajang, Selangor") and shown on the deal.
4. The buyer pays with Stripe Checkout; the money is held.
5. The seller ships; the buyer confirms receipt, or raises a dispute for the admin to decide.
6. On completion the admin pays the seller by bank transfer and records the reference.

## Set up the backend (macOS)

Needs PHP 8.3+, Composer and MySQL (`brew install php composer mysql`).

```bash
brew services start mysql
mysql -u root -e "CREATE DATABASE trustbridge; CREATE DATABASE trustbridge_test;"

cd backend
composer install
cp .env.example .env          # then fill in the Stripe test keys (see below)
php artisan key:generate
php artisan migrate --seed    # tables + test accounts
composer serve                # http://localhost:8000  (admin: http://localhost:8000/admin)
```

Also run, each in its own terminal:

```bash
php artisan schedule:work     # auto-refund / auto-release deadlines
stripe listen --events checkout.session.completed,checkout.session.async_payment_succeeded,checkout.session.expired,checkout.session.async_payment_failed --forward-to localhost:8000/api/stripe/webhook
```

**Secrets are not in Git.** Ask your teammate for these and never commit them:

| File | What |
| --- | --- |
| `backend/.env` | `APP_KEY`, Stripe test keys (`STRIPE_KEY`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`), mail login |
| `backend/.env.demo` | Same for the public demo (`./demo-start.sh`) |
| `backend/storage/app/firebase-service-account.json` | Push notifications (optional: without it they are only logged) |
| `android/app/google-services.json` | Firebase for the app (optional) |

> Keep a safe copy of `APP_KEY`: without the same key, IC numbers and bank account numbers in the
> database cannot be decrypted.

After changing `.env`, restart `composer serve`.

## Run the Android app

1. Open `android/` in **Android Studio** (not VS Code) and let Gradle sync.
2. In `android/local.properties` set the backend address: `api.baseUrl=http://10.0.2.2:8000/api/` (emulator).
3. Run on an emulator. When the location step appears, choose **Precise**, then feed it a position
   (the emulator has no real GPS):
   ```bash
   for i in $(seq 30); do adb emu geo fix 101.7909 2.9927; sleep 1; done   # Kajang
   ```

More detail in `android/README.md`.

## Test accounts (password: `password`)

| Email | Role |
| --- | --- |
| `admin@trustbridge.test` | Super admin (Filament) |
| `reviewer@trustbridge.test` | Reviewer admin (verifications, reports) |
| `finance@trustbridge.test` | Finance admin (payouts, disputes) |
| `ali@trustbridge.test` | Verified user with bank details (seller) |
| `siti@trustbridge.test` | Verified user (buyer) |
| `abu@trustbridge.test` | Not verified |

Stripe test card: `4242 4242 4242 4242`, any future date, any CVC.

## Tests

```bash
cd backend && php artisan test               # 367 backend tests
cd android && ./gradlew testDebugUnitTest    # 39 Android unit tests
```

GitHub runs both on every push (`.github/workflows/tests.yml`). What each test covers: `docs/TESTING.md`.
You can also walk a whole deal through the API with `docs/TrustBridge-API.postman_collection.json`.

## Working together

```bash
git pull                 # get your teammate's changes first
# ...make changes...
git add -A
git commit -m "What changed"
git push
```
