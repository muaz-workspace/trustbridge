# One state machine for every Deal status change

Every Deal Status change goes through `DealStateMachine::transition()`, which checks the move against one table of allowed transitions, runs inside a DB transaction with the Deal row locked, and writes a `transaction_events` row (actor, from, to, note). Controllers, admin pages, the webhook and the deadline command never set `deals.status` themselves. We chose this over status updates spread across controllers because money moves on these transitions: one place makes "can a seller release?" or "can a refunded deal be shipped?" answerable by reading one table, and the Timeline is complete by construction.

## Consequences

- Side effects that must happen with the change (creating the Shipment, the Dispute, a Stripe refund) run inside the transition's callback, so a failure rolls the status back too.
- Something important that happens without a status change (the buyer's unboxing video) is written as a from = to row by `DealStateMachine::record()`, under the same lock.
- `DealStateMachineTest` checks every from→to pair of the 11 statuses: the allowed moves work and every other pair is refused.
