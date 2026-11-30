# Compulsory unboxing video before Confirm or Dispute

Once a Deal is Shipped, the Buyer must record an Unboxing Video in the app (live, back camera, no gallery, up to 5 minutes) before they may Confirm or raise a Dispute; the backend refuses both with `UNBOXING_VIDEO_REQUIRED` until it is uploaded. Photos taken after opening cannot show that an item arrived broken or swapped, so disputes were hard to judge. We kept it out of the state machine (the Deal stays Shipped) and did NOT make it block the automatic Release: a Buyer who never records a video simply loses the right to dispute, so a Seller is never stuck because the Buyer did nothing. After the Inspection Period the Buyer may Confirm without a video, because that equals the automatic Release.

## Considered Options

- Required only before a Dispute: less friction, but then a disputed Deal often has no video.
- Allowing a gallery upload: easier, but an old or edited clip would prove nothing.
