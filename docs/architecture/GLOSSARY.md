# TrustBridge

TrustBridge is an escrow service for peer-to-peer trading of high-value second-hand goods in Malaysia. The buyer's money is
held by the platform and only reaches the seller once the buyer is satisfied or an admin decides a dispute.

## People

**User**:
A person with a TrustBridge account. A User has no fixed role: they are the Buyer in one Deal and may be the Seller in another.
_Avoid_: Customer, member, account

**Buyer**:
The party in a Deal who pays and receives the item.
_Avoid_: Purchaser, customer

**Seller**:
The party in a Deal who ships the item and is paid at the end.
_Avoid_: Merchant, vendor

**Party**:
The Buyer or the Seller of a specific Deal. "Both parties" means those two people, never an admin.
_Avoid_: Participant, member

**Creator**:
The Party who opened the Deal and chose their own role in it. The other Party is the Joiner.
_Avoid_: Owner, host

**Joiner**:
The Party who entered a Deal with its Deal Code and took the remaining role.
_Avoid_: Invitee, guest

**Staff**:
A User who works for the platform. Every Staff member has exactly one Staff Role.
_Avoid_: Admin user, moderator, operator

**Staff Role**:
What a Staff member may do: Admin (stored as `super`; everything), Reviewer (identities and reports, never money) or Finance (money, never identity documents).
_Avoid_: Permission level, admin type

## Trust and identity

**Verified User**:
A User whose identity a Reviewer has approved from their MyKad photos and Face Video. Only Verified Users may create, join or pay for a Deal.
_Avoid_: Approved user, KYC'd user

**Verification**:
One submission of identity evidence (IC number, IC photos, Face Video) and the Reviewer's decision on it. A User may have several over time.
_Avoid_: KYC, identity check, application

**Face Video**:
A short selfie video in which the User performs random actions, proving a live person matches the IC.
_Avoid_: Selfie, liveness clip

**Payout Ready**:
A User who has saved the bank account their Payouts are sent to. Required of anyone who is the Seller.
_Avoid_: Onboarded, bank linked

**Flagged**:
A User Staff are watching after a report or dispute. A Flagged User can still trade.
_Avoid_: Warned, under review

**Suspended**:
A User Staff have blocked from starting, joining or paying for Deals. Deals already holding money may still finish.
_Avoid_: Banned, blocked, disabled

**Area**:
The town and state a User was last detected in, e.g. "Kajang, Selangor". Never an exact position.
_Avoid_: Location, address, coordinates

**Trust Profile**:
What other Users may see about a User: verified status, Area, Rating and finished Deals.
_Avoid_: Public profile, reputation page

**Rating**:
A 1-5 score one Party gives the other after a Deal ends, once per Party per Deal.
_Avoid_: Review score, stars, feedback

## The deal

**Deal**:
One agreement between a Buyer and a Seller to trade one item for one price, with the money held in Escrow.
_Avoid_: Transaction, order, trade, listing

**Deal Code**:
The six-character code (or its share link / QR) that lets the other Party find and join a Deal.
_Avoid_: Invite code, deal ID, PIN

**Deal Status**:
Where a Deal is in its life, e.g. Awaiting Payment, Funds Held, Shipped, Disputed. Exactly one at a time.
_Avoid_: State, stage, phase

**Final Status**:
A Deal Status a Deal never leaves: Completed, Refunded or Cancelled.
_Avoid_: Closed, done, terminal

**Inspection Period**:
The days after shipping during which the Buyer may examine the item and raise a Dispute. Chosen per Deal.
_Avoid_: Grace period, return window, trial

**Timeline**:
The permanent record of every change to a Deal: who did it, from which Deal Status to which, and why.
_Avoid_: History, audit log, activity feed

## Money

**Escrow**:
The arrangement where the Buyer's payment is held by the platform, not the Seller, until the Deal ends.
_Avoid_: Holding account, deposit

**Funds Held**:
Money the Buyer has paid that is being kept in Escrow. True from payment until Release or Refund.
_Avoid_: Paid, captured, balance

**Release**:
Ending a Deal in the Seller's favour, so the held money becomes owed to the Seller. Only the Buyer, an admin decision or the end of the Inspection Period can cause it; never the Seller.
_Avoid_: Payout, transfer, settlement

**Payout**:
The bank transfer Staff make to the Seller after a Release, recorded with the bank's reference.
_Avoid_: Release, withdrawal, disbursement

**Payout Pending**:
A Completed Deal whose Payout has not been sent yet.
_Avoid_: Unpaid, awaiting settlement

**Refund**:
Returning the whole held amount to the Buyer. There are no partial Refunds.
_Avoid_: Chargeback, reversal, cancellation

**Cancellation**:
Ending a Deal before any money was paid. Nothing is refunded because nothing was taken.
_Avoid_: Refund, void, withdrawal

## Shipping and receipt

**Shipment**:
The Seller's proof of sending the item: courier, tracking number, parcel photo and optionally the Serial Number.
_Avoid_: Delivery, dispatch record

**Serial Number**:
The item's own serial number or IMEI, recorded by the Seller when shipping so a swapped item can be spotted.
_Avoid_: Product code, SKU

**Unboxing Video**:
The Buyer's video, recorded live in the app, of the sealed parcel being opened and the item shown. The Buyer needs it before they may Confirm or raise a Dispute.
_Avoid_: Proof video, opening video, unpacking clip

**Confirm**:
The Buyer stating the item arrived as described, which Releases the money.
_Avoid_: Accept, approve, complete

**Dispatch Deadline**:
The days the Seller has after payment to ship. Missing it Refunds the Buyer.
_Avoid_: Ship-by window, SLA

## Disputes

**Dispute**:
The Buyer's claim, during the Inspection Period, that something is wrong with the Deal. It freezes the money until an admin Decision.
_Avoid_: Complaint, claim, case, ticket

**Dispute Reason**:
The kind of problem claimed: not received, not as described, damaged, fake, or other.
_Avoid_: Category, issue type

**Evidence**:
Photos either Party attaches to a Dispute to support their side.
_Avoid_: Attachments, proof

**Evidence Request**:
A question Staff ask one Party during a Dispute before deciding, answered once.
_Avoid_: Follow-up, RFI, query

**Agreement**:
An outcome both Parties propose and accept between themselves during a Dispute. It informs Staff; it never decides the Dispute by itself.
_Avoid_: Settlement, deal, resolution

**Decision**:
The admin's ruling on a Dispute: Refund, Release or Refund After Return, always with a written reason.
_Avoid_: Verdict, resolution, outcome

**Refund After Return**:
A Decision where the Buyer is refunded only once the item is back with the Seller. Money stays held meanwhile.
_Avoid_: Return, exchange, RMA

**Return**:
The Buyer sending the item back after a Refund After Return, with courier, tracking number and parcel photo.
_Avoid_: Send-back, reverse shipment

**Police Hold**:
A pause on a Dispute while both Parties obtain police reports, used when Staff cannot tell who is lying. Money stays held.
_Avoid_: Freeze, legal hold, escalation

## Disclosure

**Detail Request**:
A Party asking Staff for the other Party's identity after a paid Deal went wrong. Stage 1 is name and phone; Stage 2 adds the IC and needs a police report.
_Avoid_: Contact request, info request

**Authority Request**:
An official request from police, a court or a regulator for a User's records, logged before anything is disclosed.
_Avoid_: Warrant, subpoena, law-enforcement request

**Police Report Pack**:
A document a Party can give the police about a Deal that went wrong. It never contains the other Party's IC, phone, email or bank details.
_Avoid_: Case file, evidence bundle

**User Report**:
One User telling Staff that another User behaved badly. Staff resolve it with no action, a Flag or a Suspension.
_Avoid_: Complaint, ticket, abuse report
