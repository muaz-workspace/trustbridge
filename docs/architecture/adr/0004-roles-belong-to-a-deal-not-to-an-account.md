# Roles belong to a Deal, not to an account

There are no "buyer accounts" and "seller accounts": every User can be the Buyer in one Deal and the Seller in another. The Creator picks their role when opening a Deal and the Joiner takes the other role with the Deal Code. Peer-to-peer second-hand trading means the same person sells their old camera today and buys a laptop tomorrow, so fixed account types would force people into two accounts. Every rule is therefore checked against the Deal (`buyer_id`, `seller_id`), never against the User's account type.
