# Refund after return as a dispute decision

Besides a straight Refund or Release, an admin can decide "Refund After Return": the money stays held, the Buyer must send the item back within `return_days`, and the Buyer is refunded only when the Seller confirms it came back (or does not check in time). A straight refund let a buyer who won a dispute, even wrongly, keep both the item and the money; this removes that incentive to lie about a genuine item. It adds two Deal Statuses (Return Requested, Return Shipped) and is allowed only once per Deal, so a Deal cannot loop through returns forever.
