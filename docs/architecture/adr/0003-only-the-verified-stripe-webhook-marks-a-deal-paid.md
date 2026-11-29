# Only the verified Stripe webhook marks a Deal paid

Returning from Stripe Checkout in the app never changes a Deal; only `checkout.session.completed` arriving at `/api/stripe/webhook` moves it to Funds Held, after checking the signature, the amount and that the event id is not already in `stripe_events`. The app's return URL is easy to fake or to hit after a failed payment, so trusting it would let a buyer "pay" without paying. The cost is that a Deal can sit in Payment Pending for a few seconds until the webhook arrives, and local development needs `stripe listen` to forward events.
