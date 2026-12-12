# TrustBridge architecture

The short, structured view of TrustBridge: the language we use, the decisions that shaped it, and where each part lives.
For the full design (diagrams, tables, flows) see [`../DESIGN.md`](../DESIGN.md); for the tests see [`../TESTING.md`](../TESTING.md).

```
docs/architecture/
├── README.md        ← this file: map of the system
├── GLOSSARY.md      ← the domain words (Deal, Escrow, Release, Payout, Dispute...) and which words to avoid
└── adr/             ← why the system is built the way it is (one decision per file)
```

## Glossary

[`GLOSSARY.md`](GLOSSARY.md) defines every TrustBridge term in one or two sentences, grouped into People, Trust and identity,
The deal, Money, Shipping and receipt, Disputes and Disclosure. Use these words in code, the report and the viva.
The most commonly mixed-up pairs:

| Use | Not | Why |
| --- | --- | --- |
| **Release** | Payout | Release decides the seller is owed the money; Payout is the bank transfer Staff make afterwards |
| **Refund** | Cancellation | A Refund returns money that was paid; a Cancellation ends a Deal before anything was paid |
| **Deal** | Transaction / order | A Deal is the whole agreement; "transaction" in the admin panel is only a label for the Deals list |
| **Dispute** | Complaint / report | A Dispute is about a Deal and freezes money; a User Report is about a person's behaviour |

## Decisions (ADRs)

| # | Decision |
| --- | --- |
| [0001](adr/0001-manual-seller-payouts-instead-of-stripe-connect.md) | Manual seller payouts instead of Stripe Connect |
| [0002](adr/0002-one-state-machine-for-every-deal-status-change.md) | One state machine for every Deal status change |
| [0003](adr/0003-only-the-verified-stripe-webhook-marks-a-deal-paid.md) | Only the verified Stripe webhook marks a Deal paid |
| [0004](adr/0004-roles-belong-to-a-deal-not-to-an-account.md) | Roles belong to a Deal, not to an account |
| [0005](adr/0005-refund-after-return.md) | Refund after return as a dispute decision |
| [0006](adr/0006-compulsory-unboxing-video-before-confirm-or-dispute.md) | Compulsory unboxing video before Confirm or Dispute |
| [0007](adr/0007-location-is-town-and-state-from-gps-only.md) | Location is town and state from GPS, never coordinates |
| [0008](adr/0008-encrypted-ic-numbers-searched-by-hash.md) | IC numbers are encrypted and searched by hash |

New decision? Add `adr/0009-short-slug.md` with a few sentences: the context, what was decided, and why. Only for decisions that
are hard to reverse, surprising without context, and the result of a real trade-off.

## Module map

Built from the graphify knowledge graph of `backend/` and `android/` (3,431 nodes, 185 clusters). The most connected
concepts are `Deal` (297 links), `User` (250), `BusinessRuleException` (97) and `Dispute` (91): almost every feature touches a Deal.

### Backend (`backend/app/`)

| Area | Main files | Glossary terms |
| --- | --- | --- |
| Deal core and money | `Services/DealStateMachine.php`, `DealService.php`, `PaymentService.php`, `Models/Deal.php` | Deal, Deal Status, Timeline, Release, Refund |
| Payments (Stripe) | `Services/Payments/StripePaymentGateway.php`, `Contracts/PaymentGateway.php`, `Api/StripeWebhookController.php` | Escrow, Funds Held |
| Disputes and returns | `Services/DisputeService.php`, `ReturnService.php`, `PoliceHoldService.php`, `DealChatService.php`, `Models/Dispute.php` | Dispute, Evidence Request, Agreement, Decision, Refund After Return, Police Hold |
| Deadlines | `Services/DeadlineService.php` (`deals:process-deadlines`) | Inspection Period, Dispatch Deadline |
| Identity | `Services/VerificationService.php`, `Models/Verification.php`, `IcAccessLogger.php` | Verified User, Verification, Face Video |
| Users and moderation | `Models/User.php`, `ModerationService.php`, `ReportService.php`, `UserDeletionService.php` | Flagged, Suspended, User Report |
| Disclosure | `DetailRequestService.php`, `AuthorityDisclosureService.php`, `Api/ReportPackController.php` | Detail Request, Authority Request, Police Report Pack |
| Notifications | `Services/Notifier.php`, `Listeners/SendPushNotifications.php` | (inbox + push) |
| API layer | `Http/Controllers/Api/*`, `Http/Resources/DealResource.php`, `routes/api.php` | |
| Admin panel (Filament) | `Filament/Resources/*` (Deals = "Transactions", Disputes, Users, Verifications...), `Filament/Widgets/*` | Staff, Staff Role, Payout |

### Android (`android/app/src/main/java/com/trustbridge/app/`)

| Area | Main files |
| --- | --- |
| Data layer | `data/api/ApiService.kt` (Retrofit), `ApiModels.kt`, `ApiResult.kt`, `data/DealRepository.kt`, `AuthRepository.kt`, `TokenStore.kt` |
| Navigation and session | `ui/navigation/TrustBridgeNavHost.kt`, `LocalNetworkGate.kt`, `ui/location/LocationGate.kt` |
| Deals | `ui/deals/DealDetailScreen.kt`, `DealProgress.kt`, `CreateDealScreen.kt`, `ShipScreen.kt`, `DisputeScreen.kt`, `UnboxingVideoScreen.kt` |
| Identity | `ui/verify/VerifyIdentityScreen.kt`, `FaceVideoRecorder.kt`, `LivenessChecker.kt`, `IcPhotoCheck.kt` |
| Home and inbox | `ui/home/HomeScreen.kt`, `ActionItems.kt`, `ui/inbox/InboxScreen.kt` |
| Money safety | `ui/security/MoneyGuard.kt` (fingerprint before Pay / Release / bank details), `ui/components/Money.kt` |

## Exploring the graph

The full graph lives in `graphify-out/` at the repo root (not committed):

- `graph.html`: interactive map, open in a browser
- `GRAPH_REPORT.md`: clusters, most connected nodes, suggested questions
- `graph.json`: raw data; ask questions with `graphify query "how does a dispute refund reach Stripe?"`

Rebuild after code changes with `/graphify backend android --update`.
