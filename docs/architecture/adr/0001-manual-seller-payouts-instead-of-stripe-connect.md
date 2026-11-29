# Manual seller payouts instead of Stripe Connect

Stripe does not let a Malaysian platform create connected accounts that receive transfers (the platform would have to be loss-liable, which is blocked in MY), so sellers cannot be paid by Stripe Transfer. Stripe still collects and holds the buyer's money; on Release the Deal becomes Completed with "Payout Pending", and a Finance admin pays the seller's saved bank account and records the bank reference. All payment code sits behind `App\Contracts\PaymentGateway`, so Transfers can be added later if Stripe allows it.

## Consequences

- Sellers must be Payout Ready (bank details saved, account number encrypted) before they can be the Seller in a Deal.
- A Completed Deal is not "paid" to the seller until Staff record the Payout; the admin dashboard tracks "Payout to send" as its own queue.
